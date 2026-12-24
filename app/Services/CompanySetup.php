<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\LeadStage;
use App\Models\LeaveType;
use App\Models\Partner;
use App\Models\PayrollComponent;
use App\Models\PosRegister;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Tax;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Menyiapkan perusahaan baru sampai langsung bisa dipakai. */
class CompanySetup
{
    /** Kegunaan => kode akun bawaan. Bisa diganti per perusahaan di pengaturan. */
    public const DEFAULTS = [
        'kas' => '1101', 'bank' => '1102', 'gateway' => '1105', 'giro_masuk' => '1106',
        'piutang' => '1201', 'piutang_karyawan' => '1203', 'persediaan' => '1301', 'barang_dalam_proses' => '1303',
        'ppn_masukan' => '1401', 'pph_dimuka' => '1402', 'uang_muka_pembelian' => '1404',
        'aset_tetap' => '1501', 'akum_susut' => '1509',
        'hutang' => '2101', 'barang_belum_ditagih' => '2102', 'giro_keluar' => '2103', 'uang_muka_penjualan' => '2104',
        'ppn_keluaran' => '2201', 'hutang_pph' => '2202', 'hutang_gaji' => '2301', 'hutang_bpjs' => '2302', 'hutang_reimburse' => '2303', 'titipan_deposit' => '2304',
        'modal' => '3101', 'laba_ditahan' => '3201', 'saldo_awal' => '3301',
        'penjualan' => '4101', 'pendapatan_jasa' => '4102', 'retur_penjualan' => '4103', 'pendapatan_ongkir' => '4104', 'pendapatan_sewa' => '4105',
        'hpp' => '5101', 'selisih_harga_beli' => '5102', 'selisih_stok' => '5103', 'overhead_dibebankan' => '5105', 'tenaga_dibebankan' => '5104',
        'beban_gaji' => '6101', 'beban_bpjs' => '6102', 'beban_umum' => '6201', 'beban_susut' => '6301', 'beban_perawatan' => '6204', 'beban_armada' => '6205',
        'laba_kurs' => '7101', 'laba_aset' => '7102', 'pendapatan_denda' => '7103',
        'beban_admin_bank' => '8101', 'pembulatan' => '8102', 'beban_sewa' => '6203', 'beban_bunga' => '8103',
        'cadangan_piutang' => '1204', 'aset_kontrak' => '1405', 'aset_hak_guna' => '1510', 'susut_hak_guna' => '1519', 'pajak_tangguhan' => '1601',
        'liabilitas_kontrak' => '2106', 'hutang_pph_badan' => '2203', 'liabilitas_sewa' => '2402',
        'beban_susut_hak_guna' => '6302', 'beban_piutang' => '6303', 'beban_pajak' => '8201',
    ];

    /** kode, nama, tipe, subtipe, kelompok? */
    public const CHART = [
        ['1000', 'ASET', 'aset', 'aset_lancar', true],
        ['1101', 'Kas', 'aset', 'kas'], ['1102', 'Bank BCA', 'aset', 'bank'], ['1103', 'Bank Mandiri', 'aset', 'bank'], ['1104', 'Kas kecil', 'aset', 'kas'],
        ['1105', 'Dana di payment gateway', 'aset', 'bank'], ['1106', 'Giro masuk belum cair', 'aset', 'aset_lancar'],
        ['1201', 'Piutang usaha', 'aset', 'piutang'], ['1202', 'Piutang antar perusahaan', 'aset', 'aset_lancar'], ['1203', 'Piutang karyawan', 'aset', 'aset_lancar'], ['1204', 'Cadangan kerugian piutang', 'aset', 'aset_lancar'],
        ['1301', 'Persediaan barang', 'aset', 'persediaan'], ['1302', 'Persediaan bahan baku', 'aset', 'persediaan'], ['1303', 'Barang dalam proses', 'aset', 'persediaan'],
        ['1401', 'PPN masukan', 'aset', 'aset_lancar'], ['1402', 'PPh dibayar di muka', 'aset', 'aset_lancar'], ['1403', 'Biaya dibayar di muka', 'aset', 'aset_lancar'], ['1404', 'Uang muka pembelian', 'aset', 'aset_lancar'], ['1405', 'Aset kontrak', 'aset', 'aset_lancar'],
        ['1501', 'Peralatan dan mesin', 'aset', 'aset_tetap'], ['1502', 'Kendaraan', 'aset', 'aset_tetap'], ['1503', 'Bangunan', 'aset', 'aset_tetap'], ['1509', 'Akumulasi penyusutan', 'aset', 'akum_susut'],
        ['1510', 'Aset hak guna', 'aset', 'aset_tetap'], ['1519', 'Akumulasi penyusutan aset hak guna', 'aset', 'akum_susut'], ['1601', 'Aset pajak tangguhan', 'aset', 'aset_lain'],
        ['2000', 'KEWAJIBAN', 'kewajiban', 'kewajiban_lancar', true],
        ['2101', 'Hutang usaha', 'kewajiban', 'hutang'], ['2102', 'Barang diterima belum ditagih', 'kewajiban', 'kewajiban_lancar'], ['2103', 'Giro keluar belum cair', 'kewajiban', 'kewajiban_lancar'],
        ['2104', 'Uang muka penjualan', 'kewajiban', 'kewajiban_lancar'], ['2105', 'Hutang antar perusahaan', 'kewajiban', 'kewajiban_lancar'], ['2106', 'Liabilitas kontrak', 'kewajiban', 'kewajiban_lancar'],
        ['2201', 'PPN keluaran', 'kewajiban', 'kewajiban_lancar'], ['2202', 'Hutang PPh', 'kewajiban', 'kewajiban_lancar'], ['2203', 'Hutang PPh badan', 'kewajiban', 'kewajiban_lancar'],
        ['2301', 'Hutang gaji', 'kewajiban', 'kewajiban_lancar'], ['2302', 'Hutang BPJS', 'kewajiban', 'kewajiban_lancar'], ['2303', 'Hutang klaim karyawan', 'kewajiban', 'kewajiban_lancar'], ['2304', 'Titipan deposit sewa', 'kewajiban', 'kewajiban_lancar'],
        ['2401', 'Hutang bank jangka panjang', 'kewajiban', 'kewajiban_panjang'], ['2402', 'Liabilitas sewa', 'kewajiban', 'kewajiban_panjang'],
        ['3000', 'EKUITAS', 'ekuitas', 'ekuitas', true],
        ['3101', 'Modal disetor', 'ekuitas', 'ekuitas'], ['3102', 'Prive', 'ekuitas', 'ekuitas'], ['3201', 'Laba ditahan', 'ekuitas', 'ekuitas'], ['3301', 'Ekuitas saldo awal', 'ekuitas', 'ekuitas'],
        ['4000', 'PENDAPATAN', 'pendapatan', 'pendapatan', true],
        ['4101', 'Penjualan barang', 'pendapatan', 'pendapatan'], ['4102', 'Pendapatan jasa', 'pendapatan', 'pendapatan'], ['4103', 'Retur penjualan', 'pendapatan', 'pendapatan'], ['4104', 'Pendapatan ongkos kirim', 'pendapatan', 'pendapatan'], ['4105', 'Pendapatan sewa', 'pendapatan', 'pendapatan'],
        ['5000', 'HARGA POKOK', 'beban', 'hpp', true],
        ['5101', 'Harga pokok penjualan', 'beban', 'hpp'], ['5102', 'Selisih harga beli', 'beban', 'hpp'], ['5103', 'Selisih stok', 'beban', 'hpp'], ['5104', 'Tenaga kerja dibebankan ke produksi', 'beban', 'hpp'], ['5105', 'Overhead dibebankan ke produksi', 'beban', 'hpp'],
        ['6000', 'BEBAN USAHA', 'beban', 'beban', true],
        ['6101', 'Beban gaji', 'beban', 'beban'], ['6102', 'Beban BPJS', 'beban', 'beban'], ['6201', 'Beban umum dan administrasi', 'beban', 'beban'], ['6202', 'Beban listrik, air, internet', 'beban', 'beban'], ['6203', 'Beban sewa', 'beban', 'beban'],
        ['6204', 'Beban perawatan', 'beban', 'beban'], ['6205', 'Beban kendaraan', 'beban', 'beban'], ['6206', 'Beban pemasaran', 'beban', 'beban'], ['6207', 'Beban perjalanan', 'beban', 'beban'], ['6301', 'Beban penyusutan', 'beban', 'beban'], ['6302', 'Beban penyusutan aset hak guna', 'beban', 'beban'], ['6303', 'Beban kerugian piutang', 'beban', 'beban'],
        ['7000', 'PENDAPATAN LAIN', 'pendapatan', 'pendapatan_lain', true],
        ['7101', 'Laba/rugi selisih kurs', 'pendapatan', 'pendapatan_lain'], ['7102', 'Laba/rugi pelepasan aset', 'pendapatan', 'pendapatan_lain'], ['7103', 'Pendapatan denda dan lain-lain', 'pendapatan', 'pendapatan_lain'],
        ['8000', 'BEBAN LAIN', 'beban', 'beban_lain', true],
        ['8101', 'Beban administrasi bank', 'beban', 'beban_lain'], ['8102', 'Pembulatan', 'beban', 'beban_lain'], ['8103', 'Beban bunga', 'beban', 'beban_lain'], ['8201', 'Beban pajak penghasilan', 'beban', 'beban_lain'],
    ];

    public const ROLES = [
        'Pemilik' => ['*'],
        'Keuangan' => ['akuntansi.*', 'penjualan.lihat', 'pembelian.lihat', 'persediaan.lihat', 'laporan.*', 'dokumen.*', 'penggajian.lihat'],
        'Penjualan' => ['crm.*', 'penjualan.lihat', 'penjualan.buat', 'penjualan.ubah', 'penjualan.proses', 'persediaan.lihat', 'dokumen.lihat', 'dokumen.buat'],
        'Pembelian' => ['pembelian.lihat', 'pembelian.buat', 'pembelian.ubah', 'pembelian.proses', 'persediaan.lihat', 'dokumen.lihat', 'dokumen.buat'],
        'Gudang' => ['persediaan.lihat', 'persediaan.buat', 'persediaan.ubah', 'persediaan.proses', 'pembelian.lihat', 'penjualan.lihat'],
        'Produksi' => ['manufaktur.*', 'persediaan.lihat'],
        'HRD' => ['sdm.*', 'penggajian.*', 'dokumen.*'],
        'K3 & Lingkungan' => ['lingkungan.*', 'manufaktur.lihat', 'dokumen.lihat'],
        'Pabean' => ['pabean.*', 'persediaan.lihat', 'pembelian.lihat', 'penjualan.lihat'],
        'Petugas Bea Cukai' => ['pabean.lihat'],
        'Kasir' => ['pos.lihat', 'pos.buat', 'pos.proses'],
        'Proyek & Layanan' => ['proyek.*', 'layanan.*', 'dokumen.*'],
        'Karyawan' => [],
    ];

    public static function create(array $attrs, ?User $owner = null): Company
    {
        return DB::transaction(function () use ($attrs, $owner) {
            $attrs['slug'] ??= static::slug($attrs['name']);
            $company = Company::create($attrs);

            return Tenant::run($company, function () use ($company, $owner) {
                static::accounts();
                static::masters();
                foreach (self::ROLES as $name => $permissions) {
                    Role::create(['name' => $name, 'permissions' => $permissions]);
                }
                if ($owner) {
                    $company->users()->attach($owner->id, ['role_id' => Role::where('name', 'Pemilik')->value('id')]);
                }

                return $company->refresh();
            });
        });
    }

    public static function slug(string $name): string
    {
        $base = Str::slug($name) ?: 'perusahaan';
        for ($i = 1, $slug = $base; Company::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    protected static function accounts(): void
    {
        $parents = [];
        foreach (self::CHART as $row) {
            [$code, $name, $type, $subtype] = $row;
            $group = $row[4] ?? false;
            $account = Account::create([
                'code' => $code, 'name' => $name, 'type' => $type, 'subtype' => $subtype, 'is_group' => $group,
                'parent_id' => $group ? null : ($parents[$code[0]] ?? null),
            ]);
            if ($group) {
                $parents[$code[0]] = $account->id;
            }
        }
    }

    protected static function masters(): void
    {
        foreach ([['IDR', 'Rupiah', 'Rp'], ['USD', 'Dolar AS', '$'], ['SGD', 'Dolar Singapura', 'S$'], ['EUR', 'Euro', '€'], ['CNY', 'Yuan', '¥'], ['JPY', 'Yen', '¥'], ['MYR', 'Ringgit', 'RM']] as [$c, $n, $s]) {
            Currency::firstOrCreate(['code' => $c], ['name' => $n, 'symbol' => $s]);
        }
        CurrencyRate::create(['currency' => 'IDR', 'date' => '2020-01-01', 'rate' => 1]);

        $out = Ledger::account('ppn_keluaran')->id;
        $in = Ledger::account('ppn_masukan')->id;
        // PPN 12% dengan DPP nilai lain 11/12 (PMK 131/2024) menghasilkan beban efektif 11%.
        Tax::create(['code' => 'PPN', 'name' => 'PPN 12% x 11/12 (efektif 11%)', 'rate' => 12, 'dpp_factor' => 11 / 12, 'trx_code' => '04', 'sales_account_id' => $out, 'purchase_account_id' => $in]);
        Tax::create(['code' => 'PPN12', 'name' => 'PPN 12% barang mewah', 'rate' => 12, 'dpp_factor' => 1, 'trx_code' => '01', 'sales_account_id' => $out, 'purchase_account_id' => $in]);
        Tax::create(['code' => 'PPN0', 'name' => 'PPN 0% (ekspor)', 'rate' => 0, 'dpp_factor' => 1, 'trx_code' => null, 'sales_account_id' => $out, 'purchase_account_id' => $in]);

        foreach ([['PCS', 'Pcs', 'UM.0021'], ['UNIT', 'Unit', 'UM.0018'], ['BOX', 'Boks', 'UM.0022'], ['LUSIN', 'Lusin', 'UM.0017'], ['KG', 'Kilogram', 'UM.0003'], ['GR', 'Gram', 'UM.0004'], ['LTR', 'Liter', 'UM.0007'], ['MTR', 'Meter', 'UM.0013'], ['SET', 'Set', 'UM.0019'], ['JAM', 'Jam', 'UM.0027'], ['HARI', 'Hari', 'UM.0026'], ['LEMBAR', 'Lembar', 'UM.0020']] as [$c, $n, $u]) {
            Unit::create(['code' => $c, 'name' => $n, 'coretax_code' => $u]);
        }

        $branch = Branch::create(['code' => 'PST', 'name' => 'Pusat']);
        $wh = Warehouse::create(['code' => 'GU', 'name' => 'Gudang Utama', 'branch_id' => $branch->id]);
        Warehouse::create(['code' => 'REJ', 'name' => 'Gudang Reject', 'branch_id' => $branch->id, 'kind' => 'reject']);
        PosRegister::create(['name' => 'Kasir 1', 'branch_id' => $branch->id, 'warehouse_id' => $wh->id, 'cash_account_id' => Ledger::account('kas')->id, 'bank_account_id' => Ledger::account('bank')->id]);
        Partner::create(['code' => 'UMUM', 'name' => 'Pelanggan Umum', 'kind' => 'perorangan']);

        foreach ([['Baru', 10, 'terbuka', 'gray'], ['Kualifikasi', 25, 'terbuka', 'info'], ['Penawaran', 50, 'terbuka', 'warning'], ['Negosiasi', 75, 'terbuka', 'primary'], ['Menang', 100, 'menang', 'success'], ['Kalah', 0, 'kalah', 'danger']] as $i => [$n, $p, $k, $c]) {
            LeadStage::create(['name' => $n, 'probability' => $p, 'kind' => $k, 'color' => $c, 'position' => $i]);
        }
        foreach ([['Cuti tahunan', true, true, 12], ['Sakit', false, true, null], ['Melahirkan', false, true, 90], ['Izin tidak dibayar', false, false, null], ['Menikah', false, true, 3]] as [$n, $q, $p, $m]) {
            LeaveType::create(['name' => $n, 'deduct_quota' => $q, 'is_paid' => $p, 'max_days' => $m]);
        }
        Shift::create(['name' => 'Reguler', 'starts' => '08:00', 'ends' => '17:00']);
        PayrollComponent::create(['name' => 'Tunjangan transport', 'kind' => 'tunjangan', 'amount' => 0, 'for_all' => false]);
    }
}
