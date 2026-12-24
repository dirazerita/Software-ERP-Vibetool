<?php

namespace App\Filament\Resources\Pengaturan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Webhook;
use App\Services\AutomationService;

class WebhookResource extends ErpResource
{
    protected static ?string $model = Webhook::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-signal';

    public static ?string $module = 'pengaturan';

    public static ?string $cluster_ = 'Integrasi';

    public static int $order = 50;

    public static array $names = ['Webhook', 'Webhook'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req(),
            F::text('url', 'Alamat (https)')->req()->tune(fn ($c) => $c->url()->startsWith('https://')),
            F::text('secret', 'Kunci tanda tangan')->form()->default(fn () => bin2hex(random_bytes(16)))->help('Dipakai untuk memeriksa header X-ERP-Signature (HMAC SHA-256).'),
            F::select('events', 'Peristiwa', AutomationService::eventOptions())->form()->req()->full()->tune(fn ($c) => $c->multiple()->native(false)->searchable()),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageWebhook::route('/'),
        ];
    }
}
