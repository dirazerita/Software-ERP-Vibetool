<?php

namespace App\Erp\Actions;

use App\Erp\Act;
use App\Models\RevenueContract;
use App\Services\RevenueService;
use App\Support\Perm;
use App\Support\Rp;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

/** Tombol di rincian kontrak pendapatan. */
class RevenueActions
{
    /** @return Action[] */
    public static function all(): array
    {
        $on = fn (?string $method = null) => fn (RevenueContract $record) => $record->status === 'aktif' && Perm::can('akuntansi', 'proses') && (! $method || $record->obligations->contains(fn ($o) => $o->method === $method && ! $o->satisfied_at && $o->progress < 100));
        $pick = fn (string $method) => Select::make('janji')->label('Barang atau jasa')->options(fn (?RevenueContract $record) => $record?->obligations->where('method', $method)->whereNull('satisfied_at')->pluck('name', 'id')->all() ?? [])->required();
        $date = fn () => DatePicker::make('tanggal')->label('Tanggal')->default(now())->required();
        $say = fn (float $v) => 'Pendapatan '.Rp::f($v).' diakui.';

        return [
            Act::make('aktifkan', 'Aktifkan', 'heroicon-m-check', fn (RevenueContract $record) => RevenueService::activate($record), 'Kontrak aktif. Harganya sudah dibagi ke tiap janji.', 'primary', [], 'Setelah aktif, isi kontrak hanya bisa diubah lewat Ubah harga kontrak.')->visible(fn (RevenueContract $record) => $record->status === 'draft' && Perm::can('akuntansi', 'proses')),
            Act::make('serahkan', 'Sudah diserahkan', 'heroicon-m-truck', fn (RevenueContract $record, array $data) => $say(RevenueService::satisfy($record, (int) $data['janji'], $data['tanggal'])), null, 'primary', [$pick('sekaligus'), $date()])->visible($on('sekaligus')),
            Act::make('kemajuan', 'Perbarui kemajuan', 'heroicon-m-chart-bar', fn (RevenueContract $record, array $data) => $say(RevenueService::progress($record, (int) $data['janji'], (float) $data['persen'], $data['tanggal'])), null, 'primary', [$pick('progres'), TextInput::make('persen')->label('Kemajuan sampai saat ini (%)')->numeric()->minValue(0)->maxValue(100)->required(), $date()])->visible($on('progres')),
            Act::make('akui', 'Akui sampai tanggal', 'heroicon-m-calendar', fn (RevenueContract $record, array $data) => $say(RevenueService::recognize($record, $data['tanggal'])), null, 'gray', [$date()])->visible($on('garis_lurus')),
            Act::make('harga', 'Ubah harga kontrak', 'heroicon-m-pencil', fn (RevenueContract $record, array $data) => $say(RevenueService::modify($record, (float) $data['harga'], (float) $data['bonus'], $data['tanggal'])), null, 'gray', [
                TextInput::make('harga')->label('Harga kontrak')->numeric()->default(fn (?RevenueContract $record) => $record?->price)->required(), TextInput::make('bonus')->label('Perkiraan bonus atau potongan')->numeric()->default(fn (?RevenueContract $record) => $record?->variable_price ?? 0)->required(), $date(),
            ])->visible($on()),
        ];
    }
}
