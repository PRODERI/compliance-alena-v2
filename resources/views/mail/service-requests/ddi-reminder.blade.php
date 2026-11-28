<x-mail::message>
# {{ __('mail.ddi_reminder.title') }}

{{ __('mail.ddi_reminder.intro', [
    'name' => $request->user?->name,
    'evaluated' => $request->name_of_the_evaluated,
    'identification' => $request->identification_number,
]) }}

<x-mail::panel>
**{{ __('mail.ddi_reminder.requested') }}**

{{ $request->ddi_requested_docs }}
</x-mail::panel>

**{{ __('mail.ddi_reminder.blocked') }}**

{{ __('mail.ddi_reminder.how') }}

<x-mail::button :url="$url">
{{ __('mail.ddi_reminder.action') }}
</x-mail::button>

<x-mail::table>
| | |
|:--|:--|
| **{{ __('mail.request.code') }}** | {{ $request->code }} |
| **{{ __('mail.ddi_reminder.since') }}** | {{ $request->intensified_at?->timezone(config('compliance.display_timezone'))->format('d/m/Y h:i A') }} |
</x-mail::table>
</x-mail::message>
