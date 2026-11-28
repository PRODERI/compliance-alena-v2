{{-- Requisitos de la contraseña (App\Support\PasswordPolicy): en verde los que ya se cumplen. --}}
<div class="alena-password-rules" role="status" aria-live="polite">
    <p class="alena-password-rules-title">{{ __('ui.password.title') }}</p>
    <ul>
        @foreach ($checks as $check)
            <li @class(['alena-password-ok' => $check['ok']])>
                <x-filament::icon :icon="$check['ok'] ? \Filament\Support\Icons\Heroicon::CheckCircle : \Filament\Support\Icons\Heroicon::OutlinedMinusCircle" class="alena-password-icon" />
                <span>{{ $check['label'] }}</span>
                <span class="sr-only">{{ $check['ok'] ? __('ui.password.done') : __('ui.password.pending') }}</span>
            </li>
        @endforeach
    </ul>
</div>
