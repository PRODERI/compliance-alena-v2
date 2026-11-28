<x-mail::message>
# {{ __('mail.corrected.title') }}

{{ __('mail.corrected.intro') }}

<x-mail::table>
| | |
|:--|:--|
| **{{ __('mail.request.name') }}** | {{ $request->name_of_the_evaluated }} |
| **{{ __('mail.request.identification') }}** | {{ $request->identification_number }} |
| **{{ __('mail.request.code') }}** | {{ $request->code }} |
| **{{ __('mail.corrected.reason') }}** | {{ strip_tags((string) $request->operador_to_customer_comment) }} |
</x-mail::table>

<x-mail::button :url="$url">
{{ __('mail.corrected.action') }}
</x-mail::button>
</x-mail::message>
