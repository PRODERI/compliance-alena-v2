{{-- Concepto de debida diligencia (App\Services\ConceptPdf). Textos en lang/es/concept.php; colores de config/branding.php. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <title>{{ $title }} - {{ $request->code }}</title>
    <style>
        @page { margin: 118px 54px 112px 54px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #23303c; line-height: 1.5; }

        .header { position: fixed; top: -96px; left: 0; right: 0; }
        .header table { width: 100%; border-collapse: collapse; }
        .header img { height: 40px; }
        .header .doc { text-align: right; vertical-align: middle; }
        .header .doc .kind { font-size: 7px; letter-spacing: 1.5px; text-transform: uppercase; color: #6b7682; }
        .header .doc .title { font-size: 13px; font-weight: bold; color: {{ $colors['navy'] }}; }
        .header .doc .meta { font-size: 7.5px; color: #4e5a67; }
        .stripe { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .stripe td { height: 3px; padding: 0; font-size: 0; line-height: 0; }

        .footer { position: fixed; bottom: -96px; left: 0; right: 78px; border-top: 1px solid #dde2e8; padding-top: 6px; font-size: 6.5px; line-height: 1.45; color: #6b7682; text-align: justify; }
        .footer strong { color: #4e5a67; }

        h2 { font-size: 8px; letter-spacing: 1.2px; text-transform: uppercase; color: #6b7682; margin: 12px 0 5px 0; }

        .grid { width: 100%; border-collapse: separate; border-spacing: 6px; margin: -6px; }
        .grid td { width: 33.33%; padding: 5px 10px; background-color: #f5f7f9; border: 1px solid #e6eaef; border-radius: 9px; vertical-align: top; }
        .grid .label { font-size: 6.5px; letter-spacing: 0.8px; text-transform: uppercase; color: #6b7682; }
        .grid .value { font-size: 9.5px; font-weight: bold; color: {{ $colors['navy'] }}; }

        .result { width: 100%; border-collapse: separate; border-spacing: 6px; margin: 8px -6px 0 -6px; }
        .result td { padding: 11px 16px; vertical-align: middle; border-radius: 12px; }
        .result .main { background-color: {{ $resultBackground }}; border: 1px solid {{ $resultColor }}; }
        .result .main .lead { font-size: 7px; letter-spacing: 1.2px; text-transform: uppercase; color: #4e5a67; }
        .result .main .label { font-size: 19px; font-weight: bold; text-transform: uppercase; color: {{ $resultColor }}; }
        .result .main .text { font-size: 8.5px; color: #33414f; margin-top: 4px; text-align: justify; }
        .result .pep { width: 26%; background-color: #f5f7f9; border: 1px solid #e6eaef; text-align: center; }
        .result .pep .lead { font-size: 7px; letter-spacing: 1px; text-transform: uppercase; color: #4e5a67; }
        .result .pep .value { font-size: 15px; font-weight: bold; color: {{ $colors['navy'] }}; }
        .result .pep .hint { font-size: 6.5px; color: #6b7682; }

        .scope-box { border: 1px solid #e6eaef; border-radius: 12px; padding: 4px 8px; }
        .scope { width: 100%; border-collapse: collapse; }
        .scope td { padding: 3px 6px; font-size: 8.5px; border-bottom: 1px solid #edf0f3; vertical-align: top; }
        .scope tr.last td { border-bottom: 0; }
        .scope .check { width: 14px; color: {{ $colors['green'] }}; font-weight: bold; }
        .scope .name { width: 32%; font-weight: bold; color: {{ $colors['navy'] }}; }
        .scope .tag { font-size: 6.5px; padding: 1px 6px; border-radius: 8px; background-color: #fde7e7; color: #a10e13; }

        .notes { padding: 8px 14px; font-size: 9px; background-color: #f5f7f9; border: 1px solid #e6eaef; border-radius: 12px; text-align: justify; }
        .notes p { margin: 0 0 4px 0; }

        .closing { width: 100%; border-collapse: collapse; margin-top: 12px; page-break-inside: avoid; }
        .closing td { vertical-align: bottom; }
        .sign { width: 55%; padding-right: 12px; }
        .sign .box { border: 1px solid {{ $colors['navy'] }}; border-radius: 10px; padding: 8px 10px; text-align: center; }
        .sign .name { font-size: 10px; font-weight: bold; color: {{ $colors['navy'] }}; }
        .sign .info { font-size: 7.5px; color: #6b7682; }
        .sign .line { border-top: 1.5px solid {{ $colors['navy'] }}; width: 200px; margin: 8px auto 6px auto; }
        .sign .badge { display: inline-block; padding: 2px 8px; border-radius: 8px; font-size: 6.5px; font-weight: bold; letter-spacing: 0.5px; text-transform: uppercase; color: #fff; background-color: #10b981; }
        .sign .signed { margin-top: 4px; font-size: 7px; color: #6b7682; }
        .sign .signed strong { color: #4e5a67; }
        .verify table { margin-left: auto; border-collapse: separate; border: 1px solid #e6eaef; border-radius: 12px; padding: 8px 10px; }
        .verify td { vertical-align: middle; padding: 0 0 0 8px; }
        .verify img { width: 64px; height: 64px; }
        .verify .label { font-size: 6.5px; letter-spacing: 1px; text-transform: uppercase; color: #6b7682; text-align: right; }
        .verify .code { font-size: 9px; font-weight: bold; color: {{ $colors['navy'] }}; text-align: right; }
        .verify .hint { font-size: 6.5px; color: #6b7682; text-align: right; }
    </style>
</head>
<body>

<div class="header">
    <table>
        <tr>
            <td>@if ($logo)<img src="{{ $logo }}" alt="{{ $company }}">@endif</td>
            <td class="doc">
                <div class="kind">{{ __('concept.confidential') }}</div>
                <div class="title">{{ $title }}</div>
                <div class="meta">{{ __('concept.code', ['code' => $request->code]) }} &nbsp;·&nbsp; {{ __('concept.issued', ['date' => $issuedAt]) }} &nbsp;·&nbsp; <strong>{{ __('concept.valid_until', ['date' => $expiresAt]) }}</strong></div>
            </td>
        </tr>
    </table>
    <table class="stripe"><tr>
        <td style="background-color: {{ $colors['green'] }};"></td>
        <td style="background-color: {{ $colors['yellow'] }};"></td>
        <td style="background-color: {{ $colors['red'] }};"></td>
    </tr></table>
</div>

<div class="footer">
    {!! __('concept.legal.scope') !!}
    {!! __('concept.legal.validity', ['months' => (int) config('compliance.requests.validity_months'), 'date' => e($expiresAt)]) !!}
    {!! __('concept.legal.confidential', ['company' => e($company)]) !!}
    {!! __('concept.legal.data', ['company' => e($company)]) !!}
    {!! __('concept.legal.signature') !!}
</div>

<h2>{{ __('concept.data') }}</h2>
<table class="grid">
    <tr>
        <td><div class="label">{{ __('concept.evaluated') }}</div><div class="value">{{ $evaluated }}</div></td>
        <td><div class="label">{{ $documentType ?: __('concept.document') }}</div><div class="value">{{ $request->identification_number }}</div></td>
        <td><div class="label">{{ __('concept.person_type') }}</div><div class="value">{{ $personType ?: '—' }}</div></td>
    </tr>
    <tr>
        <td><div class="label">{{ __('concept.client') }}</div><div class="value">{{ $client ?: '—' }}</div></td>
        <td><div class="label">{{ __('concept.counterparty') }}</div><div class="value">{{ $counterparty ?: '—' }}</div></td>
        <td><div class="label">{{ __('concept.service') }}</div><div class="value">{{ $service }}</div></td>
    </tr>
    <tr>
        <td><div class="label">{{ __('concept.requested_at') }}</div><div class="value">{{ $requestedAt }}</div></td>
        <td><div class="label">{{ __('concept.verified_at') }}</div><div class="value">{{ $verifiedAt }}</div></td>
        <td><div class="label">{{ __('concept.consult') }}</div><div class="value">{{ $consult }}</div></td>
    </tr>
</table>

<table class="result">
    <tr>
        <td class="main">
            <div class="lead">{{ __('concept.result') }}</div>
            <div class="label">{{ $resultLabel }}</div>
            <div class="text">
                <strong>{{ $evaluated }}</strong>, {{ __('concept.result_text', ['document' => $documentType, 'number' => $request->identification_number, 'text' => $resultText]) }}
            </div>
        </td>
        <td class="pep">
            <div class="lead">{{ __('concept.pep') }}</div>
            <div class="value">{{ $request->is_pep ? __('concept.yes') : __('concept.no') }}</div>
            <div class="hint">{{ __('concept.pep_hint') }}</div>
        </td>
    </tr>
</table>

<h2>{{ __('concept.scope') }}</h2>
<div class="scope-box">
    <table class="scope">
        @foreach ($sources as $source)
            <tr @if ($loop->last) class="last" @endif>
                <td class="check">&#10003;</td>
                <td class="name">{{ $source['name'] }} @if ($source['binding'])<span class="tag">{{ __('concept.binding') }}</span>@endif</td>
                <td>{{ $source['detail'] }}</td>
            </tr>
        @endforeach
    </table>
</div>

<h2>{{ __('concept.notes') }}</h2>
<div class="notes">
    @forelse ($notes as $note)
        <p>{{ $note }}</p>
    @empty
        <p>{{ __('concept.no_notes') }}</p>
    @endforelse
</div>

<table class="closing">
    <tr>
        <td class="sign">
            @if ($signer)
                <div class="box">
                    <div class="name">{{ $signer->fullName() }}</div>
                    <div class="info">@if (filled($signer->profile?->workstation)){{ $signer->profile->workstation }} · @endif{{ __('concept.signer_role') }}</div>
                    <div class="info">{{ $signer->email }}</div>
                    <div class="line"></div>
                    <span class="badge">&#10003; {{ __('concept.signed_badge') }}</span>
                    <div class="signed"><strong>{{ __('concept.signed_on') }}:</strong> {{ $signedAt }}</div>
                    <div class="signed"><strong>{{ __('concept.verification') }}:</strong> {{ $verification->code }}</div>
                </div>
            @endif
        </td>
        <td class="verify">
            <table><tr>
                <td>
                    <div class="label">{{ __('concept.verification') }}</div>
                    <div class="code">{{ $verification->code }}</div>
                    <div class="hint">{{ __('concept.valid_until', ['date' => $expiresAt]) }}</div>
                    <div class="hint">{{ __('concept.verification_hint') }}<br>{{ $verifyHost }}</div>
                </td>
                <td><img src="{{ $qr }}" alt=""></td>
            </tr></table>
        </td>
    </tr>
</table>

</body>
</html>
