{{-- Needs $pending from AccountChangeVerifier::describe(). --}}
@once
<style>
    .acc-code { margin-bottom: 18px; padding: 16px 18px; border: 1px solid #bfdbfe; border-left: 4px solid #1d6fbf; border-radius: 14px; background: #eff6ff; color: #1e293b; text-align: left; }
    .acc-code-head { display: flex; gap: 12px; align-items: flex-start; }
    .acc-code-head > i { flex: none; display: grid; place-items: center; width: 36px; height: 36px; border-radius: 10px; background: #1d6fbf; color: #fff; font-size: 17px; }
    .acc-code-head strong { display: block; font-size: 14px; font-weight: 800; color: #0f2a44; }
    .acc-code-head p { margin: 3px 0 0; font-size: 12.5px; line-height: 1.55; color: #475569; }
    .acc-code-head b { color: #0f2a44; }
    .acc-code-form { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
    .acc-code-form input { flex: 1 1 160px; max-width: 220px; height: 42px; padding: 0 12px; border: 1px solid #94a3b8; border-radius: 10px; background: #fff; color: #0f172a; font-size: 18px; font-weight: 700; letter-spacing: 6px; text-align: center; }
    .acc-code-form input:focus { outline: none; border-color: #1d6fbf; box-shadow: 0 0 0 3px rgba(29, 111, 191, .18); }
    .acc-code-form button { height: 42px; padding: 0 18px; border: 0; border-radius: 10px; background: #1d6fbf; color: #fff; font-size: 13px; font-weight: 700; cursor: pointer; }
    .acc-code-form button:hover { background: #155a9c; }
    .acc-code-error { margin: 10px 0 0; font-size: 12.5px; font-weight: 600; color: #b91c1c; }
    .acc-code-links { display: flex; flex-wrap: wrap; gap: 6px 16px; margin-top: 10px; font-size: 12px; }
    .acc-code-links form { margin: 0; }
    .acc-code-links button { padding: 0; border: 0; background: none; color: #1d6fbf; font-weight: 700; cursor: pointer; }
    .acc-code-links button:hover { text-decoration: underline; }
    .acc-code-links button[disabled] { color: #94a3b8; cursor: default; text-decoration: none; }
    .acc-code-links .is-cancel { color: #b91c1c; }
    html[data-theme="dark"] .acc-code { background: #16304a; border-color: #2d4d6e; border-left-color: #6cb2ea; color: #e8eef6; }
    html[data-theme="dark"] .acc-code-head strong, html[data-theme="dark"] .acc-code-head b { color: #f1f5f9; }
    html[data-theme="dark"] .acc-code-head p { color: #b3c3d6; }
    html[data-theme="dark"] .acc-code-form input { background: #10141a; border-color: #3a4a5e; color: #f1f5f9; }
    html[data-theme="dark"] .acc-code-links button { color: #7cc4f5; }
    html[data-theme="dark"] .acc-code-links .is-cancel { color: #fda4af; }
    html[data-theme="dark"] .acc-code-error { color: #fda4af; }
</style>
@endonce
@php
    $codePurpose = $pending['purpose'];
    $codeExpires = \Carbon\Carbon::parse($pending['expires_at'])->timezone(config('app.timezone'))->format('g:i A');
    $codeParts = [];
    if ($codePurpose === 'password') {
        $codeParts[] = 'your password';
    }
    if (! empty($pending['new_email'])) {
        $codeParts[] = 'your email to <b>'.e($pending['new_email']).'</b>';
    }
    if (($pending['new_phone'] ?? null) !== null) {
        $codeParts[] = $pending['new_phone'] !== '' ? 'your phone number to <b>'.e($pending['new_phone']).'</b>' : 'your phone number to <b>none</b>';
    }
    $codeChanges = implode(' and ', $codeParts);
@endphp
<div class="acc-code" id="code-{{ $codePurpose }}">
    <div class="acc-code-head">
        <i class="bi bi-shield-lock-fill"></i>
        <div>
            <strong>Enter the code we emailed you</strong>
            <p>
                To change {!! $codeChanges !!}, enter the 6-digit code sent to <b>{{ $pending['sent_to'] }}</b>. It works until {{ $codeExpires }}. Nothing changes until the code is entered.
            </p>
        </div>
    </div>
    <form class="acc-code-form" method="POST" action="{{ route('profile.verify') }}">
        @csrf
        <input type="hidden" name="purpose" value="{{ $codePurpose }}">
        <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" placeholder="000000" aria-label="6-digit code" required @if(session('code_for', old('purpose')) === $codePurpose) autofocus @endif>
        <button type="submit"><i class="bi bi-check2-circle"></i> Confirm</button>
    </form>
    @if($errors->has('code') && old('purpose', $codePurpose) === $codePurpose)
        <p class="acc-code-error"><i class="bi bi-exclamation-circle-fill"></i> {{ $errors->first('code') }}</p>
    @endif
    <div class="acc-code-links">
        <form method="POST" action="{{ route('profile.verify.resend') }}">
            @csrf
            <input type="hidden" name="purpose" value="{{ $codePurpose }}">
            <button type="submit" data-resend-in="{{ $pending['resend_in'] }}">Send a new code</button>
        </form>
        <form method="POST" action="{{ route('profile.verify.cancel') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="purpose" value="{{ $codePurpose }}">
            <button type="submit" class="is-cancel">Cancel this change</button>
        </form>
    </div>
</div>
@once
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.acc-code [data-resend-in]').forEach((button) => {
        let left = Number(button.dataset.resendIn || 0);
        const label = button.textContent;
        const tick = () => {
            button.disabled = left > 0;
            button.textContent = left > 0 ? label + ' (' + left + 's)' : label;
            if (left-- > 0) setTimeout(tick, 1000);
        };
        tick();
    });
    document.querySelectorAll('.acc-code input[name="code"]').forEach((input) => {
        input.addEventListener('input', () => { input.value = input.value.replace(/\D/g, '').slice(0, 6); });
    });
});
</script>
@endonce
