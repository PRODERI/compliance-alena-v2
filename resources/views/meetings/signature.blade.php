<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('meeting.signature.title') }}</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; background: #f1f5f9; color: #1e293b; }
        main { max-width: 560px; margin: 48px auto; background: #fff; border-radius: 12px; padding: 32px; box-shadow: 0 4px 16px rgba(0,0,0,.08); }
        img { max-height: 56px; display: block; margin: 0 auto 24px; }
        h1 { font-size: 1.25rem; margin: 0 0 12px; text-align: center; }
        p { line-height: 1.5; }
        textarea { width: 100%; box-sizing: border-box; min-height: 96px; padding: 8px; border: 1px solid #cbd5e1; border-radius: 8px; font: inherit; }
        button { width: 100%; padding: 12px; border: 0; border-radius: 8px; color: #fff; font-size: 1rem; cursor: pointer; margin-top: 16px; }
        .approve { background: #16a34a; } .reject { background: #dc2626; }
        .result { text-align: center; font-size: 1.1rem; font-weight: 600; padding: 16px; border-radius: 8px; }
        .ok { background: #dcfce7; color: #166534; } .no { background: #fee2e2; color: #991b1b; }
        .notice { font-size: .8rem; color: #64748b; text-align: center; margin-top: 24px; }
        .error { color: #b91c1c; font-size: .875rem; }
    </style>
</head>
<body>
<main>
    <img src="{{ asset($brand['logo']) }}" alt="{{ $brand['company'] }}">
    <h1>{{ __('meeting.signature.title') }}</h1>

    @if ($done)
        <div class="result {{ $approve ? 'ok' : 'no' }}">
            {{ $approve ? __('meeting.signature.done_approve') : __('meeting.signature.done_reject') }}
        </div>
        <p style="text-align:center">{{ $meeting->name }} · {{ $meeting->code }}</p>
        @if ($already)
            <p style="text-align:center">{{ __('meeting.signature.already_on', ['date' => $already]) }}</p>
        @endif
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

    <p class="notice">{{ __('meeting.signature.notice') }}</p>
</main>
</body>
</html>
