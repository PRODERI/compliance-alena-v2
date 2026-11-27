<x-mail::message>
# {{ __('mail.request_created.title') }}

{{ __('mail.request_created.intro', ['company' => $company, 'type' => $request->type_service]) }}

<x-mail::table>
| | |
|:--|:--|
| **{{ __('mail.request.name') }}** | {{ $request->name_of_the_evaluated }} |
| **{{ __('mail.request.identification') }}** | {{ $request->identification_number }} |
| **{{ __('mail.request.code') }}** | {{ $request->code }} |
| **{{ __('mail.request.date') }}** | {{ $request->created_at?->timezone(config('compliance.display_timezone'))->format('d/m/Y h:i A') }} |
</x-mail::table>

@if (filled($request->customer_comment))
**{{ __('mail.request.comment') }}:**
{{ $request->customer_comment }}
@endif

<x-mail::button :url="$url">
{{ __('mail.request_created.action') }}
</x-mail::button>
</x-mail::message>
