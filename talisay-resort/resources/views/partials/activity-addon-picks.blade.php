@php
    $activities = $activities ?? \App\Models\ResortActivity::bookable();
    $addonActivityUsage = \App\Models\ResortActivity::upcomingUsage();
@endphp
@if($activities->isNotEmpty())
    <div class="js-activity-block" data-activity-usage='{!! json_encode((object) $addonActivityUsage) !!}'>
        <label class="block text-xs font-bold text-slate-700 mb-2">Add an activity</label>
        <p class="text-[11px] text-slate-500 mb-2">Optional. A checked activity is added to this booking and to the total.
        </p>
        <div class="lp-activity-picks">
            @foreach($activities as $activity)
                <label class="lp-activity-pick" data-activity="{{ $activity->id }}"
                    data-limit="{{ $activity->daily_limit ?: '' }}">
                    <input type="checkbox" class="js-activity-addon" name="activity_ids[]" value="{{ $activity->id }}"
                        data-price="{{ (float) ($activity->price ?? 0) }}" @checked(in_array((string) $activity->id, array_map('strval', old('activity_ids', [])), true))>
                    <span>
                        <strong>{{ $activity->title }}</strong>
                        <em>{{ $activity->schedule ?: 'By arrangement' }}@if($activity->duration) ·
                        {{ $activity->duration }}@endif @if($activity->description) ·
                            {{ \Illuminate\Support\Str::limit($activity->description, 70) }}@endif</em>
                        <small class="lp-activity-left" hidden></small>
                    </span>
                    <b>{{ $activity->price !== null ? '₱' . number_format($activity->price, 0) : 'Included' }}</b>
                    <a class="lp-activity-more" href="{{ route('public.activity', $activity) }}" target="_blank" rel="noopener"
                        title="Opens in a new tab"><i class="bi bi-info-circle"></i> Details</a>
                </label>
            @endforeach
        </div>
    </div>
    @once
        <script>
            (function () {
                function syncAddonActivityLimits(block) {
                    if (!block) return;
                    let usage = {};
                    try { usage = JSON.parse(block.dataset.activityUsage || '{}') || {}; } catch (e) { usage = {}; }
                    const form = block.closest('form') || document;
                    const dateInput = form.querySelector('input[name="booking_date"], input[name="check_in_date"]');
                    const day = dateInput ? String(dateInput.value || '').slice(0, 10) : '';
                    block.querySelectorAll('.lp-activity-pick[data-activity]').forEach((row) => {
                        const limit = Number(row.dataset.limit || 0);
                        const box = row.querySelector('input[type="checkbox"]');
                        const note = row.querySelector('.lp-activity-left');
                        const used = day && limit ? Number((usage[row.dataset.activity] || {})[day] || 0) : 0;
                        const left = day && limit ? Math.max(0, limit - used) : null;
                        const full = left !== null && left <= 0;
                        row.classList.toggle('is-full', full);
                        if (box) {
                            box.disabled = full;
                            if (full && box.checked) {
                                box.checked = false;
                                box.dispatchEvent(new Event('change', { bubbles: true }));
                            }
                        }
                        if (note) {
                            note.hidden = left === null;
                            note.textContent = left === null ? '' : (full ? 'Fully booked on selected date' : (left + (left === 1 ? ' spot' : ' spots') + ' left'));
                        }
                        let badge = row.querySelector('.lp-unavailable-badge');
                        if (full) {
                            if (!badge) {
                                badge = document.createElement('span');
                                badge.className = 'lp-unavailable-badge';
                                badge.innerHTML = '<i class="bi bi-lock-fill" aria-hidden="true"></i> Full';
                                row.appendChild(badge);
                            }
                        } else if (badge) {
                            badge.remove();
                        }
                    });
                }
                function initAllAddonBlocks() {
                    document.querySelectorAll('.js-activity-block[data-activity-usage]').forEach((block) => {
                        syncAddonActivityLimits(block);
                        const form = block.closest('form');
                        if (form && !form.dataset.actLimitBound) {
                            form.dataset.actLimitBound = '1';
                            form.addEventListener('change', () => syncAddonActivityLimits(block));
                            form.addEventListener('input', () => syncAddonActivityLimits(block));
                        }
                    });
                }
                if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initAllAddonBlocks);
                else initAllAddonBlocks();
                window.addEventListener('open-booking-modal', () => setTimeout(initAllAddonBlocks, 50));
            })();
        </script>
    @endonce
@endif