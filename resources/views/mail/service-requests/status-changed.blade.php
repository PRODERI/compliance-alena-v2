<x-mail::message>
# {{ __('mail.status_changed.title') }}

{{ __('mail.status_changed.intro', [
    'type' => $request->type_service,
    'name' => $request->name_of_the_evaluated,
    'identification' => $request->identification_number,
    'status' => $request->status->getLabel(),
]) }}

@if ($comment !== '')
**{{ $rejected ? __('mail.status_changed.reject_reason') : __('mail.status_changed.comment') }}:**
{{ $comment }}
@endif

@if ($intensified && filled($request->intensified_reason))
**{{ __('mail.status_changed.intensified_reason') }}:**
{{ $request->intensified_reason }}
@endif

@if ($intensified && filled($request->ddi_requested_docs))
**{{ __('mail.status_changed.requested_docs') }}:**
{{ $request->ddi_requested_docs }}

{{ __('mail.status_changed.upload_hint') }}
@endif

<x-mail::table>
| | |
|:--|:--|
| **{{ __('mail.request.code') }}** | {{ $request->code }} |
| **{{ __('mail.status_changed.date') }}** | {{ $request->updated_at?->timezone(config('compliance.display_timezone'))->format('d/m/Y h:i A') }} |
</x-mail::table>

<x-mail::button :url="$url">
{{ __('mail.status_changed.action') }}
</x-mail::button>
</x-mail::message>
