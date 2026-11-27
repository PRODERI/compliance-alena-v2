<x-mail::message>
# {{ __('mail.result.title') }}

{{ __('mail.result.intro', ['type' => $request->type_service, 'name' => $request->name_of_the_evaluated, 'identification' => $request->identification_number]) }}

<x-mail::table>
| | |
|:--|:--|
| **{{ __('mail.result.result') }}** | {{ $result }} |
| **{{ __('mail.result.pep') }}** | {{ $request->is_pep === null ? '—' : ($request->is_pep ? __('concept.yes') : __('concept.no')) }} |
| **{{ __('mail.request.code') }}** | {{ $request->code }} |
</x-mail::table>

{{ __('mail.result.attachment') }}

<x-mail::button :url="$url">
{{ __('mail.result.action') }}
</x-mail::button>
</x-mail::message>
