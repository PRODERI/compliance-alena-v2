<x-mail::message :logo="$brand['logo']">
# {{ __('meeting.mail.request_title') }}

{{ __('meeting.mail.request_intro', ['name' => $assistant->fullname, 'meeting' => $meeting->name, 'date' => $meeting->date?->format('d/m/Y')]) }}

<x-mail::button :url="$approveUrl" color="success">
{{ __('meeting.mail.approve') }}
</x-mail::button>

<x-mail::button :url="$rejectUrl" color="error">
{{ __('meeting.mail.reject') }}
</x-mail::button>

{{ __('meeting.mail.expires', ['days' => $days]) }}
</x-mail::message>
