<x-mail::message>
# {{ __('meeting.mail.signed_title') }}

{{ __('meeting.mail.signed_intro', ['name' => $assistant->fullname, 'meeting' => $meeting->name]) }}
</x-mail::message>
