<x-mail::message>
# {{ __('mail.result.title') }}

{{ __('mail.result.intro', ['type' => $request->type_service, 'name' => $request->name_of_the_evaluated, 'identification' => $request->identification_number]) }}

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 8px 0 20px; border-collapse: separate;">
<tr>
<td style="background-color: {{ $tone['background'] }}; border-left: 6px solid {{ $tone['bar'] }}; border-radius: 10px; padding: 14px 18px;">
<span style="font-size: 12px; letter-spacing: 0.04em; text-transform: uppercase; color: #4e5a67;">{{ __('mail.result.result') }}</span><br>
<strong style="font-size: 22px; color: #17222e;">{{ $result }}</strong>
</td>
</tr>
</table>

<x-mail::table>
| | |
|:--|:--|
| **{{ __('mail.result.pep') }}** | {{ $request->is_pep === null ? '—' : ($request->is_pep ? __('concept.yes') : __('concept.no')) }} |
| **{{ __('mail.request.code') }}** | {{ $request->code }} |
</x-mail::table>

{{ __('mail.result.attachment') }}

<x-mail::button :url="$url">
{{ __('mail.result.action') }}
</x-mail::button>
</x-mail::message>
