<?php

namespace App\Providers\Filament;

use App\Filament\Auth\Login;
use App\Filament\Auth\RequestPasswordReset;
use App\Filament\Auth\ResetPassword;
use App\Filament\NavigationGroup as AppNavigationGroup;
use App\Filament\Pages\Auth\EditProfile;
use App\Services\Assistant\AssistantService;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('app')
            ->path('')
            ->viteTheme('resources/css/filament/app/theme.css')
            ->login(Login::class)
            ->passwordReset(RequestPasswordReset::class, ResetPassword::class)
            ->profile(EditProfile::class, isSimple: false)
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ])
            ->brandName((string) config('branding.name'))
            ->brandLogo(asset((string) config('branding.logo')))
            ->brandLogoHeight('2.75rem')
            ->favicon(asset('favicon.ico'))
            // Diseño semáforo: solo modo claro (no hay versión clara del logo para fondos oscuros).
            ->darkMode(false)
            ->navigationGroups(collect(AppNavigationGroup::cases())
                ->mapWithKeys(fn (AppNavigationGroup $group) => [$group->name => NavigationGroup::fromEnum($group)->collapsed()])
                ->all())
            ->font((string) config('branding.font'))
            ->colors([
                'primary' => Color::generateV3Palette((string) config('branding.colors.navy')),
                'success' => Color::generateV3Palette((string) config('branding.colors.green')),
                'warning' => Color::generateV3Palette((string) config('branding.colors.yellow')),
                'danger' => Color::generateV3Palette((string) config('branding.colors.red')),
                'info' => Color::Blue,
                'gray' => Color::Slate,
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('filament.components.branding-vars'))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => auth()->check() && AssistantService::enabled()
                ? Blade::render('<livewire:assistant-widget />')
                : '')
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn (): View => view('filament.auth.aside'),
                scopes: [Login::class, RequestPasswordReset::class, ResetPassword::class])
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): View => self::help(__('ui.auth.login_help')))
            ->renderHook(PanelsRenderHook::AUTH_PASSWORD_RESET_REQUEST_FORM_BEFORE, fn (): View => self::help(__('ui.auth.request_subheading')))
            ->renderHook(PanelsRenderHook::AUTH_PASSWORD_RESET_REQUEST_FORM_AFTER, fn (): View => self::help(__('ui.auth.request_help', [
                'hours' => max(1, intdiv((int) config('auth.passwords.users.expire'), 60)),
            ])))
            // Los requisitos van en la lista que se pone en verde (App\Support\PasswordPolicy), no repetidos aquí.
            ->renderHook(PanelsRenderHook::AUTH_PASSWORD_RESET_RESET_FORM_BEFORE, fn (): View => self::help(__('ui.auth.reset_subheading')))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    private static function help(string $text): View
    {
        return view('filament.components.help', ['text' => $text]);
    }
}
