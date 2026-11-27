<style>
    .av-field { display: flex; flex-direction: column; gap: 0; min-width: 0; width: 100%; }
    .av-field > input,
    .av-field > select,
    .av-field > textarea { width: 100%; }
    .av-msg { display: block; margin: 5px 0 0; color: #dc2626; font-size: 12px; font-weight: 600; line-height: 1.35; }
    .av-field > .av-msg { margin-top: 4px; }
    .av-msg::before { content: '\26A0'; margin-right: 5px; }
    input.av-bad, select.av-bad, textarea.av-bad { border-color: #dc2626 !important; box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.12) !important; }
    input.av-good, select.av-good, textarea.av-good { border-color: #16a34a !important; }
    input.av-checking { background-image: linear-gradient(90deg, transparent, rgba(14, 116, 144, 0.08), transparent); background-size: 200% 100%; animation: av-pulse 1s linear infinite; }
    input.av-locked { background-color: #f1f5f9 !important; cursor: not-allowed; }
    button.av-wait { opacity: 0.7; cursor: progress; }
    @keyframes av-pulse { from { background-position: 200% 0; } to { background-position: -200% 0; } }
</style>
<script>
    window.AUTO_VALIDATE = {
        checkUrl: @json(route('field.check', [], false)),
        csrf: @json(csrf_token()),
        who: @json($who ?? 'self'),
    };
</script>
<script src="{{ asset('js/auto-validate.js') }}?v={{ @filemtime(public_path('js/auto-validate.js')) }}" defer></script>
