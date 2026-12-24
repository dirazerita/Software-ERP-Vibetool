<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Document;
use App\Models\Payslip;
use App\Support\Tenant;
use Illuminate\Support\Collection;

/** Berkas XML faktur pajak keluaran untuk diimpor ke Coretax DJP. */
class CoretaxService
{
    /** @param Collection<int, Document> $invoices */
    public static function invoices(Collection $invoices): string
    {
        $company = Tenant::require();
        $tin = static::digits($company->npwp);
        if (strlen($tin) !== 16) {
            throw new BizException('NPWP perusahaan harus 16 digit. Lengkapi di Pengaturan > Perusahaan.');
        }
        $x = new \XMLWriter;
        $x->openMemory();
        $x->setIndent(true);
        $x->startDocument('1.0', 'utf-8');
        $x->startElement('TaxInvoiceBulk');
        $x->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $x->writeAttribute('xsi:noNamespaceSchemaLocation', 'TaxInvoice.xsd');
        $x->writeElement('TIN', $tin);
        $x->startElement('ListOfTaxInvoice');
        $count = 0;
        foreach ($invoices as $doc) {
            $lines = $doc->lines()->with('tax', 'product', 'unit')->get()->filter(fn ($l) => $l->tax?->kind === 'ppn' && $l->tax->trx_code);
            if ($lines->isEmpty()) {
                continue;
            }
            $count++;
            $p = $doc->partner;
            $npwp = static::digits($p->npwp);
            $nik = static::digits($p->nik);
            $byTin = strlen($npwp) === 16;
            $x->startElement('TaxInvoice');
            $head = [
                'TaxInvoiceDate' => $doc->date->format('Y-m-d'), 'TaxInvoiceOpt' => 'Normal', 'TrxCode' => $lines->first()->tax->trx_code, 'AddInfo' => '', 'CustomDoc' => '', 'CustomDocMonthYear' => '',
                'RefDesc' => $doc->number, 'FacilityStamp' => '', 'SellerIDTKU' => str_pad(static::digits($company->nitku) ?: $tin.'000000', 22, '0'),
                'BuyerTin' => $byTin ? $npwp : '0000000000000000', 'BuyerDocument' => $byTin ? 'TIN' : (strlen($nik) === 16 ? 'National ID' : 'Other ID'), 'BuyerCountry' => 'IDN',
                'BuyerDocumentNumber' => $byTin ? '-' : ($nik ?: $p->code), 'BuyerName' => $p->name, 'BuyerAdress' => trim($p->address.' '.$p->city) ?: '-', 'BuyerEmail' => (string) $p->email,
                'BuyerIDTKU' => $byTin ? $npwp.'000000' : '000000',
            ];
            foreach ($head as $key => $value) {
                $x->writeElement($key, $value);
            }
            $x->startElement('ListOfGoodService');
            foreach ($lines as $l) {
                $r = $doc->rate;
                $rate = (float) $l->tax->rate;
                // Dasar pajak setelah diskon dokumen dan uang muka, sama dengan yang dipakai faktur.
                $effective = $rate / 100 * $l->tax->dpp_factor;
                $base = $effective > 0 ? round($l->tax_amount * $r / $effective, 2) : round($l->total * $r, 2);
                $other = round($base * $l->tax->dpp_factor, 2);
                $price = round($l->price * $r / ($doc->tax_inclusive ? 1 + $effective : 1), 2);
                $qty = round($l->qty, 2);
                foreach ([
                    'Opt' => ($l->product?->type ?? 'jasa') === 'jasa' ? 'B' : 'A', 'Code' => '000000', 'Name' => $l->description ?: $l->product?->name, 'Unit' => $l->unit?->coretax_code ?: 'UM.0033',
                    'Price' => static::num($price), 'Qty' => static::num($qty), 'TotalDiscount' => static::num(max(0, round($price * $qty - $base, 2))), 'TaxBase' => static::num($base), 'OtherTaxBase' => static::num($other),
                    'VATRate' => static::num($rate), 'VAT' => static::num(round($other * $rate / 100, 2)), 'STLGRate' => '0', 'STLG' => '0',
                ] as $i => $value) {
                    $i === 'Opt' && $x->startElement('GoodService');
                    $x->writeElement($i, (string) $value);
                }
                $x->endElement();
            }
            $x->endElement();
            $x->endElement();
        }
        $x->endElement();
        $x->endElement();
        $x->endDocument();
        if (! $count) {
            throw new BizException('Tidak ada faktur ber-PPN yang bisa diekspor.');
        }

        return $x->outputMemory();
    }

    /** Rekap PPh 21 per karyawan untuk pelaporan e-Bupot. */
    public static function pph21(string $period): array
    {
        return Payslip::with('employee')->whereHas('payrollRun', fn ($q) => $q->where('period', $period)->whereIn('status', ['posted', 'dibayar']))->get()->groupBy('employee_id')->map(function ($g) {
            $e = $g->first()->employee;

            return [$e->nik, $e->npwp, $e->name, $e->ptkp, $g->first()->ter_category, $g->max('ter_rate'), $g->sum('taxable'), $g->sum('pph21')];
        })->values()->all();
    }

    protected static function digits(?string $text): string
    {
        return preg_replace('/\D/', '', (string) $text);
    }

    protected static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
