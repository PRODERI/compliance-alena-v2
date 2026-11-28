{{-- Verificación pública de un concepto (ConceptVerificationController). Colores de config/branding.php. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('concept.verify.title') }} · {{ $company }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Montserrat', 'Segoe UI', Helvetica, Arial, sans-serif; background: {{ $colors['page'] }}; color: #23303c; }
        main { max-width: 560px; margin: 48px auto; padding: 0 16px; }
        .card { background: #fff; border-radius: 16px; padding: 32px; box-shadow: 0 2px 14px rgba(23, 34, 46, .07); }
        .brand { text-align: center; }
        .brand img { max-height: 56px; }
        .stripe { display: flex; width: 120px; height: 4px; margin: 14px auto 22px; border-radius: 4px; overflow: hidden; }
        .stripe span { flex: 1; }
        h1 { font-size: 1.3rem; margin: 0 0 8px; text-align: center; color: {{ $colors['navy'] }}; }
        .muted { color: #4e5a67; font-size: .92rem; line-height: 1.5; margin: 0 0 18px; text-align: center; }
        form { display: flex; gap: 8px; }
        label { display: block; font-size: .85rem; color: #4e5a67; margin-bottom: 6px; }
        input { flex: 1; padding: 12px 14px; border: 1px solid #d5dbe2; border-radius: 10px; font: inherit; text-transform: uppercase; letter-spacing: .05em; }
        input:focus { outline: none; border-color: {{ $colors['navy'] }}; }
        button { padding: 12px 18px; border: 0; border-radius: 10px; background: {{ $colors['navy'] }}; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .status { border-radius: 14px; padding: 18px 20px; margin-bottom: 18px; border: 1px solid; }
        .status h2 { margin: 0 0 4px; font-size: 1.1rem; }
        .status p { margin: 0; font-size: .9rem; line-height: 1.5; }
        .valid { background: #eef6dc; border-color: {{ $colors['green'] }}; color: #3f5a06; }
        .replaced, .expired { background: #fff4cc; border-color: {{ $colors['yellow'] }}; color: #7a5a00; }
        .missing { background: #fde7e7; border-color: {{ $colors['red'] }}; color: #a10e13; }
        dl { display: grid; grid-template-columns: 1fr 1fr; gap: 12px 18px; margin: 0 0 18px; padding: 16px 18px; border: 1px solid #e2e6eb; border-radius: 14px; }
        dt { font-size: .72rem; text-transform: uppercase; letter-spacing: .05em; color: #6b7682; }
        dd { margin: 2px 0 0; font-weight: 600; color: {{ $colors['navy'] }}; }
        .result { font-size: 1.05rem; }
        .notice { font-size: .78rem; color: #6b7682; text-align: center; margin: 0 0 18px; }
        .another { display: block; text-align: center; color: {{ $colors['navy'] }}; font-size: .9rem; }
    </style>
</head>
<body>
<main>
    <div class="card">
        <div class="brand"><img src="{{ asset($logo) }}" alt="{{ $company }}"></div>
        <div class="stripe"><span style="background: {{ $colors['green'] }}"></span><span style="background: {{ $colors['yellow'] }}"></span><span style="background: {{ $colors['red'] }}"></span></div>

        <h1>{{ __('concept.verify.title') }}</h1>

        @if ($state === null)
            <p class="muted">{{ __('concept.verify.intro', ['company' => $company]) }}</p>
            <form method="GET" action="{{ route('concepts.verify') }}">
                <label for="codigo" style="position:absolute;left:-9999px">{{ __('concept.verify.label') }}</label>
                <input id="codigo" name="codigo" required maxlength="32" autocomplete="off" placeholder="{{ __('concept.verify.placeholder') }}">
                <button type="submit">{{ __('concept.verify.submit') }}</button>
            </form>
        @elseif ($state === 'missing')
            <div class="status missing">
                <h2>{{ __('concept.verify.missing') }}</h2>
                <p>{{ __('concept.verify.missing_help') }}</p>
            </div>
            <a class="another" href="{{ route('concepts.verify') }}">{{ __('concept.verify.another') }}</a>
        @else
            <div class="status {{ $state }}">
                <h2>{{ __("concept.verify.{$state}") }}</h2>
                <p>{{ match ($state) {
                    'valid' => __('concept.verify.valid_help', ['company' => $company, 'date' => $expiresAt]),
                    'expired' => __('concept.verify.expired_help', ['company' => $company, 'date' => $expiresAt]),
                    default => __('concept.verify.replaced_help'),
                } }}</p>
            </div>

            <dl>
                <div><dt>{{ __('concept.verification') }}</dt><dd>{{ $code }}</dd></div>
                <div><dt>{{ __('concept.verify.request') }}</dt><dd>{{ $requestCode }}</dd></div>
                <div><dt>{{ __('concept.evaluated') }}</dt><dd>{{ $evaluated }}</dd></div>
                <div><dt>{{ __('concept.document') }}</dt><dd>{{ $document }}</dd></div>
                <div><dt>{{ __('concept.result') }}</dt><dd class="result" style="color: {{ $resultColor }}">{{ $resultLabel }}</dd></div>
                <div><dt>{{ __('concept.verify.issued') }}</dt><dd>{{ $issuedAt }}</dd></div>
                <div><dt>{{ __('concept.verify.valid_until') }}</dt><dd>{{ $expiresAt }}</dd></div>
            </dl>
            <p class="notice">{{ __('concept.verify.privacy') }}</p>
            <a class="another" href="{{ route('concepts.verify') }}">{{ __('concept.verify.another') }}</a>
        @endif
    </div>
</main>
</body>
</html>
