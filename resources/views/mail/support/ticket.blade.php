<x-mail::message>
# {{ $heading }}

@foreach ($lines as $line)
{{ $line }}

@endforeach
@if ($quote)
<x-mail::panel>
{{ $quote }}
</x-mail::panel>
@endif

<x-mail::button :url="$actionUrl">
{{ $actionLabel }}
</x-mail::button>
</x-mail::message>
