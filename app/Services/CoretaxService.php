<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Partner;
use App\Models\Payslip;
use App\Models\TaxSlip;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Berkas XML untuk diimpor ke Coretax DJP: faktur keluaran, retur masukan, dan bukti potong. */
class CoretaxService
{
    /** @param Collection<int, Document> $invoices */
    public static function invoices(Collection $invoices): string
    {
        $company = Tenant::require();
        $tin = static::tin();
        $x = static::open('TaxInvoiceBulk', $tin, 'TaxInvoice.xsd');
        $x->startElement('ListOfTaxInvoice');
        $count = 0;
        foreach ($invoices as $doc) {
            $trx = static::trx($doc);
            if (! $trx) {
                continue;
            }
            $count++;
            $p = $doc->partner;
            $npwp = static::digits($p->npwp);
            $nik = static::digits($p->nik);
            $byTin = strlen($npwp) === 16;
            $x->startElement('TaxInvoice');
            $head = [
                'TaxInvoiceDate' => $doc->date->format('Y-m-d'), 'TaxInvoiceOpt' => 'Normal', 'TrxCode' => $trx, 'AddInfo' => '', 'CustomDoc' => '', 'CustomDocMonthYear' => '',
                'RefDesc' => $doc->number, 'FacilityStamp' => '', 'SellerIDTKU' => static::nitku(),
                'BuyerTin' => $byTin ? $npwp : '0000000000000000', 'BuyerDocument' => $byTin ? 'TIN' : (strlen($nik) === 16 ? 'National ID' : 'Other ID'), 'BuyerCountry' => 'IDN',
                'BuyerDocumentNumber' => $byTin ? '-' : ($nik ?: $p->code), 'BuyerName' => $p->name, 'BuyerAdress' => trim($p->address.' '.$p->city) ?: '-', 'BuyerEmail' => (string) $p->email,
                'BuyerIDTKU' => $byTin ? $npwp.'000000' : '000000',
            ];
            foreach ($head as $key => $value) {
                $x->writeElement($key, $value);
            }
            $x->startElement('ListOfGoodService');
            foreach (static::lines($doc) as $l) {
                static::group($x, 'GoodService', [
                    'Opt' => $l['jasa'] ? 'B' : 'A', 'Code' => '000000', 'Name' => $l['nama'], 'Unit' => $l['satuan'], 'Price' => $l['harga'], 'Qty' => $l['qty'], 'TotalDiscount' => $l['diskon'],
                    'TaxBase' => $l['dpp'], 'OtherTaxBase' => $l['dpp_lain'], 'VATRate' => $l['tarif'], 'VAT' => $l['ppn'], 'STLGRate' => 0, 'STLG' => 0,
                ]);
            }
            $x->endElement();
            $x->endElement();
        }

        return static::close($x, $count, 'Tidak ada faktur ber-PPN yang bisa diekspor.');
    }

    /** Kode transaksi faktur pajak, atau null bila dokumen tidak ber-PPN. */
    public static function trx(Document $doc): ?string
    {
        return $doc->lines()->with('tax')->get()->first(fn ($l) => $l->tax?->kind === 'ppn' && $l->tax->trx_code)?->tax->trx_code;
    }

    /** Baris ber-PPN dalam rupiah. Dasar pajaknya setelah diskon dokumen dan uang muka, sama dengan yang dipakai faktur. */
    public static function lines(Document $doc): array
    {
        $r = $doc->rate;

        return $doc->lines()->with('tax', 'product', 'unit')->get()->filter(fn ($l) => $l->tax?->kind === 'ppn' && $l->tax->trx_code)->map(function ($l) use ($doc, $r) {
            $rate = (float) $l->tax->rate;
            $effective = $rate / 100 * $l->tax->dpp_factor;
            $base = $effective > 0 ? round($l->tax_amount * $r / $effective, 2) : round($l->total * $r, 2);
            $other = round($base * $l->tax->dpp_factor, 2);
            $price = round($l->price * $r / ($doc->tax_inclusive ? 1 + $effective : 1), 2);
            $qty = round($l->qty, 2);

            return [
                'jasa' => ($l->product?->type ?? 'jasa') === 'jasa', 'nama' => $l->description ?: $l->product?->name, 'satuan' => $l->unit?->coretax_code ?: 'UM.0033', 'harga' => $price, 'qty' => $qty,
                'diskon' => max(0, round($price * $qty - $base, 2)), 'dpp' => $base, 'dpp_lain' => $other, 'tarif' => $rate, 'ppn' => round($other * $rate / 100, 2), 'nilai_lain' => $l->tax->dpp_factor < 1,
            ];
        })->values()->all();
    }

    /** Retur pajak masukan dari dokumen retur pembelian yang faktur pajaknya sudah bernomor. */
    public static function returns(Collection $docs): string
    {
        $x = static::open('InputTaxInvoiceReturn', static::tin());
        $x->startElement('InputReturnDataList');
        $count = 0;
        foreach ($docs as $doc) {
            $lines = static::lines($doc);
            $source = $doc->source;
            $number = static::digits($doc->tax_number ?: $source?->tax_number);
            if (! $lines) {
                continue;
            }
            if (strlen($number) !== 17) {
                throw new BizException("Nomor faktur pajak untuk {$doc->number} harus 17 digit. Isi di faktur pembeliannya.");
            }
            $count++;
            $bought = collect($source ? static::lines($source) : [])->groupBy('nama');
            $sum = fn (string $k) => round(array_sum(array_column($lines, $k)), 2);
            $x->startElement('InputReturnData');
            static::group($x, 'TransactionDocumentData', ['InvoiceNumber' => $number, 'SellerTIN' => static::partnerTin($doc->partner), 'ReturnDate' => $doc->date->format('d-m-Y'), 'ReturnTaxBase' => $sum('dpp'), 'ReturnOtherTaxBase' => $sum('dpp_lain'), 'ReturnVAT' => $sum('ppn'), 'ReturnSTLG' => 0]);
            $x->startElement('TransactionDetailsData');
            foreach ($lines as $l) {
                static::group($x, 'Rows', [
                    'Type' => $l['jasa'] ? 'B' : 'A', 'Name' => $l['nama'], 'Code' => '000000', 'Quantity' => $bought->has($l['nama']) ? $bought[$l['nama']]->sum('qty') : $l['qty'], 'Unit' => $l['satuan'], 'UnitPrice' => $l['harga'], 'STLGRate' => 0,
                    'ReturnQuantity' => $l['qty'], 'ReturnDiscount' => $l['diskon'], 'ReturnTaxBase' => $l['dpp'], 'ReturnOtherTaxBase' => $l['dpp_lain'], 'ReturnOtherTaxBaseCheck' => $l['nilai_lain'] ? 'true' : 'false', 'ReturnVAT' => $l['ppn'], 'ReturnSTLG' => 0,
                ]);
            }
            static::group($x, 'FooterRow', ['ReturnTaxBaseTotal' => $sum('dpp'), 'ReturnOtherTaxBaseTotal' => $sum('dpp_lain'), 'ReturnVATTotal' => $sum('ppn'), 'ReturnSTLGTotal' => 0]);
            $x->endElement();
            $x->endElement();
        }

        return static::close($x, $count, 'Tidak ada retur ber-PPN yang bisa diekspor.');
    }

    /** @param Collection<int, TaxSlip> $slips Bukti potong unifikasi (BPPU) atau PPh 21 selain pegawai tetap (BP21). */
    public static function slips(Collection $slips, string $kind): string
    {
        $bp21 = $kind === 'pph21';
        $x = static::open($bp21 ? 'Bp21Bulk' : 'BpuBulk', static::tin());
        $x->startElement($bp21 ? 'ListOfBp21' : 'ListOfBpu');
        foreach ($slips as $s) {
            $tin = static::partnerTin($s->partner);
            if (! preg_match(TaxSlipService::PATTERN, (string) $s->object_code) || ! $s->document_number) {
                throw new BizException('Lengkapi kode objek pajak dan nomor dokumen untuk bukti potong '.$s->partner->name.' tanggal '.$s->date->format('d/m/Y').'.');
            }
            $head = ['TaxPeriodMonth' => $s->date->month, 'TaxPeriodYear' => (string) $s->date->year, 'CounterpartTin' => $tin, 'IDPlaceOfBusinessActivityOfIncomeRecipient' => $tin.'000000'];
            $doc = ['Document' => $s->document_kind, 'DocumentNumber' => $s->document_number, 'DocumentDate' => ($s->document_date ?? $s->date)->format('Y-m-d'), 'IDPlaceOfBusinessActivity' => static::nitku()];
            $last = ['WithholdingDate' => $s->date->format('Y-m-d')];
            static::group($x, $bp21 ? 'Bp21' : 'Bpu', $bp21
                ? $head + ['StatusTaxExemption' => $s->ptkp ?: 'TK/0', 'TaxCertificate' => 'N/A', 'TaxObjectCode' => $s->object_code, 'Gross' => round($s->base), 'Deemed' => $s->deemed, 'Rate' => $s->rate] + $doc + $last
                : $head + ['TaxCertificate' => 'N/A', 'TaxObjectCode' => $s->object_code, 'TaxBase' => round($s->base), 'Rate' => $s->rate] + $doc + ['GovTreasurerOpt' => 'N/A', 'SP2DNumber' => null] + $last);
        }

        return static::close($x, $slips->count(), 'Pilih dulu bukti potong yang akan diekspor.');
    }

    /** Bukti potong bulanan pegawai tetap (BPMP), selain masa pajak terakhir. */
    public static function monthly(string $period): string
    {
        $x = static::open('MmPayrollBulk', static::tin());
        $x->startElement('ListOfMmPayroll');
        $end = Carbon::parse($period.'-01')->endOfMonth();
        $rows = static::payslips(fn ($q) => $q->where('period', $period))->reject(fn ($g) => $g->contains(fn ($s) => static::annual($s)));
        foreach ($rows as $g) {
            $e = $g->first()->employee;
            $gross = $g->sum('taxable');
            static::group($x, 'MmPayroll', [
                'TaxPeriodMonth' => $end->month, 'TaxPeriodYear' => (string) $end->year, 'CounterpartOpt' => 'Resident', 'CounterpartPassport' => null, 'CounterpartTin' => static::employeeTin($e), 'StatusTaxExemption' => $e->ptkp, 'Position' => $e->position?->name ?: 'Staf',
                'TaxCertificate' => 'N/A', 'TaxObjectCode' => '21-100-01', 'Gross' => round($gross), 'Rate' => Pph21::monthly($e->ptkp, $gross)['rate'], 'IDPlaceOfBusinessActivity' => static::nitku(), 'WithholdingDate' => $end->format('Y-m-d'),
            ]);
        }

        return static::close($x, $rows->count(), 'Tidak ada slip bulanan untuk masa ini. Untuk Desember atau karyawan keluar, pakai Bukti potong A1.');
    }

    /** Bukti potong tahunan pegawai tetap (BPA1) untuk masa pajak terakhirnya. */
    public static function yearly(string $period): string
    {
        $x = static::open('A1Bulk', static::tin());
        $x->startElement('ListOfA1');
        $end = Carbon::parse($period.'-01')->endOfMonth();
        $rows = static::payslips(fn ($q) => $q->where('period', 'like', substr($period, 0, 4).'-%')->where('period', '<=', $period))->filter(fn ($g) => $g->contains(fn ($s) => $s->payrollRun->period === $period && static::annual($s)));
        foreach ($rows as $g) {
            $e = $g->first()->employee;
            $part = fn (string $name) => $g->sum(fn ($s) => $s->details['pendapatan'][$name] ?? 0);
            $bpjs = fn (array $keys) => $g->sum(fn ($s) => array_sum(array_intersect_key($s->details['bpjs'] ?? [], array_flip($keys))));
            $first = Carbon::parse($g->min(fn ($s) => $s->payrollRun->period).'-01');
            $salary = $part('Gaji pokok') - $g->sum('absence_deduction');
            $thr = $part('THR keagamaan');
            $insurance = $bpjs(['jkk_perusahaan', 'jkm_perusahaan', 'kesehatan_perusahaan']);
            static::group($x, 'A1', [
                'WorkForSecondEmployer' => 'No', 'TaxPeriodMonthStart' => $first->month, 'TaxPeriodMonthEnd' => $end->month, 'TaxPeriodYear' => (string) $end->year, 'CounterpartOpt' => 'Resident', 'CounterpartPassport' => null, 'CounterpartTin' => static::employeeTin($e),
                'TaxExemptOpt' => $e->ptkp, 'StatusOfWithholding' => $first->month === 1 && $end->month === 12 ? 'FullYear' : 'PartialYear', 'CounterpartPosition' => $e->position?->name ?: 'Staf', 'TaxObjectCode' => '21-100-01', 'NumberOfMonths' => 0,
                'SalaryPensionJhtTht' => round($salary), 'GrossUpOpt' => 'No', 'IncomeTaxBenefit' => 0, 'OtherBenefit' => round($g->sum('taxable') - $salary - $thr - $insurance), 'Honorarium' => 0, 'InsurancePaidByEmployer' => round($insurance), 'Natura' => 0, 'TantiemBonusThr' => round($thr),
                'PensionContributionJhtThtFee' => round($bpjs(['jht_karyawan', 'jp_karyawan'])), 'Zakat' => 0, 'PrevWhTaxSlip' => null, 'TaxCertificate' => 'N/A', 'Article21IncomeTax' => 0, 'IDPlaceOfBusinessActivity' => static::nitku(), 'WithholdingDate' => $end->format('Y-m-d'),
            ]);
        }

        return static::close($x, $rows->count(), 'Bukti potong A1 hanya untuk Desember atau bulan karyawan keluar. Untuk bulan ini pakai Bukti potong bulanan.');
    }

    protected static function annual(Payslip $s): bool
    {
        return str_starts_with($s->details['metode_pajak'] ?? '', 'Pasal 17');
    }

    protected static function payslips(callable $scope): Collection
    {
        return Payslip::with('employee.position', 'payrollRun')->whereHas('payrollRun', fn ($q) => $scope($q->whereIn('status', ['posted', 'dibayar'])))->get()->groupBy('employee_id');
    }

    /** Rekap PPh 21 per karyawan untuk pelaporan e-Bupot. */
    public static function pph21(string $period): array
    {
        return Payslip::with('employee')->whereHas('payrollRun', fn ($q) => $q->where('period', $period)->whereIn('status', ['posted', 'dibayar']))->get()->groupBy('employee_id')->map(function ($g) {
            $e = $g->first()->employee;

            return [$e->nik, $e->npwp, $e->name, $e->ptkp, $g->first()->ter_category, $g->max('ter_rate'), $g->sum('taxable'), $g->sum('pph21')];
        })->values()->all();
    }

    protected static function open(string $root, string $tin, ?string $schema = null): \XMLWriter
    {
        $x = new \XMLWriter;
        $x->openMemory();
        $x->setIndent(true);
        $x->startDocument('1.0', 'utf-8');
        $x->startElement($root);
        $x->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $schema && $x->writeAttribute('xsi:noNamespaceSchemaLocation', $schema);
        $x->writeElement('TIN', $tin);

        return $x;
    }

    /** Null menjadi elemen kosong bertanda nil, angka ditulis tanpa pemisah ribuan. */
    protected static function group(\XMLWriter $x, string $name, array $fields): void
    {
        $x->startElement($name);
        foreach ($fields as $key => $value) {
            $x->startElement($key);
            $value === null ? $x->writeAttribute('xsi:nil', 'true') : $x->text(is_string($value) ? $value : static::num((float) $value));
            $x->endElement();
        }
        $x->endElement();
    }

    protected static function close(\XMLWriter $x, int $count, string $empty): string
    {
        if (! $count) {
            throw new BizException($empty);
        }
        $x->endElement();
        $x->endElement();
        $x->endDocument();

        return $x->outputMemory();
    }

    protected static function tin(): string
    {
        $tin = static::digits(Tenant::require()->npwp);

        return strlen($tin) === 16 ? $tin : throw new BizException('NPWP perusahaan harus 16 digit. Lengkapi di Pengaturan > Perusahaan.');
    }

    protected static function nitku(): string
    {
        return str_pad(static::digits(Tenant::require()->nitku) ?: static::tin().'000000', 22, '0');
    }

    protected static function partnerTin(?Partner $p): string
    {
        foreach ([static::digits($p?->npwp), static::digits($p?->nik)] as $n) {
            if (strlen($n) === 16) {
                return $n;
            }
        }
        throw new BizException('NPWP atau NIK 16 digit belum diisi untuk '.($p?->name ?? 'mitra').'.');
    }

    protected static function employeeTin(?Employee $e): string
    {
        foreach ([static::digits($e?->nik), static::digits($e?->npwp)] as $n) {
            if (strlen($n) === 16) {
                return $n;
            }
        }
        throw new BizException('NIK 16 digit belum diisi untuk '.($e?->name ?? 'karyawan').'.');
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
