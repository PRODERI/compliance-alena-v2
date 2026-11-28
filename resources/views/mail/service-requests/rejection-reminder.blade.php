<x-mail::message>
# {{ __('mail.rejection_reminder.title') }}

{{ __('mail.rejection_reminder.intro', [
    'name' => $request->user?->name,
    'evaluated' => $request->name_of_the_evaluated,
    'identification' => $request->identification_number,
]) }}

<x-mail::panel>
**{{ __('mail.rejection_reminder.reason') }}**

{{ strip_tags((string) $request->operador_to_customer_comment) }}
</x-mail::panel>

**{{ __('mail.rejection_reminder.blocked') }}**

{{ __('mail.rejection_reminder.how') }}

<x-mail::button :url="$url">
{{ __('mail.rejection_reminder.action') }}
</x-mail::button>

<x-mail::table>
| | |
|:--|:--|
| **{{ __('mail.request.code') }}** | {{ $request->code }} |
| **{{ __('mail.rejection_reminder.since') }}** | {{ $request->rejected_at?->timezone(config('compliance.display_timezone'))->format('d/m/Y h:i A') }} |
</x-mail::table>
</x-mail::message>
