<?php

namespace App\Erp;

use App\Models\Account;
use App\Models\Document;
use App\Models\Employee;
use App\Models\User;
use App\Support\Rp;
use App\Support\Tenant;
use Filament\Forms\Components\Select;

/** Pilihan yang sering dipakai di formulir tindakan. */
class Pick
{
    public static function cashOptions(): array
    {
        return Account::whereIn('subtype', ['kas', 'bank'])->where('is_group', false)->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->code.' · '.$a->name])->all();
    }

    public static function cash(string $name = 'account_id', string $label = 'Akun kas/bank'): Select
    {
        return Select::make($name)->label($label)->options(fn () => static::cashOptions())->required()->default(fn () => array_key_first(static::cashOptions()));
    }

    public static function accounts(string $name, string $label, ?array $types = null): Select
    {
        return Select::make($name)->label($label)->searchable()->options(fn () => Account::where('is_group', false)->where('is_active', true)->when($types, fn ($q) => $q->whereIn('type', $types))->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->code.' · '.$a->name])->all());
    }

    public static function openInvoices(?int $partnerId, string $type = 'faktur_jual'): array
    {
        return $partnerId ? Document::where('type', $type)->where('partner_id', $partnerId)->where('status', 'terbuka')->orderBy('due_date')->get()
            ->mapWithKeys(fn ($d) => [$d->id => $d->number.' · sisa '.Rp::f($d->total - $d->paid, $d->currency).($d->due_date ? ' · tempo '.$d->due_date->format('d/m/Y') : '')])->all() : [];
    }

    public static function employees(): array
    {
        return Employee::where('status', 'aktif')->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function users(): array
    {
        return User::whereHas('companies', fn ($q) => $q->where('companies.id', Tenant::id()))->orderBy('name')->pluck('name', 'id')->all();
    }
}
