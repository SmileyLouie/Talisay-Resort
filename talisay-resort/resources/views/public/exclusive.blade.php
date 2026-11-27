@extends('layouts.public')

@section('title', 'Exclusive full resort – '.$resortInfo['name'])
@section('meta_description', 'Book every room and cottage at '.$resortInfo['name'].' for a private event, with every activity included for free. Add the event details, check the full total, then pay.')

@section('content')
@php
    $peso = fn ($n) => '₱'.number_format((float) $n, 2);
    $rooms = $units->where('unit_type', 'room');
    $cottages = $units->where('unit_type', 'cottage');
    $changeUrl = $checkIn
        ? route('public.booking', ['check_in' => $checkIn, 'check_out' => $checkOut, 'guests' => $guests, 'exclusive' => 1, 'edit' => 1])
        : route('public.booking');
    $savedNote = old('special_requests', $eventNote);
    if (is_string($savedNote) && str_starts_with($savedNote, 'Occasion:')) {
        $savedNote = trim((string) preg_replace('/^Occasion:[^\n]*\n+/', '', $savedNote));
    }
    $openPay = $startStep === 'pay' || $errors->any() || session('error');

    $joinList = function (array $items): string {
        $items = array_values(array_filter($items, fn ($item) => $item !== null && $item !== ''));
        if (count($items) <= 1) {
            return $items[0] ?? '';
        }
        $last = array_pop($items);

        return implode(', ', $items).' and '.$last;
    };
    $countOf = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);
    $placePhrase = function ($list, string $one, string $many) use ($joinList, $countOf): ?string {
        if ($list->isEmpty()) {
            return null;
        }
        $names = $list->pluck('unit_number')->map(fn ($name) => e($name))->all();

        return ($list->count() === 1 ? 'the ' : 'all ').'<strong>'.$countOf($list->count(), $one, $many).'</strong> ('.$joinList($names).')';
    };
    $includeSentence = '';
    if ($checkIn) {
        $places = $joinList(array_filter([$placePhrase($rooms, 'room', 'rooms'), $placePhrase($cottages, 'cottage', 'cottages')]));
        $actCount = $includedActivities->count();
        $includeSentence = 'From <strong>'.e(\Carbon\Carbon::parse($checkIn)->format('M/j/y')).'</strong> to <strong>'.e(\Carbon\Carbon::parse($checkOut)->format('M/j/y')).'</strong> ('.$countOf($nights, 'night', 'nights').'), '
            .'this exclusive booking reserves '.($places !== '' ? $places : 'the whole resort').' for your group only, so no other guest can book them on those days. '
            .($actCount
                ? 'It also includes '.($actCount === 1 ? 'the ' : 'all ').'<strong>'.$countOf($actCount, 'activity', 'activities').'</strong> ('.$joinList($includedActivities->pluck('title')->map(fn ($title) => e($title))->all()).') for <strong>free</strong>. '
                    .'Activities cost nothing extra on an exclusive booking: '.($actCount === 1 ? 'it is' : 'they are').' booked for your whole group automatically, so you only pay for the rooms and cottages. '
                : 'No activities are open for booking right now. Any activity added later is free on an exclusive booking. ')
            .'Up to <strong>'.$countOf($visitorCap, 'guest', 'guests').'</strong> can come, the resort’s daily visitor cap.';
    }
@endphp
<section class="lp-book-page">
    <div class="lp-section">
        @if(session('success'))
            <div class="lp-note lp-note-ok"><i class="bi bi-check-circle-fill"></i> {{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="lp-note lp-note-bad"><i class="bi bi-exclamation-triangle-fill"></i> {{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="lp-note lp-note-bad"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        @if($doneRef)
            <div class="lp-confirm lp-book-main">
                <i class="bi bi-check-circle"></i>
                <h2>Request received</h2>
                <p class="lp-ref">{{ $doneRef }}</p>
                <p style="color:#475569;max-width:520px;margin:12px auto 8px;">Management will review this exclusive request before the whole resort is reserved for your dates. Keep the reference.</p>
                @include('partials.confirm-receipt', ['doneBookings' => $doneBookings ?? []])
                <div class="lp-confirm-actions">
                    <a class="lp-btn lp-btn-sand" href="{{ route('tourist.bookings') }}">My bookings</a>
                    <a class="lp-btn lp-btn-outline" href="{{ url('/') }}">Back to home</a>
                </div>
            </div>
        @else
            <div class="lp-ex-head">
                <div class="lp-label">Private stay</div>
                <h1>{{ $exclusive['title'] }}</h1>
                <p>{{ $exclusive['description'] }}</p>
            </div>

            @if(!$checkIn)
                <div class="lp-ex-card">
                    <h2>Choose your dates first</h2>
                    <p style="color:#475569;">{{ $dateMessage }}</p>
                    <a class="lp-btn lp-btn-sand" href="{{ $changeUrl }}" style="margin-top:16px;"><i class="bi bi-calendar-check"></i> Select dates</a>
                </div>
            @elseif($blocked)
                <div class="lp-ex-card">
                    <h2>These dates are already in use</h2>
                    <p style="color:#475569;">Another reservation uses a room or cottage between {{ \Carbon\Carbon::parse($checkIn)->format('M/j/y') }} and {{ \Carbon\Carbon::parse($checkOut)->format('M/j/y') }}, so the whole resort cannot be booked then.</p>
                    <a class="lp-btn lp-btn-sand" href="{{ $changeUrl }}" style="margin-top:16px;"><i class="bi bi-calendar-check"></i> Choose different dates</a>
                </div>
            @else
                <div class="lp-steps" id="exSteps">
                    <a class="lp-step is-done" href="{{ $changeUrl }}"><i class="bi bi-calendar3"></i><span>Check-in &amp; Check-out Date</span></a>
                    <button type="button" class="lp-step is-on" data-ex-goto="info"><i class="bi bi-stars"></i><span>Event Information</span></button>
                    <button type="button" class="lp-step" data-ex-goto="review"><i class="bi bi-receipt"></i><span>Full Total</span></button>
                    <button type="button" class="lp-step" data-ex-goto="pay"><i class="bi bi-wallet2"></i><span>Payment</span></button>
                </div>

                <form id="exclusiveForm" method="POST" action="{{ route('tourist.bookings.special-resort') }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="wizard" value="1">
                    <input type="hidden" name="all_activities" value="1">
                    <input type="hidden" name="check_in_date" value="{{ $checkIn }}">
                    <input type="hidden" name="check_out_date" value="{{ $checkOut }}">
                    <span class="js-stay-total" hidden>{{ $peso($total) }}</span>

                    <div class="lp-ex-layout lp-ex-single">
                        <div>
                            <div data-ex-panel="info">
                                <article class="lp-ex-card">
                                    <h2>What your exclusive booking includes</h2>
                                    <p class="lp-ex-lead">{{ $exclusive['information'] }}</p>
                                    <p class="lp-ex-sentence" id="exIncludes">{!! $includeSentence !!}</p>

                                    <h3 class="lp-ex-sub lp-ex-sub-row">Your booking summary <a href="{{ $changeUrl }}">Change dates</a></h3>
                                    <div class="lp-ex-summary">
                                        <dl>
                                            <div><dt>Check in</dt><dd>{{ \Carbon\Carbon::parse($checkIn)->format('M/j/y') }}</dd></div>
                                            <div><dt>Check out</dt><dd>{{ \Carbon\Carbon::parse($checkOut)->format('M/j/y') }}</dd></div>
                                            <div><dt>Nights</dt><dd>{{ $nights }}</dd></div>
                                            <div><dt>Guests</dt><dd data-ex-guests></dd></div>
                                            <div><dt>Occasion</dt><dd data-ex-occasion></dd></div>
                                        </dl>
                                    </div>

                                    <details class="lp-ex-more">
                                        <summary>See every room and cottage</summary>
                                        <table class="lp-ex-units">
                                            <thead><tr><th>Place</th><th>Kind</th><th>Sleeps</th><th>Per night</th></tr></thead>
                                            <tbody>
                                                @foreach($rooms->concat($cottages) as $unit)
                                                    <tr>
                                                        <td>{{ $unit->unit_number }}</td>
                                                        <td>{{ $unit->type_label }} · {{ $unit->variant_label }}</td>
                                                        <td>{{ (int) $unit->max_occupancy }}</td>
                                                        <td>{{ $peso($unit->price_per_night) }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </details>
                                </article>

                                <article class="lp-ex-card">
                                    <h2>Your event</h2>
                                    <p class="lp-ex-lead">Tell the resort how many guests are coming and what the stay is for. Continue opens the full total.</p>
                                    <div class="lp-ex-form">
                                        <div class="lp-ex-row">
                                            <label>
                                                <span class="lp-field-label">Number of guests <span class="req-star" aria-hidden="true">*</span></span>
                                                <input type="number" name="guests_count" id="exclusiveGuests" min="1" max="{{ $visitorCap }}" value="{{ old('guests_count', $guests) }}" required>
                                                <small>1 to {{ $visitorCap }} guests</small>
                                            </label>
                                            <label>
                                                <span class="lp-field-label">What is this booking for? <span class="req-star" aria-hidden="true">*</span></span>
                                                <select name="occasion" id="occasion" required>
                                                    <option value="">Choose the occasion</option>
                                                    @foreach(\App\Models\Booking::occasions() as $choice)
                                                        <option value="{{ $choice }}" @selected(old('occasion', $occasion) === $choice)>{{ $choice }}</option>
                                                    @endforeach
                                                </select>
                                                <small>For example a wedding or a reunion</small>
                                            </label>
                                        </div>
                                        <label>
                                            <span class="lp-field-label">Event details <span class="req-star" aria-hidden="true">*</span></span>
                                            <textarea name="special_requests" id="eventNote" maxlength="1000" required placeholder="Event details or special requests">{{ $savedNote }}</textarea>
                                            <small id="noteCount">At least 10 characters</small>
                                        </label>
                                    </div>
                                    <div class="lp-recap-actions lp-ex-actions">
                                        <a class="lp-btn lp-btn-outline" href="{{ $changeUrl }}"><i class="bi bi-arrow-left"></i> Change dates</a>
                                        <button type="button" class="lp-btn lp-btn-sand lp-continue lp-needs-input" id="toReview" aria-disabled="true" data-need="Fill in the number of guests, what the booking is for, and the event details first.">Continue</button>
                                    </div>
                                    <p class="lp-ex-wait" id="infoWait">Fill in the number of guests, the occasion, and the event details to continue.</p>
                                </article>
                            </div>

                            <div data-ex-panel="review" hidden>
                                <article class="lp-ex-card">
                                    <h2>Your full total</h2>
                                    <p class="lp-recap-dates">
                                        <span><i class="bi bi-calendar3"></i>{{ \Carbon\Carbon::parse($checkIn)->format('M/j/y') }} to {{ \Carbon\Carbon::parse($checkOut)->format('M/j/y') }}</span>
                                        <span><i class="bi bi-moon-stars"></i>{{ $nights }} {{ $nights === 1 ? 'night' : 'nights' }}</span>
                                        <span><i class="bi bi-people"></i><b data-ex-guests></b></span>
                                        <span><i class="bi bi-balloon-heart"></i><b data-ex-occasion></b></span>
                                    </p>
                                    <div class="lp-recap-list">
                                        <article class="lp-recap-item">
                                            <div class="lp-recap-ph"><i class="bi bi-stars"></i></div>
                                            <div class="lp-recap-info">
                                                <h4>Whole resort</h4>
                                                <p>{{ $rooms->count() }} {{ $rooms->count() === 1 ? 'room' : 'rooms' }} and {{ $cottages->count() }} {{ $cottages->count() === 1 ? 'cottage' : 'cottages' }}, private to your group</p>
                                                <p>{{ $peso($nightSum) }} per night × {{ $nights }} {{ $nights === 1 ? 'night' : 'nights' }}</p>
                                                @if($includedActivities->isNotEmpty())
                                                    <p>{{ $includedActivities->count() === 1 ? 'The activity is' : 'All '.$includedActivities->count().' activities are' }} included for free</p>
                                                @endif
                                            </div>
                                            <div class="lp-recap-price"><strong>{{ $peso($total) }}</strong></div>
                                        </article>
                                    </div>
                                    <div class="lp-ex-quote">
                                        <span>Event details</span>
                                        <p data-ex-note></p>
                                    </div>
                                    <div class="lp-recap-total">
                                        <div><span>Whole resort</span><strong>{{ $peso($total) }}</strong></div>
                                        @if($includedActivities->isNotEmpty())
                                            <div><span>Activities</span><strong>Free</strong></div>
                                        @endif
                                        <div class="lp-recap-grand"><span>Total</span><strong>{{ $peso($total) }}</strong></div>
                                    </div>
                                    <div class="lp-recap-actions">
                                        <button type="button" class="lp-btn lp-btn-outline" data-ex-goto="info"><i class="bi bi-arrow-left"></i> Back</button>
                                        <button type="button" class="lp-btn lp-btn-sand lp-continue" data-ex-goto="pay">Continue to payment</button>
                                    </div>
                                </article>
                            </div>

                            <div data-ex-panel="pay" hidden>
                                <article class="lp-ex-card">
                                    <h2>Payment</h2>
                                    <p class="lp-ex-lead">Total to pay: <strong>{{ $peso($total) }}</strong>. The booking stays pending until management confirms it.</p>
                                    @if($guestReady)
                                        @include('partials.guest-payment-fields', ['chooseMethod' => true, 'methodList' => true])
                                        <div class="lp-recap-actions lp-ex-actions">
                                            <button type="button" class="lp-btn lp-btn-outline" data-ex-goto="review"><i class="bi bi-arrow-left"></i> Back</button>
                                            <button type="submit" class="lp-btn lp-btn-sand lp-continue" id="payBtn"><i class="bi bi-wallet2"></i> Pay and request the resort</button>
                                        </div>
                                    @else
                                        <div class="lp-ex-login">
                                            <i class="bi bi-person-lock"></i>
                                            <div>
                                                <strong>Log in to pay</strong>
                                                <p>Your dates, guests, and event details stay with this booking. After you log in, you come back here to pay.</p>
                                            </div>
                                        </div>
                                        <div class="lp-recap-actions lp-ex-actions">
                                            <button type="button" class="lp-btn lp-btn-outline" data-ex-goto="review"><i class="bi bi-arrow-left"></i> Back</button>
                                            <button type="button" class="lp-btn lp-btn-sand lp-continue" id="loginBtn"><i class="bi bi-box-arrow-in-right"></i> Log in to pay</button>
                                        </div>
                                    @endif
                                </article>
                            </div>
                        </div>
                    </div>
                </form>
            @endif
        @endif
    </div>
</section>
@endsection

@if($checkIn && !$blocked && !$doneRef)
@push('scripts')
<script>
(function () {
    const form = document.getElementById('exclusiveForm');
    if (!form) return;
    const occasion = document.getElementById('occasion');
    const guests = document.getElementById('exclusiveGuests');
    const note = document.getElementById('eventNote');
    const toReview = document.getElementById('toReview');
    const cap = {{ (int) $visitorCap }};
    const order = ['info', 'review', 'pay'];
    let step = 'info';

    const count = () => Math.floor(Number(guests.value) || 0);
    const ready = () => occasion.value !== '' && count() >= 1 && count() <= cap && note.value.trim().length >= 10;

    function missingFields() {
        const missing = [];
        if (count() < 1 || count() > cap) missing.push([guests, 'the number of guests (1 to ' + cap + ')']);
        if (occasion.value === '') missing.push([occasion, 'what the booking is for']);
        if (note.value.trim().length < 10) missing.push([note, 'the event details (at least 10 characters)']);
        return missing;
    }

    function paint() {
        const ok = ready();
        const missing = missingFields();
        const names = missing.map((item) => item[1]);
        const list = names.length > 1 ? names.slice(0, -1).join(', ') + ' and ' + names[names.length - 1] : names[0];
        lpLock(toReview, !ok, 'Fill in ' + list + ' first.', () => {
            if (missing[0]) missing[0][0].focus();
        });
        document.getElementById('infoWait').hidden = ok;
        const left = 10 - note.value.trim().length;
        document.getElementById('noteCount').textContent = left > 0 ? 'At least 10 characters (' + left + ' more)' : note.value.trim().length + ' of 1000 characters';

        const people = count();
        document.querySelectorAll('[data-ex-guests]').forEach((el) => { el.textContent = people ? people + (people === 1 ? ' guest' : ' guests') : '—'; });
        document.querySelectorAll('[data-ex-occasion]').forEach((el) => { el.textContent = occasion.value || '—'; });
        const quote = form.querySelector('[data-ex-note]');
        if (quote) quote.textContent = note.value.trim();
        if (typeof refreshPayQuote === 'function') refreshPayQuote(form);
    }

    function go(next, scroll = true) {
        if (next !== 'info' && !ready()) next = 'info';
        step = next;
        document.querySelectorAll('[data-ex-panel]').forEach((panel) => { panel.hidden = panel.dataset.exPanel !== step; });
        const at = order.indexOf(step);
        document.querySelectorAll('#exSteps [data-ex-goto]').forEach((btn) => {
            const i = order.indexOf(btn.dataset.exGoto);
            btn.classList.toggle('is-on', i === at);
            btn.classList.toggle('is-done', i < at);
        });
        paint();
        if (step === 'pay' && typeof showPayPanels === 'function') showPayPanels(form);
        if (scroll) document.getElementById('exSteps').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    document.querySelectorAll('[data-ex-goto]').forEach((btn) => btn.addEventListener('click', () => {
        const target = btn.dataset.exGoto;
        if (btn.closest('#exSteps') && order.indexOf(target) >= order.indexOf(step) && !btn.classList.contains('is-done')) return;
        go(target);
    }));
    toReview.addEventListener('click', () => { if (ready()) go('review'); });
    [occasion, guests, note].forEach((field) => field.addEventListener('input', paint));
    occasion.addEventListener('change', paint);

    form.addEventListener('submit', (event) => {
        if (!ready()) { event.preventDefault(); go('info'); return; }
        if (step !== 'pay') { event.preventDefault(); return; }
        if (typeof prepareResortPayment === 'function' && prepareResortPayment(form) === false) {
            event.preventDefault();
        }
    });

    document.getElementById('loginBtn')?.addEventListener('click', () => {
        if (!ready()) { go('info'); return; }
        const q = new URLSearchParams({
            check_in: form.check_in_date.value,
            check_out: form.check_out_date.value,
            guests: String(count()),
            occasion: occasion.value,
            note: note.value.trim().slice(0, 500),
            step: 'pay'
        });
        openLoginModal(null, '/booking/exclusive?' + q.toString());
    });

    go(@js($openPay ? 'pay' : 'info'), false);
})();
</script>
@endpush
@endif
