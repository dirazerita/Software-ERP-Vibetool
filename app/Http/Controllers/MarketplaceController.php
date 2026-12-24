<?php

namespace App\Http\Controllers;

use App\Exceptions\BizException;
use App\Filament\Resources\Penjualan\MarketplaceShopResource;
use App\Models\Company;
use App\Services\MarketplaceSync;
use App\Support\Perm;
use App\Support\Tenant;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;

/** Tempat penjual kembali setelah memberi izin di marketplace. */
class MarketplaceController extends Controller
{
    public function kembali(Request $request, string $platform)
    {
        $flow = session()->pull('market');
        abort_unless($flow && $flow['platform'] === $platform && hash_equals($flow['state'], (string) $request->query('state')), 403, 'Proses izin terputus. Ulangi dari halaman Toko marketplace.');
        $company = Company::findOrFail($flow['perusahaan']);
        abort_unless($request->user()->canAccessTenant($company), 403);
        Tenant::set($company);
        Perm::authorize('pengaturan', 'ubah');
        try {
            $n = MarketplaceSync::connect($platform, $request->query());
            Notification::make()->title("$n toko tersambung. Tarik pesanan dan cocokkan barangnya dari sini.")->success()->send();
        } catch (BizException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
        }

        return redirect(MarketplaceShopResource::getUrl('index', panel: 'app', tenant: $company));
    }
}
