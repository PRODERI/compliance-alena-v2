<x-mail::message>
# {{ __('mail.ddi_uploaded.title') }}

{{ __('mail.ddi_uploaded.intro') }}

<x-mail::table>
| | |
|:--|:--|
| **{{ __('mail.request.name') }}** | {{ $request->name_of_the_evaluated }} |
| **{{ __('mail.request.identification') }}** | {{ $request->identification_number }} |
| **{{ __('mail.request.code') }}** | {{ $request->code }} |
| **{{ __('mail.ddi_uploaded.requested') }}** | {{ $request->ddi_requested_docs }} |
</x-mail::table>

<x-mail::button :url="$url">
{{ __('mail.request_created.action') }}
</x-mail::button>
</x-mail::message>
