<x-mail::message>
# {{ __('mail.welcome.title') }}

{{ __('mail.welcome.greeting', ['name' => $name]) }}

{{ __('mail.welcome.intro') }}

**{{ __('mail.welcome.user') }}:** {{ $email }}

<x-mail::button :url="$url">
{{ __('mail.welcome.action') }}
</x-mail::button>

{{ trans_choice('mail.welcome.expires', $hours, ['hours' => $hours]) }}

{{ __('mail.welcome.expired', ['url' => $loginUrl]) }}

{{ __('mail.welcome.footer') }}
</x-mail::message>
