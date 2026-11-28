{{-- Página pública de firma de actas (enlace del correo). Muestra el resumen del acta para que quien firma sepa
     qué está aprobando, el acceso al PDF completo y la confirmación. Colores de config/branding.php. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('meeting.signature.title') }} · {{ $meeting->code }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Montserrat', 'Segoe UI', Helvetica, Arial, sans-serif; background: {{ $colors['page'] }}; color: #23303c; }
        main { max-width: 640px; margin: 40px auto; padding: 0 16px; }
        .card { background: #fff; border-radius: 16px; padding: 32px; box-shadow: 0 2px 14px rgba(23, 34, 46, .07); }
        .brand { text-align: center; }
        .brand img { max-height: 56px; }
        .stripe { display: flex; width: 120px; height: 4px; margin: 14px auto 22px; border-radius: 4px; overflow: hidden; }
        .stripe span { flex: 1; }
        h1 { font-size: 1.3rem; margin: 0 0 4px; text-align: center; color: {{ $colors['navy'] }}; }
        .code { text-align: center; color: #6b7682; font-size: .85rem; margin: 0 0 22px; }
        .greeting { font-size: 1.05rem; font-weight: 600; color: {{ $colors['navy'] }}; margin: 0 0 2px; }
        .muted { color: #4e5a67; font-size: .92rem; line-height: 1.5; margin: 0; }
        .summary { background: {{ $colors['page'] }}; border-radius: 12px; padding: 16px 18px; margin: 18px 0; }
        .summary h2 { margin: 0 0 10px; font-size: .78rem; text-transform: uppercase; letter-spacing: .05em; color: #6b7682; }
        .facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px 18px; margin: 0; }
        .facts dt { font-size: .75rem; color: #6b7682; }
        .facts dd { margin: 0; font-weight: 600; font-size: .92rem; color: {{ $colors['navy'] }}; }
        .text-block { margin-top: 14px; }
        .text-block strong { display: block; font-size: .78rem; text-transform: uppercase; letter-spacing: .05em; color: #6b7682; margin-bottom: 3px; }
        .text-block p { margin: 0; line-height: 1.5; font-size: .92rem; }
        .pdf { display: flex; gap: 12px; align-items: center; padding: 12px 14px; border: 1px solid #e2e6eb; border-radius: 12px; text-decoration: none; color: {{ $colors['navy'] }}; margin-bottom: 22px; }
        .pdf:hover { border-color: {{ $colors['navy'] }}; }
        .pdf .icon { flex: 0 0 auto; width: 40px; height: 40px; border-radius: 10px; background: {{ $colors['help'] }}; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: .7rem; }
        .pdf .label { font-weight: 600; }
        .pdf .help { display: block; font-size: .8rem; color: #6b7682; font-weight: 400; }
        .action { border-top: 1px solid #e2e6eb; padding-top: 20px; }
        .action p { margin: 0 0 12px; line-height: 1.5; }
        label { display: block; font-size: .85rem; color: #4e5a67; margin-bottom: 6px; }
        textarea { width: 100%; min-height: 90px; padding: 10px 12px; border: 1px solid #d5dbe2; border-radius: 10px; font: inherit; }
        textarea:focus { outline: none; border-color: {{ $colors['navy'] }}; }
        button { width: 100%; padding: 13px; border: 0; border-radius: 10px; color: #fff; font-size: 1rem; font-weight: 600; cursor: pointer; margin-top: 14px; font-family: inherit; }
        .approve { background: #5f8a0f; }
        .reject { background: {{ $colors['red'] }}; }
        .result { text-align: center; font-size: 1.1rem; font-weight: 700; padding: 16px; border-radius: 12px; border-left: 6px solid; }
        .ok { background: #eef6dc; color: #3f5a06; border-color: {{ $colors['green'] }}; }
        .no { background: #fde7e7; color: #a10e13; border-color: {{ $colors['red'] }}; }
        .notice { font-size: .78rem; color: #6b7682; text-align: center; margin: 22px 0 0; }
        .error { color: #b30a10; font-size: .85rem; margin-top: 6px; }
    </style>
</head>
<body>
<main>
    <div class="card">
        <div class="brand"><img src="{{ asset($brand['logo']) }}" alt="{{ $brand['company'] }}"></div>
        <div class="stripe"><span style="background: {{ $colors['green'] }}"></span><span style="background: {{ $colors['yellow'] }}"></span><span style="background: {{ $colors['red'] }}"></span></div>

        <h1>{{ __('meeting.signature.title') }}</h1>
        <p class="code">{{ $meeting->name }} · {{ __('meeting.code') }} {{ $meeting->code }}</p>

        <p class="greeting">{{ __('meeting.signature.greeting', ['name' => $assistant?->fullname]) }}</p>
        @if (filled($role))
            <p class="muted">{{ __('meeting.signature.role', ['role' => mb_strtolower((string) $role)]) }}</p>
        @endif

        <section class="summary">
            <h2>{{ __('meeting.signature.summary') }}</h2>
            <dl class="facts">
                <div><dt>{{ __('meeting.client') }}</dt><dd>{{ $meeting->company?->name ?? '—' }}</dd></div>
                <div><dt>{{ __('meeting.date') }}</dt><dd>{{ __('meeting.signature.schedule', ['date' => $meeting->date?->format('d/m/Y') ?? '—', 'start' => $meeting->date_start ?? '—', 'end' => $meeting->date_end ?? '—']) }}</dd></div>
                <div><dt>{{ __('meeting.modality') }}</dt><dd>{{ $modality }}</dd></div>
                <div><dt>{{ __('meeting.signature.organizer') }}</dt><dd>{{ $meeting->user?->fullName() ?? '—' }}</dd></div>
            </dl>
            @if (filled($objective))
                <div class="text-block"><strong>{{ __('meeting.signature.objective') }}</strong><p>{{ $objective }}</p></div>
            @endif
            @if (filled($conclusions))
                <div class="text-block"><strong>{{ __('meeting.signature.conclusions') }}</strong><p>{{ $conclusions }}</p></div>
            @endif
        </section>

        <a class="pdf" href="{{ route('meetings.signature.pdf', ['token' => $token]) }}" target="_blank" rel="noopener">
            <span class="icon">PDF</span>
            <span class="label">{{ __('meeting.signature.view_pdf') }}<span class="help">{{ __('meeting.signature.view_pdf_help') }}</span></span>
        </a>

        <div class="action">
            @if ($done)
                <div class="result {{ $approve ? 'ok' : 'no' }}">
                    {{ $approve ? __('meeting.signature.done_approve') : __('meeting.signature.done_reject') }}
                </div>
                <p class="notice" style="margin-top: 12px;">{{ $already ? __('meeting.signature.already_on', ['date' => $already]) : __('meeting.signature.done_help') }}</p>
            @else
                <p>{{ __('meeting.signature.intro', [
                    'action' => $approve ? __('meeting.signature.approve') : __('meeting.signature.reject'),
                    'name' => $meeting->name,
                    'code' => $meeting->code,
                ]) }}</p>
                <form method="POST" action="{{ route('meetings.signature.store', ['token' => $token]) }}">
                    @csrf
                    <label for="comment">{{ __('meeting.signature.comment') }}</label>
                    <textarea id="comment" name="comment" maxlength="2000">{{ old('comment') }}</textarea>
                    @error('comment')<div class="error">{{ $message }}</div>@enderror
                    <button type="submit" class="{{ $approve ? 'approve' : 'reject' }}">
                        {{ $approve ? __('meeting.signature.confirm_approve') : __('meeting.signature.confirm_reject') }}
                    </button>
                </form>
            @endif
        </div>

        <p class="notice">{{ __('meeting.signature.notice') }}</p>
    </div>
</main>
</body>
</html>
