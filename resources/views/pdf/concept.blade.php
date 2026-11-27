<!DOCTYPE html>
<html lang="es">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; margin: 0; padding: 0; }
        table { width: 100%; border: 1px solid #000; border-collapse: collapse; }
        td { padding: 10px 80px; line-height: 1.6; text-align: justify; }
    </style>
</head>
<body>
<table cellspacing="0" cellpadding="8">
    <tr><td style="text-align: center; font-weight: bold; font-size: 15px; padding: 16px 0;">{{ __('concept.title') }}</td></tr>
    <tr><td style="text-align: left; padding: 20px 100px 8px 100px;">{{ $city }}, {{ $date }}</td></tr>
    <tr><td style="padding: 8px 80px 16px 80px;">{{ __('concept.subject') }} <strong>{{ __('concept.subject_value') }}</strong></td></tr>
    <tr><td>{{ __('concept.intro') }}</td></tr>
    <tr>
        <td style="padding: 14px 80px;">
            <strong>{{ mb_strtoupper((string) $request->name_of_the_evaluated) }}</strong> {{ __('concept.identified_with') }}
            <strong>{{ mb_strtoupper((string) $documentType) }}</strong>. <strong>{{ $request->identification_number }}</strong>
        </td>
    </tr>
    <tr><td>{{ __('concept.verified_on') }} <strong>{{ $date }}</strong>, {{ $resultText }}</td></tr>
    @if (filled($request->observacion))
        <tr><td>{{ $request->observacion }}</td></tr>
    @endif
    @if (filled($request->operador_to_customer_comment))
        <tr><td>{{ strip_tags((string) $request->operador_to_customer_comment) }}</td></tr>
    @endif
    <tr><td><strong>{{ __('concept.consult') }}</strong> {{ $consult }}.</td></tr>
    <tr>
        <td>
            <strong>{{ __('concept.pep') }}</strong>
            <span style="font-weight: bold; color: {{ $request->is_pep ? '#FF0000' : '#008000' }};">{{ $request->is_pep ? __('concept.yes') : __('concept.no') }}</span>
        </td>
    </tr>
    <tr>
        <td style="text-align: center; font-weight: bold; padding: 90px 80px 70px 80px;">
            {{ __('concept.conclusion') }}<br>
            <span style="text-transform: uppercase; color: {{ $resultColor }};">{{ $resultLabel }}</span>.
        </td>
    </tr>
    @if ($operator && $signature)
        <tr>
            <td style="padding: 30px 80px 60px 80px; text-align: center;">
                <img src="{{ $signature }}" style="max-height: 60px; max-width: 180px; display: block; margin: 0 auto 10px auto;">
                <div style="border-top: 1px solid #000; width: 210px; margin: 0 auto 8px auto;"></div>
                <strong>{{ $operator->fullName() }}</strong><br>
                <span>{{ $operator->profile?->workstation }}</span>
            </td>
        </tr>
    @endif
</table>
</body>
</html>
