<?php

namespace App\Erp;

use App\Support\Perm;
use Filament\Pages\Page;

/** Induk halaman khusus (bukan daftar data). */
abstract class ErpPage extends Page
{
    public static ?string $module = null;

    public static ?string $cluster_ = null;

    public static int $order = 50;

    public static bool $menu = true;

    public static string $label = '';

    /** Tindakan minimal di modulnya supaya halaman ini boleh dibuka. */
    protected static string $need = 'lihat';

    public static function permModule(): string
    {
        return Modules::ALL[static::$module][3] ?? 'pengaturan';
    }

    public static function canAccess(): bool
    {
        return static::$module === null || Perm::can(static::permModule(), static::$need);
    }

    public static function getNavigationLabel(): string
    {
        return static::$label;
    }

    public function getTitle(): string
    {
        return static::$label;
    }
}
