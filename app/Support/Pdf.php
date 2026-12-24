<?php

namespace App\Support;

use App\Exceptions\BizException;
use Barryvdh\DomPDF\PDF as Maker;
use Dompdf\Cpdf;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Semua PDF dibuat di sini. Bila perusahaan memasang sertifikat .p12, PDF resminya disegel secara digital. */
class Pdf
{
    protected function __construct(protected Maker $pdf, protected bool $official) {}

    public static function make(string $view, array $data, string $paper = 'a4', string $orientation = 'portrait', bool $official = false): static
    {
        $c = Tenant::require();
        $disk = Storage::disk('public');
        $logo = $c->logo && $disk->exists($c->logo) && ! str_ends_with(strtolower($c->logo), '.svg') ? 'data:'.$disk->mimeType($c->logo).';base64,'.base64_encode($disk->get($c->logo)) : null;

        return new static(app('dompdf.wrapper')->loadHTML(Kamus::html(view($view, $data + ['c' => $c, 'logo' => $logo])->render()))->setPaper($paper, $orientation), $official);
    }

    public function pages(): int
    {
        $this->output();

        return $this->pdf->getDomPDF()->getCanvas()->get_page_count();
    }

    protected ?string $bytes = null;

    public function output(): string
    {
        if ($this->bytes !== null) {
            return $this->bytes;
        }
        $cert = $this->official ? static::certificate() : null;
        if (! $cert) {
            return $this->bytes = $this->pdf->output();
        }
        $this->pdf->render();
        /** @var Cpdf $cpdf */
        $cpdf = $this->pdf->getDomPDF()->getCanvas()->get_cpdf();
        $cpdf->tmp = sys_get_temp_dir();
        $cpdf->signatureMaxLen = 24000;
        $cpdf->addForm(Cpdf::ACROFORM_SIG_SIGNATURESEXISTS | Cpdf::ACROFORM_SIG_APPENDONLY);
        $name = preg_replace('/[^\x20-\x7e]|[()\\\\]/', '', Tenant::require()->name);
        $field = $cpdf->addFormField(Cpdf::ACROFORM_FIELD_SIG, 'Segel', 0, 0, 0, 0);
        $cpdf->setFormFieldRefValue($field, $cpdf->addSignature($cert['cert'], $cert['pkey'], '', $name, null, 'Dokumen resmi '.$name));

        return $this->bytes = static::resign($cpdf->output(), $cert);
    }

    /** Tanda tangan ditulis ulang supaya rantai sertifikat penerbitnya ikut terbawa. */
    protected static function resign(string $pdf, array $cert): string
    {
        if (! preg_match('#/ByteRange \[ 0 (\d+) (\d+) (\d+)#', $pdf, $m)) {
            throw new BizException('PDF gagal disegel.');
        }
        $files = array_map(fn () => tempnam(sys_get_temp_dir(), 'segel'), ['isi', 'hasil', 'rantai']);
        try {
            file_put_contents($files[0], substr($pdf, 0, (int) $m[1]).substr($pdf, (int) $m[2], (int) $m[3]));
            file_put_contents($files[2], implode("\n", $cert['extracerts'] ?? []));
            $ok = openssl_cms_sign($files[0], $files[1], $cert['cert'], $cert['pkey'], [], OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED, OPENSSL_ENCODING_DER, empty($cert['extracerts']) ? null : $files[2]);
            $hex = $ok ? bin2hex(file_get_contents($files[1])) : '';
            $room = (int) $m[2] - (int) $m[1] - 2;
            if ($hex === '' || strlen($hex) > $room) {
                throw new BizException('PDF gagal disegel. Periksa sertifikat di Pengaturan.');
            }

            return substr_replace($pdf, str_pad($hex, $room, '0'), (int) $m[1] + 1, $room);
        } finally {
            array_map('unlink', $files);
        }
    }

    /** @return ?array{cert: string, pkey: string, extracerts?: array<string>} */
    public static function certificate(): ?array
    {
        $raw = Tenant::setting('seal.p12');

        return $raw ? static::read((string) base64_decode($raw), (string) Tenant::setting('seal.password')) : null;
    }

    public static function read(string $p12, string $password): array
    {
        $out = [];
        if (! openssl_pkcs12_read($p12, $out, $password)) {
            throw new BizException('Sertifikat .p12 atau kata sandinya salah.');
        }
        $info = openssl_x509_parse($out['cert']);
        if (($info['validTo_time_t'] ?? 0) < time()) {
            throw new BizException('Sertifikat digital sudah kedaluwarsa.');
        }

        return $out;
    }

    /** Nama pemilik dan masa berlaku, untuk ditampilkan di Pengaturan. */
    public static function certificateInfo(): ?string
    {
        if (! Tenant::setting('seal.p12')) {
            return null;
        }
        $info = openssl_x509_parse(rescue(fn () => static::certificate()['cert'], '', false) ?: '');

        return $info ? ($info['subject']['CN'] ?? 'Sertifikat').', dari '.($info['issuer']['CN'] ?? $info['issuer']['O'] ?? '-').', berlaku sampai '.date('d/m/Y', $info['validTo_time_t']) : 'Sertifikat tidak bisa dibaca atau sudah kedaluwarsa.';
    }

    public function stream(string $name): Response
    {
        return response($this->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.str_replace(['/', '"'], ['-', ''], $name).'.pdf"']);
    }
}
