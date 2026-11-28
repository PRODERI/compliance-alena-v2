<x-mail::message :logo="$brand['logo']">
# {{ __('meeting.mail.request_title') }}

{{ __('meeting.mail.request_intro', ['name' => $assistant->fullname, 'meeting' => $meeting->name, 'date' => $meeting->date?->format('d/m/Y')]) }}

## {{ __('meeting.mail.summary') }}

<x-mail::table>
| | |
|:--|:--|
| **{{ __('meeting.client') }}** | {{ $meeting->company?->name ?? '—' }} |
| **{{ __('meeting.date') }}** | {{ __('meeting.mail.schedule_value', ['date' => $meeting->date?->format('d/m/Y') ?? '—', 'start' => $meeting->date_start ?? '—', 'end' => $meeting->date_end ?? '—']) }} |
| **{{ __('meeting.modality') }}** | {{ $modality }} |
| **{{ __('meeting.mail.organizer') }}** | {{ $meeting->user?->fullName() ?? '—' }} |
| **{{ __('meeting.mail.your_role') }}** | {{ $role }} |
| **{{ __('meeting.mail.participants') }}** | {{ trans_choice('meeting.mail.participants_count', $participants, ['count' => $participants]) }} |
| **{{ __('meeting.code') }}** | {{ $meeting->code }} |
</x-mail::table>

<x-mail::panel>
**{{ __('meeting.mail.objective') }}:** {{ $objective }}

@if ($conclusions !== '')
**{{ __('meeting.mail.conclusions') }}:** {{ $conclusions }}
@endif
</x-mail::panel>

{{ __('meeting.mail.full_pdf') }}

{{ __('meeting.mail.decide') }}

<x-mail::button :url="$approveUrl" color="success">
{{ __('meeting.mail.approve') }}
</x-mail::button>

<x-mail::button :url="$rejectUrl" color="error">
{{ __('meeting.mail.reject') }}
</x-mail::button>

{{ __('meeting.mail.expires', ['days' => $days]) }}
</x-mail::message>
