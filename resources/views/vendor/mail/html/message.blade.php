@props(['logo' => null])
{{-- Igual al de Laravel, con el logo de la marca en el encabezado (config/mail-branding.php). --}}
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')" :logo="$logo">
{{ config('app.name') }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
{{ __('mail.footer.automatic') }}<br>
© {{ date('Y') }} {{ config('branding.name') }} · {{ __('mail.footer.tagline') }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
