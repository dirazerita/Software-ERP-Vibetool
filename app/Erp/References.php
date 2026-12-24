<?php

namespace App\Erp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Mencari apakah sebuah data master masih dirujuk tabel lain sebelum dihapus. */
class References
{
    /** tabel master => [tabel perujuk => kolom] */
    protected const MAP = [
        'partners' => ['documents' => 'partner_id', 'payments' => 'partner_id', 'journal_lines' => 'partner_id', 'projects' => 'partner_id', 'contracts' => 'partner_id', 'subscriptions' => 'partner_id', 'service_orders' => 'partner_id', 'rentals' => 'partner_id', 'tickets' => 'partner_id'],
        'products' => ['document_lines' => 'product_id', 'stock_moves' => 'product_id', 'bom_lines' => 'product_id', 'boms' => 'product_id', 'production_orders' => 'product_id', 'product_kits' => 'component_id'],
        'accounts' => ['journal_lines' => 'account_id', 'payments' => 'account_id', 'cash_transactions' => 'account_id', 'budgets' => 'account_id', 'accounts' => 'parent_id'],
        'warehouses' => ['stock_moves' => 'warehouse_id', 'documents' => 'warehouse_id', 'pos_registers' => 'warehouse_id'],
        'locations' => ['stock_moves' => 'location_id'],
        'units' => ['products' => 'unit_id', 'document_lines' => 'unit_id'],
        'taxes' => ['document_lines' => 'tax_id', 'products' => 'tax_id'],
        'product_categories' => ['products' => 'category_id'],
        'employees' => ['payslips' => 'employee_id', 'attendances' => 'employee_id', 'documents' => 'salesperson_id', 'timesheets' => 'employee_id', 'employee_loans' => 'employee_id', 'expense_claims' => 'employee_id'],
        'departments' => ['employees' => 'department_id'],
        'positions' => ['employees' => 'position_id'],
        'shifts' => ['employees' => 'shift_id'],
        'work_centers' => ['bom_operations' => 'work_center_id', 'production_operations' => 'work_center_id'],
        'boms' => ['production_orders' => 'bom_id'],
        'projects' => ['documents' => 'project_id', 'journal_lines' => 'project_id', 'tasks' => 'project_id', 'timesheets' => 'project_id'],
        'cost_centers' => ['journal_lines' => 'cost_center_id', 'departments' => 'cost_center_id'],
        'price_lists' => ['partners' => 'price_list_id'],
        'lead_stages' => ['leads' => 'lead_stage_id'],
        'leave_types' => ['leave_requests' => 'leave_type_id'],
        'branches' => ['documents' => 'branch_id', 'warehouses' => 'branch_id', 'employees' => 'branch_id'],
        'assets' => ['asset_depreciations' => 'asset_id', 'rental_lines' => 'asset_id'],
        'vehicles' => ['vehicle_logs' => 'vehicle_id'],
        'machines' => ['maintenance_orders' => 'machine_id'],
        'pos_registers' => ['pos_sessions' => 'pos_register_id'],
        'roles' => ['company_user' => 'role_id'],
        'payroll_components' => ['employee_components' => 'payroll_component_id'],
        'job_openings' => ['applicants' => 'job_opening_id'],
    ];

    public static function usedBy(Model $record): ?string
    {
        foreach (self::MAP[$record->getTable()] ?? [] as $table => $column) {
            if (Schema::hasTable($table) && DB::table($table)->where($column, $record->getKey())->exists()) {
                return str_replace('_', ' ', match ($table) {
                    'documents', 'document_lines' => 'dokumen transaksi', 'journal_lines' => 'jurnal', 'stock_moves' => 'kartu stok', 'payslips' => 'slip gaji', 'products' => 'produk', 'partners' => 'pelanggan/pemasok',
                    'employees' => 'karyawan', 'attendances' => 'absensi', 'company_user' => 'pengguna', 'accounts' => 'akun lain', 'tasks' => 'tugas', default => $table,
                });
            }
        }

        return null;
    }
}
