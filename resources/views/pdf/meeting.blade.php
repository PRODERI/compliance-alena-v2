@php
    $assistants = $meeting->assistants;
    $answered = $assistants->filter(fn ($a) => $a->signature?->approved !== null)->count();
    $complete = $meeting->signature_status === \App\Enums\MeetingSignatureStatus::AllSigned;
    $colors = config('branding.colors');
    // Las secciones se numeran solas: si una no aplica (p. ej. sin evidencias), no queda un salto.
    $section = 0;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <title>{{ __('meeting.title') }} - {{ $meeting->code }}</title>
    <style>
        @page { margin: 120px 50px 90px 50px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1f2937; }
        .header { position: fixed; top: -100px; left: 0; right: 0; height: 80px; }
        .stripe { width: 100%; border-collapse: collapse; margin-top: 8px; clear: both; }
        .stripe td { height: 4px; padding: 0; border: 0; font-size: 0; line-height: 0; }
        .header img { height: 50px; float: left; }
        .header .title { text-align: right; }
        .header h1 { margin: 0; font-size: 14px; color: {{ $colors['navy'] }}; }
        .header h2 { margin: 2px 0; font-size: 11px; }
        .footer { position: fixed; bottom: -70px; left: 0; right: 0; text-align: center; font-size: 7px; color: #64748b; border-top: 1px solid #cbd5e1; padding-top: 6px; }
        .badge { padding: 6px; text-align: center; font-weight: bold; margin-bottom: 12px; border-radius: 4px; }
        .badge-ok { background: #dcfce7; color: #166534; }
        .badge-draft { background: #fef3c7; color: #92400e; }
        .section { margin-bottom: 12px; }
        .section-title { font-weight: bold; color: {{ $colors['navy'] }}; border-bottom: 1px solid {{ $colors['navy'] }}; margin-bottom: 6px; padding-bottom: 2px; }
        .text { white-space: pre-line; text-align: justify; line-height: 1.5; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 4px; text-align: left; vertical-align: top; }
        th { background: {{ $colors['page'] }}; color: {{ $colors['navy'] }}; }
        .ok { color: #166534; font-weight: bold; }
        .no { color: #b91c1c; font-weight: bold; }
        .evidence { width: 48%; max-height: 220px; margin: 1%; border: 1px solid {{ $colors['navy'] }}; }
    </style>
</head>
<body>
<div class="header">
    @if ($logo)
        <img src="{{ $logo }}" alt="{{ $brand['company'] }}">
    @endif
    <div class="title">
        <h1>{{ __('meeting.title') }}</h1>
        <h2>{{ $meeting->name }}</h2>
        <div>{{ __('meeting.code') }}: {{ $meeting->code }}</div>
    </div>
    <table class="stripe">
        <tr>
            <td style="background-color: {{ $colors['green'] }};"></td>
            <td style="background-color: {{ $colors['yellow'] }};"></td>
            <td style="background-color: {{ $colors['red'] }};"></td>
        </tr>
    </table>
</div>
<div class="footer">{{ __('meeting.footer', ['year' => now()->format('Y'), 'company' => $brand['company']]) }}</div>
<script type="text/php">
    if (isset($pdf)) {
        $font = $fontMetrics->getFont('DejaVu Sans');
        $text = @json(__('meeting.page'), JSON_UNESCAPED_UNICODE);
        $pdf->page_text(($pdf->get_width() - $fontMetrics->get_text_width($text, $font, 7)) / 2, $pdf->get_height() - 40, $text, $font, 7, [0.4, 0.45, 0.53]);
    }
</script>

@if ($withSignatures)
    <div class="badge {{ $complete ? 'badge-ok' : 'badge-draft' }}">
        {{ $complete ? __('meeting.completed') : __('meeting.draft', ['signed' => $answered, 'total' => $assistants->count()]) }}
    </div>
@else
    <div class="badge badge-draft">{{ __('meeting.draft', ['signed' => $answered, 'total' => $assistants->count()]) }}</div>
@endif

<div class="section">
    <div class="section-title">{{ ++$section }}. {{ __('meeting.general') }}</div>
    <table>
        <tr><th>{{ __('meeting.client') }}</th><td>{{ $meeting->company->name ?? '—' }}</td><th>{{ __('meeting.date') }}</th><td>{{ $meeting->date?->format('d/m/Y') ?? '—' }}</td></tr>
        <tr><th>{{ __('meeting.start') }}</th><td>{{ $meeting->date_start ?? '—' }}</td><th>{{ __('meeting.end') }}</th><td>{{ $meeting->date_end ?? '—' }}</td></tr>
        <tr><th>{{ __('meeting.modality') }}</th><td>{{ \App\Models\CatalogItem::labelFor(\App\Enums\Catalog::MeetingModalities, $meeting->modality) ?? '—' }}</td><th>{{ __('meeting.created') }}</th><td>{{ $meeting->created_at?->timezone($timezone)->format('d/m/Y H:i') }}</td></tr>
    </table>
</div>

@foreach (['objective' => 'objective', 'schedule' => 'work_schedule', 'activities' => 'performed_activities', 'conclusions' => 'conclusions_and_commitments'] as $title => $field)
    @if (filled($meeting->{$field}))
        <div class="section">
            <div class="section-title">{{ ++$section }}. {{ __("meeting.{$title}") }}</div>
            <div class="text">{{ $meeting->{$field} }}</div>
        </div>
    @endif
@endforeach

@if ($evidences->isNotEmpty() || $attachments->isNotEmpty())
    <div class="section">
        <div class="section-title">{{ ++$section }}. {{ __('meeting.evidences') }}</div>
        @foreach ($evidences as $image)
            <img class="evidence" src="{{ $image }}">
        @endforeach
        @if ($attachments->isNotEmpty())
            <div class="text">{{ __('meeting.attachments') }}</div>
            <ul class="text">
                @foreach ($attachments as $name)
                    <li>{{ $name }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif

<div class="section">
    <div class="section-title">{{ ++$section }}. {{ __('meeting.participants') }}</div>
    <p>{{ __('meeting.participants_intro') }}</p>
    <table>
        <tr>
            <th>{{ __('meeting.name') }}</th><th>{{ __('meeting.position') }}</th><th>{{ __('meeting.type') }}</th>
            @if ($withSignatures)
                <th>{{ __('meeting.status') }}</th><th>{{ __('meeting.signed_at') }}</th><th>{{ __('meeting.trace') }}</th>
            @endif
        </tr>
        @foreach ($assistants as $assistant)
            @php($signature = $assistant->signature)
            <tr>
                <td>{{ $assistant->fullname }}</td>
                <td>{{ $assistant->position }}</td>
                <td>{{ $signature?->type }}</td>
                @if ($withSignatures)
                    <td>
                        @if ($signature?->approved === true)
                            <span class="ok">{{ __('meeting.approved') }}</span>
                        @elseif ($signature?->approved === false)
                            <span class="no">{{ __('meeting.rejected') }}</span>
                        @else
                            {{ __('meeting.pending') }}
                        @endif
                        @if (filled($signature?->comment))
                            <br><em>{{ $signature->comment }}</em>
                        @endif
                    </td>
                    <td>{{ $signature?->approval_date?->timezone($timezone)->format('d/m/Y H:i') }}</td>
                    <td>{{ collect([$signature?->ip_address, $signature?->browser, $signature?->device])->filter()->implode(' / ') }}</td>
                @endif
            </tr>
        @endforeach
    </table>
</div>
</body>
</html>
