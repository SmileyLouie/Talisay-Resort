{{-- Keeps hourly stays inside opening hours. Wrap the start-time select and the hours input in [data-hour-guard]. --}}
@once
<script>
(function () {
    const CLOSES = @json(\App\Support\BookingRules::closingTime());
    const CLOSES_LABEL = @json(\App\Support\BookingRules::display(\App\Support\BookingRules::closingTime()));
    const minutes = (clock) => {
        const [h, m] = String(clock || '').split(':').map(Number);
        return (h || 0) * 60 + (m || 0);
    };
    const label = (total) => {
        const h = Math.floor(total / 60) % 24;
        const m = total % 60;
        return ((h % 12) || 12) + ':' + String(m).padStart(2, '0') + ' ' + (h < 12 ? 'AM' : 'PM');
    };
    function guard(box) {
        const start = box.querySelector('select');
        const hours = box.querySelector('input[type="number"]');
        if (!start || !hours || !start.value) return;
        const begin = minutes(start.value);
        const most = Math.max(1, Math.min(12, Math.floor((minutes(CLOSES) - begin) / 60)));
        hours.max = String(most);
        let note = box.querySelector(':scope > .hour-guard-note');
        if (!note) {
            note = document.createElement('p');
            note.className = 'hour-guard-note';
            box.appendChild(note);
        }
        const asked = Number(hours.value || 1);
        if (asked > most) {
            hours.value = String(most);
            hours.dispatchEvent(new Event('input', { bubbles: true }));
            hours.dispatchEvent(new Event('change', { bubbles: true }));
            note.textContent = 'The resort closes at ' + CLOSES_LABEL + '. From ' + label(begin) + ' you can book up to ' + most + (most === 1 ? ' hour' : ' hours') + '.';
            note.classList.add('is-warning');
            return;
        }
        note.textContent = 'Ends at ' + label(begin + asked * 60) + '. Hourly stays must end by closing time, ' + CLOSES_LABEL + '.';
        note.classList.remove('is-warning');
    }
    const check = (event) => {
        const box = event.target.closest && event.target.closest('[data-hour-guard]');
        if (box) guard(box);
    };
    document.addEventListener('change', check);
    document.addEventListener('input', check);
    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-hour-guard]').forEach(guard));
})();
</script>
@endonce
