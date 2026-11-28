{{--
    Acta de reunión en PDF con el mismo diseño de v1 (pdf/metting-document-preview y -signed), que gusta a los
    usuarios: logo centrado, título azul, recuadros redondeados, una caja por participante y, en el acta
    firmada, una caja de firma por participante y la información de seguridad. Sin firmas = borrador.
--}}
@php
    $assistants = $meeting->assistants;
    $signedCount = $assistants->filter(fn ($a) => $a->signature?->approved === true)->count();
    $complete = $meeting->signature_status === \App\Enums\MeetingSignatureStatus::AllSigned;
    $blue = '#003E72';
    $format = fn ($date, string $pattern = 'd/m/Y H:i') => $date ? \Illuminate\Support\Carbon::parse($date)->timezone($timezone)->format($pattern) : '—';
    // Las secciones se numeran solas: si una no aplica (p. ej. sin evidencias), no queda un salto.
    $section = 0;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <title>{{ __('meeting.title') }} - {{ $meeting->code }}</title>
    <style>
        @page { size: A4; margin: 200px 50px 120px 50px; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 9pt; line-height: 1.2; color: #333; margin: 0; padding: 0; }

        .header { position: fixed; top: -180px; left: 0; right: 0; height: 160px; background: #fff; padding: 15px 0; }
        .header-logo { text-align: center; margin-bottom: 8px; }
        .header-logo img { max-width: 200px; max-height: 52px; height: auto; }
        .header-title { text-align: center; }
        .header h1 { color: {{ $blue }}; font-size: 16pt; margin: 0 0 4px 0; font-weight: bold; }
        .header h2 { color: #64748b; font-size: 10pt; margin: 0 0 4px 0; font-weight: normal; }
        .header-code { text-align: center; margin: 2px 0 0 0; font-size: 8pt; color: #64748b; }
        .header-separator { position: fixed; top: -20px; left: 0; right: 0; height: 0; border-top: 2px solid {{ $blue }}; }

        .footer { position: fixed; bottom: -100px; left: 0; right: 0; height: 80px; border-top: 2px solid {{ $blue }}; padding: 12px 0; font-size: 7pt; color: #64748b; text-align: center; }
        .footer-line { font-weight: bold; margin-bottom: 3px; }

        .content { margin-top: 20px; }
        .section { margin: 10px 0; page-break-inside: avoid; }
        .section-title { color: {{ $blue }}; font-size: 10pt; font-weight: bold; margin: 10px 0 6px 0; padding-bottom: 4px; border-bottom: 1px solid #e5e7eb; page-break-after: avoid; }

        .info-box { border: 1px solid {{ $blue }}; border-radius: 8px; padding: 8px; margin: 6px 0; background-color: #f8f9fa; page-break-inside: avoid; }
        .info-grid { display: table; width: 100%; margin: 0; }
        .info-row { display: table-row; }
        .info-label { display: table-cell; font-weight: bold; padding: 3px 12px 3px 0; width: 150px; vertical-align: top; font-size: 8pt; color: {{ $blue }}; }
        .info-value { display: table-cell; padding: 3px 0; vertical-align: top; font-size: 8pt; }
        .content-box { border: 1px solid {{ $blue }}; border-radius: 8px; background-color: #f8f9fa; padding: 8px; margin: 6px 0; white-space: pre-wrap; word-wrap: break-word; font-size: 8pt; line-height: 1.3; }

        .preview-banner { background-color: #f59e0b; color: #fff; padding: 10px; text-align: center; font-size: 10pt; font-weight: bold; margin-bottom: 15px; border-radius: 8px; }
        .completion-badge { background-color: #10b981; color: #fff; padding: 5px 10px; border-radius: 6px; text-align: center; font-size: 9pt; font-weight: bold; margin: 8px 0; }
        .draft-badge { background-color: #f59e0b; color: #fff; padding: 5px 10px; border-radius: 6px; text-align: center; font-size: 9pt; font-weight: bold; margin: 8px 0; }
        .note { margin: 6px 0; font-size: 8pt; background-color: #fef3c7; padding: 6px; border-radius: 4px; border-left: 3px solid #f59e0b; }

        .participant-box { border: 1px solid {{ $blue }}; border-radius: 8px; padding: 6px 8px; margin: 4px 0; background-color: #f8f9fa; page-break-inside: avoid; }
        .participant-name { font-weight: bold; font-size: 8.5pt; color: {{ $blue }}; margin-bottom: 2px; }
        .participant-info { font-size: 7pt; color: #64748b; margin: 1px 0; }

        .signatures-section { margin-top: 15px; page-break-before: always; }
        .signature-box { border: 1px solid {{ $blue }}; border-radius: 8px; padding: 8px; margin: 8px 0 5px 0; text-align: center; page-break-inside: avoid; }
        .page-break-before { page-break-before: always; }
        .signature-line { border-top: 1.5px solid {{ $blue }}; margin: 20px auto 5px auto; width: 200px; }
        .signature-line-pending { border-top: 1px dashed #0066cc; margin: 20px auto 5px auto; width: 200px; opacity: 0.4; }
        .signature-name { font-weight: bold; font-size: 9pt; margin: 2px 0; }
        .signature-info { font-size: 7pt; color: #64748b; margin: 1px 0; }
        .status-badge { padding: 2px 7px; border-radius: 8px; font-size: 6.5pt; font-weight: bold; display: inline-block; color: #fff; }
        .status-approved { background-color: #10b981; }
        .status-rejected { background-color: #ef4444; }

        .evidence-grid { display: table; width: 100%; }
        .evidence-row { display: table-row; }
        .evidence-cell { display: table-cell; width: 50%; padding: 4px; }
        .evidence-cell img { width: 100%; max-height: 240px; border: 1px solid {{ $blue }}; border-radius: 6px; }
    </style>
</head>
<body>
<div class="header">
    <div class="header-logo">
        @if ($logo)
            <img src="{{ $logo }}" alt="{{ $brand['company'] }}">
        @endif
    </div>
    <div class="header-title">
        <h1>{{ __('meeting.title') }}</h1>
        <h2>{{ $meeting->name }}</h2>
        <div class="header-code">{{ __('meeting.code') }}: <strong>{{ $meeting->code }}</strong></div>
    </div>
</div>
<div class="header-separator"></div>

<div class="footer">
    <div class="footer-line">{{ __('meeting.pdf.generated_by_system') }}</div>
    <div>© {{ now()->format('Y') }} {{ $brand['company'] }} - {{ __('meeting.pdf.rights') }}</div>
    <div>{{ __('meeting.pdf.confidential') }}</div>
</div>


<div class="content">
    @if (! $withSignatures)
        <div class="preview-banner">{{ __('meeting.pdf.preview_banner') }}</div>
    @elseif ($complete)
        <div class="completion-badge">✓ {{ __('meeting.completed') }}</div>
    @else
        <div class="draft-badge">{{ __('meeting.draft', ['signed' => $signedCount, 'total' => $assistants->count()]) }}</div>
    @endif

    <div class="section">
        <div class="section-title">{{ ++$section }}. {{ __('meeting.general') }}</div>
        <div class="info-box">
            <div class="info-grid">
                <div class="info-row"><div class="info-label">{{ __('meeting.client') }}:</div><div class="info-value">{{ $meeting->company->name ?? '—' }}</div></div>
                <div class="info-row"><div class="info-label">{{ __('meeting.date') }}:</div><div class="info-value">{{ $meeting->date?->format('d/m/Y') ?? '—' }}</div></div>
                <div class="info-row"><div class="info-label">{{ __('meeting.start') }}:</div><div class="info-value">{{ $meeting->date_start ?? '—' }}</div></div>
                <div class="info-row"><div class="info-label">{{ __('meeting.end') }}:</div><div class="info-value">{{ $meeting->date_end ?? '—' }}</div></div>
                <div class="info-row"><div class="info-label">{{ __('meeting.modality') }}:</div><div class="info-value">{{ \App\Models\CatalogItem::labelFor(\App\Enums\Catalog::MeetingModalities, $meeting->modality) ?? '—' }}</div></div>
                <div class="info-row"><div class="info-label">{{ __('meeting.created') }}:</div><div class="info-value">{{ $format($meeting->created_at) }}</div></div>
            </div>
        </div>
    </div>

    @foreach (['objective' => 'objective', 'schedule' => 'work_schedule', 'activities' => 'performed_activities', 'conclusions' => 'conclusions_and_commitments'] as $title => $field)
        @if (filled($meeting->{$field}))
            <div class="section">
                <div class="section-title">{{ ++$section }}. {{ __("meeting.{$title}") }}</div>
                <div class="content-box">{{ $meeting->{$field} }}</div>
            </div>
        @endif
    @endforeach

    @if ($evidences->isNotEmpty() || $attachments->isNotEmpty())
        <div class="section">
            <div class="section-title">{{ ++$section }}. {{ __('meeting.evidences') }}</div>
            @if ($evidences->isNotEmpty())
                <div class="evidence-grid">
                    @foreach ($evidences->chunk(2) as $row)
                        <div class="evidence-row">
                            @foreach ($row as $image)
                                <div class="evidence-cell"><img src="{{ $image }}" alt=""></div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @endif
            @if ($attachments->isNotEmpty())
                <div class="content-box">{{ __('meeting.attachments') }}
@foreach ($attachments as $name)
• {{ $name }}
@endforeach</div>
            @endif
        </div>
    @endif

    @if ($withSignatures)
        <div class="signatures-section">
            <div class="section-title">{{ ++$section }}. {{ __('meeting.participants') }}</div>
            <p style="margin: 6px 0; font-size: 8pt;">{{ __('meeting.participants_intro') }}</p>

            @foreach ($assistants as $index => $assistant)
                @php($signature = $assistant->signature)
                <div class="signature-box{{ ($index > 0 && $index % 4 === 0) ? ' page-break-before' : '' }}">
                    <div class="signature-name">{{ $assistant->fullname }}</div>
                    <div class="signature-info">{{ $assistant->position ?: '—' }}@if (filled($signature?->type)) · {{ $signature->type }}@endif</div>
                    <div class="signature-info">{{ $assistant->email }}</div>

                    @if ($signature?->approved === true)
                        <div class="signature-line"></div>
                        <div style="margin-top: 8px;"><span class="status-badge status-approved">✓ {{ __('meeting.pdf.signed') }}</span></div>
                        <div class="signature-info" style="margin-top: 6px;"><strong>{{ __('meeting.pdf.signed_on') }}:</strong> {{ $format($signature->approval_date, 'd/m/Y H:i:s') }}</div>
                        <div class="signature-info"><strong>IP:</strong> {{ $signature->ip_address ?? '—' }} | <strong>{{ __('meeting.pdf.device') }}:</strong> {{ $signature->device ?? '—' }}</div>
                        @if (filled($signature->comment))
                            <div class="signature-info" style="margin-top: 4px; font-style: italic;"><strong>{{ __('meeting.pdf.comment') }}:</strong> "{{ $signature->comment }}"</div>
                        @endif
                    @elseif ($signature?->approved === false)
                        <div style="margin-top: 8px;"><span class="status-badge status-rejected">✗ {{ __('meeting.pdf.rejected') }}</span></div>
                        <div class="signature-info" style="margin-top: 6px;"><strong>{{ __('meeting.pdf.rejected_on') }}:</strong> {{ $format($signature->approval_date, 'd/m/Y H:i:s') }}</div>
                        @if (filled($signature->comment))
                            <div class="signature-info" style="margin-top: 4px; font-style: italic;"><strong>{{ __('meeting.pdf.reason') }}:</strong> "{{ $signature->comment }}"</div>
                        @endif
                    @else
                        <div class="signature-line-pending"></div>
                        <div style="margin-top: 8px; color: #94a3b8;"><em>{{ __('meeting.pdf.pending') }}</em></div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="section" style="margin-top: 20px;">
            <div class="section-title">{{ ++$section }}. {{ __('meeting.pdf.security_title') }}</div>
            <div class="info-box">
                <div class="info-grid">
                    <div class="info-row"><div class="info-label">{{ __('meeting.pdf.method') }}:</div><div class="info-value">{{ __('meeting.pdf.method_value') }}</div></div>
                    <div class="info-row"><div class="info-label">{{ __('meeting.pdf.validation') }}:</div><div class="info-value">{{ __('meeting.pdf.validation_value') }}</div></div>
                    <div class="info-row"><div class="info-label">{{ __('meeting.pdf.generated_on') }}:</div><div class="info-value">{{ $format(now(), 'd/m/Y H:i:s') }}</div></div>
                    <div class="info-row"><div class="info-label">{{ __('meeting.pdf.generated_by') }}:</div><div class="info-value">{{ __('meeting.pdf.system') }} - {{ $brand['company'] }}</div></div>
                </div>
            </div>
        </div>
    @else
        <div class="section">
            <div class="section-title">{{ ++$section }}. {{ __('meeting.pdf.participants_list') }}</div>
            <p class="note"><strong>{{ __('meeting.pdf.note') }}:</strong> {{ __('meeting.pdf.participants_note') }}</p>
            @foreach ($assistants as $assistant)
                <div class="participant-box">
                    <div class="participant-name">{{ $assistant->fullname }}</div>
                    <div class="participant-info"><strong>{{ __('meeting.position') }}:</strong> {{ $assistant->position ?: '—' }}@if (filled($assistant->signature?->type)) · {{ $assistant->signature->type }}@endif</div>
                    <div class="participant-info"><strong>{{ __('meeting.pdf.email') }}:</strong> {{ $assistant->email }}</div>
                </div>
            @endforeach
        </div>

        <div class="section" style="margin-top: 20px;">
            <div class="section-title">{{ ++$section }}. {{ __('meeting.pdf.document_title') }}</div>
            <div class="info-box">
                <div class="info-grid">
                    <div class="info-row"><div class="info-label">{{ __('meeting.pdf.document_type') }}:</div><div class="info-value">{{ __('meeting.pdf.document_type_value') }}</div></div>
                    <div class="info-row"><div class="info-label">{{ __('meeting.pdf.generated_on') }}:</div><div class="info-value">{{ $format(now(), 'd/m/Y H:i:s') }}</div></div>
                    <div class="info-row"><div class="info-label">{{ __('meeting.pdf.generated_by') }}:</div><div class="info-value">{{ __('meeting.pdf.system') }} - {{ $brand['company'] }}</div></div>
                    <div class="info-row"><div class="info-label">{{ __('meeting.pdf.next_steps') }}:</div><div class="info-value">{{ __('meeting.pdf.next_steps_value') }}</div></div>
                </div>
            </div>
        </div>
    @endif
</div>
</body>
</html>
