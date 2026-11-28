{{-- Concepto de debida diligencia. El texto es el mismo de v1 (lang/es/concept.php); solo cambia la presentación: identidad de Alena Compliance (config/branding.php) y el resultado en su color. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <title>{{ __('concept.title') }} - {{ $request->code }}</title>
    <style>
        @page { margin: 125px 60px 80px 60px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #23303c; line-height: 1.6; }
        .header { position: fixed; top: -100px; left: 0; right: 0; height: 80px; }
        .header table { width: 100%; border-collapse: collapse; }
        .header img { height: 46px; }
        .header .title { text-align: right; font-size: 13px; font-weight: bold; color: {{ $colors['navy'] }}; letter-spacing: 0.5px; }
        .stripe { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .stripe td { height: 4px; padding: 0; font-size: 0; line-height: 0; }
        .footer { position: fixed; bottom: -55px; left: 0; right: 0; text-align: center; font-size: 8px; color: #6b7682; border-top: 1px solid #e2e6eb; padding-top: 6px; }
        p { margin: 0 0 12px 0; text-align: justify; }
        .date { text-align: right; margin-bottom: 16px; }
        .subject { margin-bottom: 18px; }
        .evaluated { background-color: {{ $colors['page'] }}; border-radius: 8px; padding: 12px 16px; margin: 6px 0 16px 0; }
        .evaluated .caption { font-size: 8px; text-transform: uppercase; letter-spacing: 0.5px; color: #6b7682; }
        .evaluated .name { font-size: 14px; font-weight: bold; color: {{ $colors['navy'] }}; }
        .facts { width: 100%; border-collapse: collapse; margin: 4px 0 18px 0; }
        .facts td { padding: 7px 0; border-bottom: 1px solid #e2e6eb; vertical-align: top; }
        .facts td.label { width: 55%; font-weight: bold; color: #33414f; }
        .chip { padding: 2px 10px; border-radius: 10px; font-weight: bold; font-size: 10px; }
        .chip-yes { background-color: #fde7e7; color: #b30a10; }
        .chip-no { background-color: #eef6dc; color: #4f7a0a; }
        .conclusion { margin: 26px 0 30px 0; padding: 18px 20px; border-left: 6px solid {{ $resultColor }}; background-color: {{ $colors['page'] }}; text-align: center; }
        .conclusion .lead { font-size: 11px; color: #33414f; }
        .conclusion .result { display: block; margin-top: 4px; font-size: 18px; font-weight: bold; text-transform: uppercase; color: {{ $resultColor }}; }
        .signature { text-align: center; margin-top: 26px; }
        .signature img { max-height: 60px; max-width: 180px; display: block; margin: 0 auto 8px auto; }
        .signature .line { border-top: 1px solid #33414f; width: 220px; margin: 0 auto 6px auto; }
    </style>
</head>
<body>
<div class="header">
    <table>
        <tr>
            <td>@if ($logo)<img src="{{ $logo }}" alt="{{ config('branding.name') }}">@endif</td>
            <td class="title">{{ __('concept.title') }}</td>
        </tr>
    </table>
    <table class="stripe">
        <tr>
            <td style="background-color: {{ $colors['green'] }};"></td>
            <td style="background-color: {{ $colors['yellow'] }};"></td>
            <td style="background-color: {{ $colors['red'] }};"></td>
        </tr>
    </table>
</div>

<div class="footer">{{ __('concept.footer', ['code' => $request->code, 'app' => config('branding.name'), 'date' => $generatedAt]) }}</div>

<p class="date">{{ $city }}, {{ $date }}</p>
<p class="subject">{{ __('concept.subject') }} <strong>{{ __('concept.subject_value') }}</strong></p>

<p>{{ __('concept.intro') }}</p>

<div class="evaluated">
    <div class="caption">{{ __('concept.evaluated') }}</div>
    <div class="name">{{ mb_strtoupper((string) $request->name_of_the_evaluated) }}</div>
    <div>{{ __('concept.identified_with') }} <strong>{{ mb_strtoupper((string) $documentType) }}</strong>. <strong>{{ $request->identification_number }}</strong></div>
</div>

<p>{{ __('concept.verified_on') }} <strong>{{ $date }}</strong>, {{ $resultText }}</p>

@if (filled($request->observacion))
    <p>{{ $request->observacion }}</p>
@endif
@if (filled($request->operador_to_customer_comment))
    <p>{{ strip_tags((string) $request->operador_to_customer_comment) }}</p>
@endif

<table class="facts">
    <tr>
        <td class="label">{{ __('concept.consult') }}</td>
        <td>{{ $consult }}</td>
    </tr>
    <tr>
        <td class="label">{{ __('concept.pep') }}</td>
        <td><span class="chip {{ $request->is_pep ? 'chip-yes' : 'chip-no' }}">{{ $request->is_pep ? __('concept.yes') : __('concept.no') }}</span></td>
    </tr>
</table>

<div class="conclusion">
    <span class="lead">{{ __('concept.conclusion') }}</span>
    <span class="result">{{ $resultLabel }}</span>
</div>

@if ($operator && $signature)
    <div class="signature">
        <img src="{{ $signature }}" alt="">
        <div class="line"></div>
        <strong>{{ $operator->fullName() }}</strong><br>
        <span>{{ $operator->profile?->workstation }}</span>
    </div>
@endif
</body>
</html>
