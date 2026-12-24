<?php

namespace App\Providers\Filament;

use App\Erp\Modules;
use App\Filament\Pages\Beranda;
use App\Filament\Pages\Obrolan;
use App\Filament\Pages\Pengaturan\BahasaLain;
use App\Filament\Pages\Studio\Aplikasi;
use App\Http\Middleware\Bahasa;
use App\Http\Middleware\SetTenant;
use App\Models\Company;
use App\Services\ChatService;
use App\Services\StudioService;
use App\Support\Kamus;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()->id('app')->path('app')
            ->login()->passwordReset()->profile(isSimple: false)
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()->brandName(config('erp.name'))])
            ->tenant(Company::class, slugAttribute: 'slug')
            ->tenantMiddleware([SetTenant::class], isPersistent: true)
            ->brandName(config('erp.name'))
            ->colors(['primary' => static::deeper(Color::Teal), 'gray' => Color::Stone, 'info' => Color::Sky, 'warning' => Color::Amber, 'success' => static::deeper(Color::Emerald), 'danger' => Color::Rose])
            ->font('Plus Jakarta Sans Variable', provider: LocalFontProvider::class)
            ->viteTheme('resources/css/filament/app/theme.css')
            ->maxContentWidth(Width::Full)->sidebarWidth('16.5rem')
            ->sidebarCollapsibleOnDesktop()
            ->databaseTransactions()->databaseNotifications()->databaseNotificationsPolling('60s')
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->unsavedChangesAlerts()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->navigation(fn (NavigationBuilder $builder) => static::menu($builder))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('bagian.merek', ['kelas' => 'erp-merek-samping']))
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_END, fn () => view('bagian.bahasa')->render().view('bagian.merek', ['kelas' => 'erp-merek-masuk'])->render())
            ->userMenuItems([...collect(Kamus::BAHASA)->map(fn ($name, $code) => Action::make('bahasa_'.$code)->label($name)->icon('heroicon-o-language')->url(fn () => route('bahasa', $code))->visible(fn () => app()->getLocale() !== $code))->values()->all(),
                Action::make('bahasa_lain')->label('Bahasa lain')->icon('heroicon-o-language')->url(fn () => BahasaLain::getUrl())->visible(fn () => count(Kamus::pilihan()) > count(Kamus::BAHASA))])
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => view('bagian.sso')->render().(config('erp.demo') ? view('bagian.akun-demo')->render() : ''))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('bagian.kepala'))
            ->middleware([
                EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, AuthenticateSession::class, ShareErrorsFromSession::class,
                PreventRequestForgery::class, Bahasa::class, SubstituteBindings::class, DisableBladeIconComponents::class, DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class]);
    }

    /** Menu samping hanya memuat modul yang sedang dibuka, supaya tidak menjadi daftar seratus baris. */
    protected static function menu(NavigationBuilder $builder): NavigationBuilder
    {
        if (! filament()->getTenant()) {
            return $builder;
        }
        $current = Modules::current();
        $home = NavigationItem::make('Beranda')->icon('heroicon-o-home')->url(fn () => Beranda::getUrl())->isActiveWhen(fn () => request()->routeIs(Beranda::getRouteName()));
        $new = ChatService::unread();
        $chat = NavigationItem::make('Obrolan')->icon('heroicon-o-chat-bubble-left-right')->url(fn () => Obrolan::getUrl())->isActiveWhen(fn () => request()->routeIs(Obrolan::getRouteName()))->badge($new ?: null);
        $groups = [NavigationGroup::make()->items([$home, $chat])];
        if ($current && isset(Modules::ALL[$current])) {
            $clusters = [];
            foreach (Modules::entries($current) as $class) {
                $route = is_subclass_of($class, \Filament\Resources\Resource::class) ? $class::getRouteBaseName().'.*' : $class::getRouteName();
                $clusters[$class::$cluster_ ?? ''][] = NavigationItem::make($class::getNavigationLabel())->icon($class::getNavigationIcon())->url(fn () => $class::getUrl())->isActiveWhen(fn () => request()->routeIs($route));
            }
            if ($current === 'studio') {
                $clusters['Aplikasi'] = [];
                foreach (StudioService::mine() as $m) {
                    $clusters['Aplikasi'][] = NavigationItem::make($m->name)->icon($m->icon)->url(fn () => Aplikasi::getUrl(['m' => $m->slug]))->isActiveWhen(fn () => request()->routeIs(Aplikasi::getRouteName()) && request()->query('m') === $m->slug);
                }
            }
            foreach (array_filter($clusters) as $label => $items) {
                $groups[] = NavigationGroup::make($label ?: null)->items($items);
            }
        } else {
            $groups[] = NavigationGroup::make('Modul')->items(collect(Modules::visible())->map(fn ($m, $key) => NavigationItem::make($m[0])->icon($m[1])->url(fn () => Modules::url($key)))->values()->all());
        }

        return $builder->groups($groups);
    }

    /** Warna digeser satu tingkat lebih tua supaya tombol utama gelap dengan tulisan putih. */
    protected static function deeper(array $c): array
    {
        return [500 => $c[600], 600 => $c[700], 700 => $c[800], 800 => $c[900]] + $c;
    }
}
