<?php

namespace App\Erp;

use App\Exceptions\BizException;
use App\Models\Account;
use App\Models\Company;
use App\Models\Tax;
use App\Models\Warehouse;
use App\Services\CompanySetup;
use App\Services\GatewayService;
use App\Support\Tenant;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;

/** Isi halaman Pengaturan > Perusahaan. Nilai di bawah "s." disimpan terenkripsi di kolom settings. */
class CompanyForm
{
    public const SECRETS = ['gateway.key', 'gateway.callback', 'whatsapp.token', 'ai.key'];

    public static function schema(): array
    {
        $num = fn (string $key, string $label, mixed $default = null, ?string $help = null) => TextInput::make('s.'.$key)->label($label)->numeric()->placeholder($default === null ? null : (string) $default)->helperText($help);
        $on = fn (string $key, string $label, ?string $help = null) => Toggle::make('s.'.$key)->label($label)->inline(false)->helperText($help);
        $secret = fn (string $key, string $label, ?string $help = null) => TextInput::make('s.'.$key)->label($label)->password()->autocomplete('new-password')->placeholder(Tenant::setting($key) ? 'Sudah tersimpan. Kosongkan bila tidak diubah.' : null)->helperText($help ?? 'Tulis tanda - untuk menghapus.');
        $cols = ['default' => 1, 'md' => 2, 'xl' => 3];
        $labels = ['kas' => 'Kas', 'bank' => 'Bank', 'gateway' => 'Dana di payment gateway', 'piutang' => 'Piutang usaha', 'hutang' => 'Hutang usaha', 'persediaan' => 'Persediaan', 'barang_belum_ditagih' => 'Barang diterima belum ditagih', 'penjualan' => 'Penjualan', 'pendapatan_jasa' => 'Pendapatan jasa', 'retur_penjualan' => 'Retur penjualan', 'hpp' => 'HPP', 'ppn_keluaran' => 'PPN keluaran', 'ppn_masukan' => 'PPN masukan', 'uang_muka_penjualan' => 'Uang muka penjualan', 'uang_muka_pembelian' => 'Uang muka pembelian', 'barang_dalam_proses' => 'Barang dalam proses', 'selisih_stok' => 'Selisih stok', 'beban_gaji' => 'Beban gaji', 'hutang_gaji' => 'Hutang gaji', 'laba_ditahan' => 'Laba ditahan', 'antar_piutang' => 'Piutang antar perusahaan', 'antar_hutang' => 'Hutang antar perusahaan'];
        $defaults = CompanySetup::DEFAULTS + ['antar_piutang' => '1202', 'antar_hutang' => '2105'];

        return [Tabs::make('Pengaturan')->persistTabInQueryString('tab')->tabs([
            Tab::make('Profil')->schema([Section::make()->columns($cols)->schema([
                TextInput::make('name')->label('Nama perusahaan')->required()->maxLength(150), TextInput::make('legal_name')->label('Nama badan hukum')->maxLength(150), TextInput::make('phone')->label('Telepon')->maxLength(50),
                TextInput::make('email')->label('Email')->email(), TextInput::make('city')->label('Kota')->maxLength(100),
                Select::make('parent_id')->label('Anak perusahaan dari')->options(fn () => auth()->user()->getTenants(filament()->getPanel('app'))->whereNotIn('id', [Tenant::id()])->where('parent_id', '!=', Tenant::id())->pluck('name', 'id'))->helperText('Dipakai untuk laporan konsolidasi.'),
                TextInput::make('npwp')->label('NPWP (16 digit)')->maxLength(30), TextInput::make('nitku')->label('NITKU/ID TKU')->maxLength(30)->helperText('Dipakai di XML Coretax.'),
                FileUpload::make('logo')->label('Logo')->image()->disk('public')->directory(fn () => 'logo/'.Tenant::id())->maxSize(1024),
                Textarea::make('address')->label('Alamat')->rows(2)->columnSpanFull(),
            ])]),
            Tab::make('Akuntansi')->schema([
                Section::make('Kunci periode')->columns($cols)->schema([DatePicker::make('s.lock_date')->label('Transaksi dikunci sampai')->helperText('Tidak ada jurnal baru atau perubahan sampai tanggal ini.')]),
                Section::make('Akun bawaan')->description('Akun yang dipakai jurnal otomatis.')->columns($cols)->collapsed()->schema(array_map(fn ($key) => Select::make('s.accounts.'.$key)->label($labels[$key])->searchable()->placeholder('Bawaan: '.$defaults[$key])
                    ->options(fn () => Account::where('is_group', false)->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->code => $a->code.' · '.$a->name])), array_keys($labels))),
            ]),
            Tab::make('Jual & beli')->schema([
                Section::make('Penjualan')->columns($cols)->schema([
                    $on('sales.allow_below_min', 'Boleh jual di bawah harga minimum'),
                    Select::make('s.sales.commission_basis')->label('Komisi dihitung dari')->options(['faktur' => 'Faktur terbit', 'lunas' => 'Faktur yang sudah lunas'])->placeholder('Faktur terbit'),
                    Select::make('s.project.tax_id')->label('Pajak tagihan proyek')->options(fn () => Tax::where('is_active', true)->pluck('name', 'id')),
                ]),
                Section::make('Pembelian')->columns($cols)->schema([
                    $num('purchase.over_receive', 'Toleransi terima lebih (%)', 0), $num('purchase.price_tolerance', 'Toleransi beda harga faktur (%)', 2),
                    $on('purchase.strict_match', 'Tolak faktur yang tidak cocok dengan PO/penerimaan', 'Pencocokan tiga arah. Bila mati, hanya diberi catatan.'),
                    $on('purchase.vendor_signup', 'Pemasok baru boleh mendaftar sendiri', 'Alamat portal: '.route('pemasok', Tenant::get()?->slug ?? '-')),
                ]),
                Section::make('Stok')->columns($cols)->schema([
                    Select::make('s.stock.default_warehouse')->label('Gudang utama')->options(fn () => Warehouse::where('is_active', true)->pluck('name', 'id')), $on('stock.allow_negative', 'Boleh stok minus'),
                ]),
                Section::make('Kasir dan poin')->columns($cols)->schema([
                    $on('pos.tax_inclusive', 'Harga di kasir sudah termasuk pajak'), $num('pos.max_discount', 'Diskon kasir paling besar (%)', 100), TextInput::make('s.pos.footer')->label('Pesan di bawah struk')->maxLength(200),
                    $num('loyalty.spend_per_point', 'Belanja per 1 poin (Rp)', 0, 'Kosongkan bila tidak memakai poin.'), $num('loyalty.point_value', 'Nilai tukar 1 poin (Rp)', 0),
                ]),
                Section::make('Toko online')->columns($cols)->schema([$on('shop.open', 'Buka toko online'), TextInput::make('s.shop.tagline')->label('Kalimat pembuka toko')->maxLength(200), $num('shop.shipping', 'Ongkos kirim tetap (Rp)', 0)]),
            ]),
            Tab::make('SDM & gaji')->schema([
                Section::make('Kehadiran')->columns($cols)->schema([
                    Select::make('s.hr.week_days')->label('Hari kerja seminggu')->options([5 => '5 hari', 6 => '6 hari'])->placeholder('5 hari'), $num('hr.office.lat', 'Lintang kantor'), $num('hr.office.lng', 'Bujur kantor'),
                    $num('hr.office.radius', 'Radius absen (meter)', null, 'Kosongkan bila lokasi tidak dicek.'), $on('hr.allow_outside', 'Boleh absen di luar radius', 'Jaraknya tetap tercatat.'), $on('hr.selfie', 'Wajib foto wajah saat absen', 'Fotonya hanya bisa dibuka karyawan itu dan bagian SDM.'),
                ]),
                Section::make('Penggajian')->columns($cols)->schema([$on('payroll.deduct_absence', 'Potong gaji untuk hari alpa'), $on('payroll.include_commission', 'Masukkan komisi sales ke gaji'), $num('payroll.work_days', 'Hari kerja sebulan', config('erp.payroll.work_days'))]),
                Section::make('Iuran BPJS')->description('Kosongkan untuk memakai angka bawaan. Cocokkan dengan aturan yang sedang berlaku.')->columns($cols)->collapsed()->schema(array_map(fn ($k, $l) => $num('payroll.'.$k, $l, config('erp.payroll.'.$k)),
                    ['jht_employee', 'jht_employer', 'jp_employee', 'jp_employer', 'jp_cap', 'jkk_employer', 'jkm_employer', 'health_employee', 'health_employer', 'health_cap'],
                    ['JHT karyawan %', 'JHT perusahaan %', 'JP karyawan %', 'JP perusahaan %', 'Batas upah JP (Rp)', 'JKK %', 'JKM %', 'Kesehatan karyawan %', 'Kesehatan perusahaan %', 'Batas upah kesehatan (Rp)'])),
            ]),
            Tab::make('Layanan')->schema([Section::make('Batas waktu tiket (jam)')->columns($cols)->schema([$num('sla.mendesak', 'Mendesak'), $num('sla.tinggi', 'Tinggi'), $num('sla.sedang', 'Sedang'), $num('sla.rendah', 'Rendah'), $on('sla.work_hours_only', 'Hitung hanya jam kerja (08.00-17.00)')])]),
            Tab::make('Penomoran')->schema([Section::make()->description('Pola: {YYYY} tahun, {YY} dua angka tahun, {MM} bulan, {####} nomor urut. Kosongkan untuk pola bawaan.')->columns($cols)->schema(collect(config('erp.numbering'))->map(fn ($n, $key) => TextInput::make('s.numbering.'.$key)->label(static::numberLabel($key))->placeholder($n['format'])->maxLength(60)->regex('/\{#+\}/'))->values()->all())]),
            Tab::make('Integrasi')->schema([
                Section::make('Payment gateway')->description('Untuk tautan bayar di faktur. Alamat webhook: '.route('webhook.bayar', [Tenant::get()?->slug ?? '-', Tenant::setting('gateway.provider') ?: 'midtrans']))->columns($cols)->schema([
                    Select::make('s.gateway.provider')->label('Penyedia')->options(GatewayService::PROVIDERS), $secret('gateway.key', 'Server key / secret key'), $secret('gateway.callback', 'Token verifikasi webhook (Xendit)'), $on('gateway.live', 'Mode produksi', 'Matikan selama memakai kunci sandbox Midtrans.'),
                ]),
                Section::make('WhatsApp')->columns($cols)->schema([Select::make('s.whatsapp.driver')->label('Penyedia')->options(['fonnte' => 'Fonnte', 'cloud' => 'WhatsApp Cloud API (Meta)']), $secret('whatsapp.token', 'Token'), TextInput::make('s.whatsapp.phone_id')->label('Phone number ID (Cloud API)')]),
                Section::make('Asisten data (AI)')->description('Opsional, memakai kunci API Claude milik Anda sendiri. Ringkasan angka perusahaan dikirim ke Anthropic setiap kali ada pertanyaan.')->columns($cols)->schema([$secret('ai.key', 'Kunci API'), TextInput::make('s.ai.model')->label('Model')->placeholder('claude-opus-5-6')->maxLength(60)]),
            ]),
        ])];
    }

    protected static function numberLabel(string $key): string
    {
        [$table, $type] = array_pad(explode('.', $key), 2, null);
        if ($table === 'documents') {
            return config('erp.documents')[$type]['label'] ?? $type;
        }

        return ['journals' => 'Jurnal', 'payments.terima' => 'Pembayaran masuk', 'payments.bayar' => 'Pembayaran keluar', 'cash_transactions.masuk' => 'Kas masuk', 'cash_transactions.keluar' => 'Kas keluar', 'cash_transactions.transfer' => 'Transfer kas', 'billing_receipts' => 'Tanda terima faktur', 'stock_entries.transfer' => 'Transfer stok', 'stock_entries.masuk' => 'Penyesuaian masuk', 'stock_entries.keluar' => 'Penyesuaian keluar', 'stock_entries.opname' => 'Stok opname', 'pickings' => 'Tugas gudang', 'landed_costs' => 'Biaya impor/angkut', 'production_orders' => 'Perintah produksi', 'quality_checks' => 'Pemeriksaan mutu', 'maintenance_orders' => 'Perawatan', 'engineering_changes' => 'Perubahan BOM', 'contracts' => 'Kontrak', 'expense_claims' => 'Klaim biaya', 'employee_loans' => 'Pinjaman karyawan', 'tickets' => 'Tiket', 'service_orders' => 'Perintah servis', 'rentals' => 'Sewa', 'projects' => 'Proyek', 'partners' => 'Kode mitra', 'products' => 'SKU produk', 'employees' => 'Kode karyawan', 'assets' => 'Kode aset', 'boms' => 'Kode BOM', 'machines' => 'Kode mesin'][$key] ?? $key;
    }

    public static function save(Company $company, array $data): void
    {
        $new = $data['s'] ?? [];
        unset($data['s']);
        if (! empty($data['parent_id']) && ! auth()->user()->getTenants(filament()->getPanel('app'))->contains('id', (int) $data['parent_id'])) {
            throw new BizException('Perusahaan induk tidak dikenal.');
        }
        foreach (self::SECRETS as $key) {
            $value = trim((string) data_get($new, $key));
            if ($value === '') {
                data_forget($new, $key);
            } elseif ($value === '-') {
                data_set($new, $key, null);
            }
        }
        $company->update($data + ['settings' => static::strip(array_replace_recursive($company->settings ?? [], $new))]);
        Tenant::set($company->refresh());
    }

    /** Isian kosong dibuang supaya kembali ke nilai bawaan. */
    protected static function strip(array $values): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            $value = is_array($value) ? static::strip($value) : $value;
            if ($value !== null && $value !== '' && $value !== []) {
                $out[$key] = $value;
            }
        }

        return $out;
    }
}
