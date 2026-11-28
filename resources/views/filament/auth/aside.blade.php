{{-- Panel izquierdo de las pantallas de acceso: qué es la plataforma y qué significa cada color. --}}
@php($image = (string) config('branding.login_image'))
<aside class="alena-auth-aside" aria-label="{{ config('branding.name') }}"
    @if ($image !== '') style="--alena-auth-image: url('{{ asset($image) }}')" @endif>
    <span class="alena-auth-aside-brand">{{ config('branding.name') }}</span>
    <h1 class="alena-auth-aside-title">{{ __('ui.auth.tagline') }}</h1>
    <p class="alena-auth-aside-intro">{{ __('ui.auth.intro') }}</p>
    <ul class="alena-auth-aside-legend">
        <li><span class="alena-dot alena-dot-green" aria-hidden="true"></span>{{ __('ui.auth.legend_green') }}</li>
        <li><span class="alena-dot alena-dot-yellow" aria-hidden="true"></span>{{ __('ui.auth.legend_yellow') }}</li>
        <li><span class="alena-dot alena-dot-red" aria-hidden="true"></span>{{ __('ui.auth.legend_red') }}</li>
    </ul>
    <p class="alena-auth-aside-footer">{{ __('ui.auth.footer') }}</p>
</aside>
