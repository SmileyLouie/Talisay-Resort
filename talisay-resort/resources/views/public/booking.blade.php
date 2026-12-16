@extends('layouts.public')

@section('title', 'Booking – ' . $resortInfo['name'])
@section('meta_description', 'Choose your dates, a room or cottage, and how to pay at ' . $resortInfo['name'] . '.')

@section('content')
    <section class="lp-banner lp-banner-book" style="background-image:url('{{ $bannerImage }}')">
        <div class="lp-banner-box">
            <div class="lp-eyebrow">Reservations</div>
            <h1>Book your stay</h1>
            <p>Pick your dates, choose a room or cottage, then pay online or in cash when you arrive.</p>
        </div>
    </section>

    <section class="lp-book-page">
        <div class="lp-section">
            @if(session('success'))
                <div class="lp-note lp-note-ok"><i class="bi bi-check-circle-fill"></i> {{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="lp-note lp-note-bad"><i class="bi bi-exclamation-triangle-fill"></i> {{ session('error') }}</div>
            @endif
            @if($errors->any())
                <div class="lp-note lp-note-bad">
                    <ul>@foreach($errors->all() as $error)
                    <li>{{ $error }}</li>@endforeach
                    </ul>
                </div>
            @endif
            <div class="lp-steps" id="lpSteps">
                <button type="button" class="lp-step is-on" data-goto="1"><i class="bi bi-calendar3"></i><span>Check-in
                        &amp; Check-out Date</span></button>
                <button type="button" class="lp-step" data-goto="2"><i class="bi bi-house-door"></i><span>Select Room /
                        Cottage</span></button>
                <button type="button" class="lp-step" data-goto="3"><i class="bi bi-receipt"></i><span>Full
                        Total</span></button>
                <button type="button" class="lp-step" data-goto="4"><i
                        class="bi bi-wallet2"></i><span>Payment</span></button>
                <button type="button" class="lp-step" data-goto="5"><i class="bi bi-check-lg"></i><span>Booking
                        Confirmation</span></button>
            </div>

            <div class="lp-date-step" data-panel="1">
                <div class="lp-book-head">
                    <div class="lp-label">Step 1 of 5</div>
                    <h2>Choose your dates</h2>
                </div>
                <div class="lp-pinned" id="pinnedStay" hidden>
                    <span>Selected</span>
                    <strong id="pinnedName"></strong>
                    <p id="pinnedMeta"></p>
                </div>
                <div class="lp-date-modes">
                    <div class="lp-stay-toggle" id="stayToggle">
                        <button type="button" data-stay="night" class="is-on">Per night</button>
                        @if(\App\Support\BookingRules::hourlyStaysEnabled())
                            <button type="button" data-stay="hour">Per hour</button>
                        @endif
                    </div>
                    <button type="button" class="lp-exclusive" id="exclusiveStart"><i class="bi bi-stars"></i>
                        {{ $exclusiveTitle }}</button>
                </div>
                <p class="lp-form-note lp-date-hint" id="exclusiveHint" hidden>This reserves every room and cottage. Choose
                    check-in and check-out, then press Continue. That opens the full-resort page.</p>

                <div class="lp-date-area" id="dateArea">
                    <div class="lp-date-fields" id="dateFields">
                        <div class="lp-date-field">
                            <h4>Check-in</h4>
                            <button type="button" class="lp-date-box lp-date-trigger" id="openIn" data-pick="in"
                                aria-haspopup="dialog" aria-expanded="false" aria-controls="datePop">
                                <i class="bi bi-calendar3"></i><span id="labelIn">Select a date</span><i
                                    class="bi bi-chevron-down lp-date-caret"></i>
                            </button>
                        </div>
                        <div class="lp-date-field" id="labelOutWrap">
                            <h4>Check-out</h4>
                            <button type="button" class="lp-date-box lp-date-trigger" id="openOut" data-pick="out"
                                aria-haspopup="dialog" aria-expanded="false" aria-controls="datePop">
                                <i class="bi bi-calendar3"></i><span id="labelOut">Select a date</span><i
                                    class="bi bi-chevron-down lp-date-caret"></i>
                            </button>
                            <p class="lp-date-notice" id="outNotice" role="alert" hidden><i
                                    class="bi bi-exclamation-circle-fill"></i> Choose your check-in date first.</p>
                        </div>
                        <div class="lp-hour-fields" id="hourBox" hidden>
                            <div class="lp-date-field">
                                <h4><label for="hourStart">Check-in time</label></h4>
                                <select id="hourStart" class="lp-date-select" data-default="14:00"></select>
                            </div>
                            <div class="lp-date-field">
                                <h4><label for="hourEnd">Check-out time</label></h4>
                                <select id="hourEnd" class="lp-date-select"></select>
                                <input id="hourCount" type="hidden" value="1">
                            </div>
                        </div>
                        <div class="lp-date-field" id="stayLengthWrap">
                            <h4 id="stayLengthLabel">Number of night(s)</h4>
                            <p class="lp-date-count" id="stayLength">—</p>
                        </div>
                        <select id="guestCount" hidden aria-hidden="true" tabindex="-1">
                            @for($n = 1; $n <= 30; $n++)
                                <option value="{{ $n }}" @selected($n === 2)>{{ $n }}</option>
                            @endfor
                        </select>
                    </div>

                    <div class="lp-date-pop" id="datePop" role="dialog" aria-label="Choose dates" hidden>
                        <div class="lp-date-pop-head">
                            <strong id="datePopTitle">Choose your check-in date</strong>
                            <button type="button" class="lp-date-pop-close" id="datePopClose" aria-label="Close calendar"><i
                                    class="bi bi-x-lg"></i></button>
                        </div>
                        <div class="lp-cal">
                            <div class="lp-cal-head"><button type="button" id="calPrev" aria-label="Previous month"><i
                                        class="bi bi-chevron-left"></i></button><strong id="calTitleA"></strong><button
                                    type="button" id="calNext" aria-label="Next month"><i
                                        class="bi bi-chevron-right"></i></button></div>
                            <div class="lp-cal-grid" id="calA"></div>
                        </div>
                        <div class="lp-cal-alert" id="calAlert" role="alert" hidden>
                            <i class="bi bi-lock-fill"></i>
                            <div><strong>Full resort booked</strong><span id="calAlertText"></span></div>
                        </div>
                        <div class="lp-date-pop-foot">
                            <span class="lp-date-legend"><i class="is-closed"></i> <span id="legendClosed">Fully
                                    booked</span></span>
                            <span class="lp-date-legend" id="legendResort" hidden><i class="is-resort"></i> Full resort
                                booked</span>
                            <span class="lp-date-legend"><i class="is-picked"></i> Your dates</span>
                            <button type="button" class="lp-date-pop-clear" id="datePopClear">Clear dates</button>
                        </div>
                    </div>
                </div>
                @php
                    $policyCheckIn = \Carbon\Carbon::createFromFormat('H:i', \App\Support\BookingRules::checkInTime())->format('g:i A');
                    $policyCheckOut = \Carbon\Carbon::createFromFormat('H:i', \App\Support\BookingRules::checkOutTime())->format('g:i A');
                    $policyOpen = \Carbon\Carbon::createFromFormat('H:i', \App\Support\BookingRules::openingTime())->format('g:i A');
                    $policyClose = \Carbon\Carbon::createFromFormat('H:i', \App\Support\BookingRules::closingTime())->format('g:i A');
                    $policyEarliest = now()->addDay()->format('m/d/Y');
                    $policyLatest = \App\Support\BookingRules::maxBookingDateDisplay();
                    $policyAccess = trim(\App\Support\BookingRules::accessInstructions());
                @endphp
                <div class="lp-cal-bar">
                    <span id="calBarTimes"><strong>Check-in:</strong> {{ $policyCheckIn }} &nbsp;|&nbsp;
                        <strong>Check-out:</strong> {{ $policyCheckOut }}</span>
                    <em id="calBarNote">* Online reservations start tomorrow ({{ $policyEarliest }}). Gray dates are
                        unavailable.</em>
                </div>
                <div
                    style="margin:10px 0 0;padding:12px 14px;border:1px solid #dbeafe;border-radius:12px;background:#f8fbff;font-size:12.5px;color:#334155;line-height:1.5;">
                    <div style="font-weight:700;color:#0f172a;margin-bottom:4px;display:flex;align-items:center;gap:6px;">
                        <i class="bi bi-info-circle-fill" style="color:#0284c7;"></i>
                        <span>Booking &amp; Arrival Policy</span>
                    </div>
                    <ul style="margin:0;padding-left:18px;display:grid;gap:3px;">
                        <li><strong>Advance booking:</strong> Online reservations can be booked from <strong>tomorrow
                                ({{ $policyEarliest }})</strong> up to <strong>1 year in advance
                                ({{ $policyLatest }})</strong>.</li>
                        <li><strong>Arrival &amp; check-in time:</strong> Standard check-in starts at
                            <strong>{{ $policyCheckIn }}</strong> and check-out is by
                            <strong>{{ $policyCheckOut }}</strong>. Hourly and day-use stays are open from
                            <strong>{{ $policyOpen }} – {{ $policyClose }}</strong>.
                        </li>
                        <li><strong>At the resort:</strong> Please arrive at your scheduled check-in time and present your
                            booking reference and valid ID at the front
                            desk.{{ $policyAccess !== '' ? ' ' . $policyAccess : '' }}</li>
                    </ul>
                </div>
                <div class="lp-cal-foot">
                    <button type="button" class="lp-continue lp-needs-input" id="checkStay" aria-disabled="true"
                        data-need="Choose your check-in and check-out dates first.">Continue</button>
                </div>
            </div>

            <form class="lp-book-form" method="POST" action="{{ route('tourist.bookings.store') }}"
                enctype="multipart/form-data" id="lpBookForm" onsubmit="return prepareResortPayment(this)">
                @csrf
                <input type="hidden" name="wizard" value="1">
                <div id="bookUnitInputs"></div>
                <input type="hidden" name="booking_date" id="bookDate">
                <input type="hidden" name="check_in_date" id="bookCheckIn" disabled>
                <input type="hidden" name="check_out_date" id="bookOut">
                <input type="hidden" name="stay_type" id="bookStay" value="night">
                <input type="hidden" name="guests_count" id="bookGuests" value="2">
                <input type="hidden" name="adults" id="bookAdults" value="">
                <input type="hidden" name="children" id="bookChildren" value="">
                <input type="hidden" name="hours_count" id="bookHours" value="1">
                <input type="hidden" name="hour_start" id="bookHourStart" value="14:00">

                <div class="lp-book-main lp-pick-main" data-panel="2" hidden>
                    <div class="lp-book-head">
                        <div class="lp-label">Step 2 of 5</div>
                        <h2 id="unitsTitle">Choose your rooms and cottages</h2>
                        <p class="lp-pick-dates"><i class="bi bi-calendar3"></i> <span id="pickDates"></span> <button
                                type="button" class="lp-pick-link" id="editDates">Change dates</button></p>
                    </div>
                    <div class="lp-book-filters" id="bookFilters">
                        <div class="lp-style-pick" data-kind-pick="room">
                            <button type="button" class="lp-style-trigger" aria-expanded="false" aria-haspopup="listbox">
                                <span>Rooms</span>
                                <i class="bi bi-chevron-down" aria-hidden="true"></i>
                            </button>
                            <div class="lp-style-menu" role="listbox" hidden>
                                <button type="button" role="option" data-kind="room" data-style="all"
                                    data-label="All rooms">All rooms</button>
                                @foreach(($roomVariants ?? collect()) as $rv)
                                    <button type="button" role="option" data-kind="room" data-style="{{ $rv->slug }}"
                                        data-label="{{ $rv->label }}">{{ $rv->label }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div class="lp-style-pick" data-kind-pick="cottage">
                            <button type="button" class="lp-style-trigger" aria-expanded="false" aria-haspopup="listbox">
                                <span>Cottages</span>
                                <i class="bi bi-chevron-down" aria-hidden="true"></i>
                            </button>
                            <div class="lp-style-menu" role="listbox" hidden>
                                <button type="button" role="option" data-kind="cottage" data-style="all"
                                    data-label="All cottages">All cottages</button>
                                @foreach(($cottageVariants ?? collect()) as $cv)
                                    <button type="button" role="option" data-kind="cottage" data-style="{{ $cv->slug }}"
                                        data-label="{{ $cv->label }}">{{ $cv->label }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div class="lp-acts-pick">
                            <button type="button" class="lp-style-trigger" id="actsTab" aria-pressed="false"
                                aria-controls="activityBlock">
                                <span>Activities</span>
                                <i class="bi bi-compass" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                    <p id="stayHint" class="lp-stay-hint"></p>
                    <div id="sameDayNotice" hidden
                        style="margin:0 0 12px;padding:10px 14px;border-radius:12px;background:#fffbeb;border:1px solid #fcd34d;color:#92400e;font-size:13px;font-weight:600;display:flex;align-items:flex-start;gap:8px;">
                        <i class="bi bi-bell-fill" style="color:#d97706;margin-top:2px;"></i>
                        <span id="sameDayNoticeText"></span>
                    </div>
                    <div id="liveSameDayToast" hidden
                        style="margin:0 0 12px;padding:10px 14px;border-radius:12px;background:#eff6ff;border:1px solid #93c5fd;color:#1e40af;font-size:13px;font-weight:700;display:flex;align-items:center;justify-content:space-between;gap:8px;">
                        <span><i class="bi bi-broadcast me-1"></i><span id="liveSameDayToastText"></span></span>
                        <button type="button" onclick="this.parentElement.hidden=true"
                            style="background:none;border:0;color:#1e40af;font-weight:800;cursor:pointer;">&times;</button>
                    </div>
                        <div id="roomInlineAlert" role="alert" hidden
                            style="margin:0 0 12px;padding:10px 14px;border-radius:12px;background:#fff1f2;border:1px solid #fecdd3;color:#9f1239;font-size:13px;font-weight:700;display:flex;align-items:center;justify-content:space-between;gap:8px;">
                            <span><i class="bi bi-exclamation-octagon-fill me-1"></i><span id="roomInlineAlertText"></span></span>
                            <button type="button" onclick="this.parentElement.hidden=true" style="background:none;border:0;color:#9f1239;font-weight:800;cursor:pointer;">&times;</button>
                        </div>
                        <div id="roomList"></div>

                    <div id="activityBlock">
                        <h3 class="lp-guest-head">Add activities <small>Optional</small></h3>
                        <p class="lp-guest-note lp-pick-note">Press Add on an activity, then choose how many people join. It
                            is booked for your check-in day and the price is per person.</p>
                        <p class="lp-acts-locked" id="actsLocked" hidden><i class="bi bi-lock"></i> <span>Add at least one
                                room or cottage first, then you can add activities.</span> <button type="button"
                                class="lp-pick-link" id="actsToRooms">Choose a room or cottage</button></p>
                        <div class="lp-activity-picks" id="activityPicks">
                            @forelse(($bookableActivities ?? collect()) as $activity)
                                <article class="lp-activity-pick lp-act-card" data-activity="{{ $activity->id }}"
                                    data-title="{{ $activity->title }}" data-max="{{ $activity->max_guests ?: 30 }}"
                                    data-limit="{{ $activity->daily_limit ?: '' }}">
                                    <input type="checkbox" id="activity{{ $activity->id }}" name="activity_ids[]"
                                        value="{{ $activity->id }}" data-price="{{ (float) ($activity->price ?? 0) }}" hidden>
                                    @if($activity->imageUrl())
                                        <img src="{{ $activity->imageUrl() }}" alt="">
                                    @else
                                        <div class="lp-room-ph"><i class="bi {{ $activity->icon ?: 'bi-water' }}"></i></div>
                                    @endif
                                    <div class="lp-act-info">
                                        <h3>{{ $activity->title }}</h3>
                                        <p><i class="bi bi-clock"></i>
                                            {{ $activity->schedule ?: 'By arrangement' }}@if($activity->duration) ·
                                            {{ $activity->duration }}@endif
                                        </p>
                                        @if($activity->max_guests)
                                            <p><i class="bi bi-people"></i> Up to {{ $activity->max_guests }} people per booking</p>
                                        @endif
                                        <small class="lp-activity-left" hidden></small>
                                        <p class="lp-price">
                                            {{ $activity->price !== null ? '₱' . number_format($activity->price, 2) : 'Included' }}@if($activity->price !== null)
                                            <span>/ person</span>@endif
                                        </p>
                                        <span class="lp-activity-people">
                                            <label for="activityPeople{{ $activity->id }}">People</label>
                                            <select id="activityPeople{{ $activity->id }}"
                                                name="activity_people[{{ $activity->id }}]" disabled>
                                                <option value="1">1</option>
                                            </select>
                                        </span>
                                    </div>
                                    <div class="lp-room-actions">
                                        <button type="button" class="lp-btn lp-btn-navy" data-act-toggle aria-pressed="false"><i
                                                class="bi bi-plus-lg"></i> Add</button>
                                        <button type="button" class="lp-btn lp-btn-outline" data-act-details
                                            aria-expanded="false" aria-controls="activityMore{{ $activity->id }}"><i
                                                class="bi bi-info-circle"></i> View details</button>
                                    </div>
                                    <div class="lp-act-more" id="activityMore{{ $activity->id }}" hidden>
                                        @if($activity->description)
                                        <p>{{ $activity->description }}</p>@endif
                                        <ul>
                                            <li><i class="bi bi-clock"></i> {{ $activity->schedule ?: 'By arrangement' }}</li>
                                            @if($activity->duration)
                                            <li><i class="bi bi-hourglass-split"></i> {{ $activity->duration }}</li>@endif
                                            @if($activity->meeting_point)
                                            <li><i class="bi bi-geo-alt"></i> Meet at {{ $activity->meeting_point }}</li>@endif
                                            @if($activity->included)
                                                <li><i class="bi bi-check2-circle"></i> Included: {{ $activity->included }}</li>
                                            @endif
                                            @if($activity->what_to_bring)
                                            <li><i class="bi bi-bag"></i> Bring: {{ $activity->what_to_bring }}</li>@endif
                                            <li><i class="bi bi-calendar-event"></i> Booked for your check-in day</li>
                                        </ul>
                                        <a class="lp-pick-link" href="{{ route('public.activity', $activity) }}" target="_blank"
                                            rel="noopener">Open the full activity page <i
                                                class="bi bi-box-arrow-up-right"></i></a>
                                    </div>
                                </article>
                            @empty
                                <p class="lp-guest-note">No activities can be booked online right now.</p>
                            @endforelse
                        </div>
                    </div>

                    <div class="lp-pick-bar" id="pickBar">
                        <div class="lp-pick-sum">
                            <strong id="pickCount">Nothing selected yet</strong>
                            <span id="pickTotal">Add a room or cottage to continue.</span>
                        </div>
                        <button type="button" class="lp-continue lp-needs-input" id="pickContinue" aria-disabled="true"
                            data-need="Add at least one room or cottage first, then press Continue.">Continue</button>
                    </div>
                </div>

                <div class="lp-recap" data-panel="3" data-view="review" hidden>
                    <div class="lp-book-main">
                        <div class="lp-book-head">
                            <div class="lp-label">Step 3 of 5</div>
                            <h2>Your full total</h2>
                        </div>
                        <p class="lp-recap-dates"><i class="bi bi-calendar3"></i> <span id="reviewDates"></span></p>

                        <div id="reviewRoomsWrap">
                            <h3 class="lp-guest-head"><span id="reviewUnitsHead">Rooms</span><button type="button"
                                    class="lp-pick-link" id="editRoom">Add or change</button></h3>
                            <div class="lp-recap-list" id="reviewUnits"></div>
                        </div>

                        <div id="reviewCottagesWrap" hidden>
                            <h3 class="lp-guest-head"><span id="reviewCottagesHead">Cottages</span><button type="button"
                                    class="lp-pick-link" id="editCottage">Add or change</button></h3>
                            <div class="lp-recap-list" id="reviewCottages"></div>
                        </div>

                        <div id="reviewActivitiesWrap" hidden>
                            <h3 class="lp-guest-head">Activities / add-ons</h3>
                            <div class="lp-recap-list" id="reviewActivities"></div>
                        </div>

                        <h3 class="lp-guest-head">How many guests?</h3>
                        <div class="lp-party-pick">
                            <div class="lp-guest-box"
                                style="display:flex;flex-direction:column;gap:8px;padding:12px 14px;border:1px solid #dbe4ee;border-radius:14px;background:#fff;">
                                <div>
                                    <label for="payAdults" class="lp-field-label"
                                        style="display:block;margin:0;">Adults</label>
                                    <small style="color:#64748b;font-size:12px;">Ages 18 or above</small>
                                </div>
                                <div style="display:flex;align-items:center;gap:8px;">
                                    <button type="button" id="payAdultsMinus" aria-label="Decrease adults"
                                        style="width:36px;height:36px;border-radius:10px;border:1px solid #cbd5e1;background:#f8fafc;color:#0f172a;font-size:18px;font-weight:700;line-height:1;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;">−</button>
                                    <input type="number" id="payAdults" inputmode="numeric" min="1" max="1" value="1"
                                        style="flex:1;min-width:64px;height:36px;text-align:center;border-radius:10px;border:1px solid #cbd5e1;font-size:15px;font-weight:700;color:#0f172a;background:#fff;">
                                    <button type="button" id="payAdultsPlus" aria-label="Increase adults"
                                        style="width:36px;height:36px;border-radius:10px;border:1px solid #cbd5e1;background:#f8fafc;color:#0f172a;font-size:18px;font-weight:700;line-height:1;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;">+</button>
                                </div>
                            </div>
                            <div class="lp-guest-box"
                                style="display:flex;flex-direction:column;gap:8px;padding:12px 14px;border:1px solid #dbe4ee;border-radius:14px;background:#fff;">
                                <div>
                                    <label for="payChildren" class="lp-field-label"
                                        style="display:block;margin:0;">Children</label>
                                    <small style="color:#64748b;font-size:12px;">Ages 0–17 · Free for ages
                                        {{ \App\Support\BookingRules::childFreeMaxAge() }} &amp; below</small>
                                </div>
                                <div style="display:flex;align-items:center;gap:8px;">
                                    <button type="button" id="payChildrenMinus" aria-label="Decrease children"
                                        style="width:36px;height:36px;border-radius:10px;border:1px solid #cbd5e1;background:#f8fafc;color:#0f172a;font-size:18px;font-weight:700;line-height:1;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;">−</button>
                                    <input type="number" id="payChildren" inputmode="numeric" min="0" max="0" value="0"
                                        style="flex:1;min-width:64px;height:36px;text-align:center;border-radius:10px;border:1px solid #cbd5e1;font-size:15px;font-weight:700;color:#0f172a;background:#fff;">
                                    <button type="button" id="payChildrenPlus" aria-label="Increase children"
                                        style="width:36px;height:36px;border-radius:10px;border:1px solid #cbd5e1;background:#f8fafc;color:#0f172a;font-size:18px;font-weight:700;line-height:1;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;">+</button>
                                </div>
                            </div>
                        </div>
                        <p class="lp-guest-note" id="partyHint"></p>
                        <div id="extraGuestRuleBanner" hidden
                            style="margin:8px 0 4px;padding:10px 13px;border-radius:11px;border:1px solid #bae6fd;background:#f0f9ff;color:#0c4a6e;font-size:12.5px;line-height:1.45;">
                            <i class="bi bi-people-fill" style="color:#0284c7;margin-right:5px;"></i>
                            <span id="extraGuestRuleBannerText"></span>
                        </div>

                        @include('partials.guest-manifest-fields')

                        @if(isset($activeDiscounts) && $activeDiscounts->isNotEmpty())
                            <div id="bookDiscountBox"
                                style="margin:14px 0;padding:14px 16px;border-radius:14px;border:1px solid #dbe4ee;background:#f8fafc;">
                                <label for="bookDiscountSelect"
                                    style="display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:13px;font-weight:700;color:#0f172a;margin-bottom:8px;">
                                    <span><i class="bi bi-tag-fill" style="color:#0284c7;margin-right:5px;"></i>Apply Discount
                                        (Optional)</span>
                                    <span id="bookDiscountStatusBadge"
                                        style="display:none;font-size:11px;font-weight:700;padding:2px 9px;border-radius:999px;"></span>
                                </label>
                                <select name="discount_id" id="bookDiscountSelect" class="lp-date-select" style="width:100%;">
                                    <option value="">No discount</option>
                                    @foreach($activeDiscounts as $disc)
                                        <option value="{{ $disc->id }}" data-type="{{ $disc->type }}"
                                            data-value="{{ (float) $disc->value }}" data-min="{{ (float) $disc->min_amount }}"
                                            data-applies-to="{{ $disc->applies_to }}" data-scope="{{ $disc->effectiveScope() }}"
                                            data-max-units="{{ $disc->maxUnitsPerId() }}"
                                            data-max-cap="{{ (float) ($disc->max_discount_amount ?? 0) }}"
                                            data-cottage-proportional="{{ $disc->cottage_proportional ? '1' : '0' }}"
                                            data-requires-id="{{ $disc->requires_id ? '1' : '0' }}"
                                            data-required-id-label="{{ $disc->requiredIdSummary() ?? '' }}"
                                            data-code="{{ $disc->code ?? '' }}" data-desc="{{ $disc->description ?? '' }}"
                                            data-label="{{ $disc->name }} ({{ $disc->formattedValue() }})" @selected((string) old('discount_id') === (string) $disc->id)>
                                            {{ $disc->name }} —
                                            {{ $disc->formattedValue() }}{{ $disc->code ? ' (Promo code required)' : '' }}{{ $disc->requires_id ? ' · ' . ($disc->requiredIdSummary() ?: 'Valid ID') . ' required' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                                <p id="bookDiscountDesc"
                                    style="display:none;margin:8px 0 0;font-size:12px;color:#475569;line-height:1.45;"></p>

                                {{-- Promo code verification panel (only when selected discount has a promo code) --}}
                                <div id="bookDiscountCodeWrap" hidden
                                    style="margin-top:10px;padding:12px;border-radius:10px;border:1px solid #cbd5e1;background:#fff;">
                                    <label for="bookDiscountCodeInput"
                                        style="display:block;font-size:12px;font-weight:700;color:#334155;margin-bottom:5px;">
                                        Promo Code <span class="req-star">*</span>
                                    </label>
                                    <input type="text" name="discount_code" id="bookDiscountCodeInput"
                                        value="{{ old('discount_code') }}" placeholder="Enter promo code" maxlength="40"
                                        style="width:100%;padding:8px 11px;border-radius:8px;border:1px solid #cbd5e1;font-size:13px;text-transform:uppercase;font-weight:600;">
                                    <small id="bookDiscountCodeHint"
                                        style="display:block;margin-top:5px;font-size:11.5px;color:#64748b;">Enter the promo
                                        code to activate this discount.</small>
                                </div>

                                {{-- ID Verification & Proof Upload panel (for Senior Citizen, PWD, Student, Birthday,
                                Corporate, etc.) --}}
                                <div id="bookDiscountProofWrap" hidden
                                    style="margin-top:10px;padding:12px 14px;border-radius:12px;border:1px solid #bae6fd;background:#fff;">
                                    <div
                                        style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;font-size:12px;font-weight:700;color:#0369a1;margin-bottom:10px;">
                                        <span><i class="bi bi-person-vcard-fill"></i> <span id="bookDiscountIdHeading">Valid
                                                ID</span> Verification Required</span>
                                        <span id="bookDiscountScopeBadge"
                                            style="font-size:11px;font-weight:600;background:#e0f2fe;color:#0369a1;padding:2px 8px;border-radius:999px;"></span>
                                    </div>
                                    <div id="bookDiscountEligibleWrap"
                                        style="margin-bottom:10px;padding:9px 11px;border-radius:9px;background:#f8fafc;border:1px solid #e2e8f0;">
                                        <label for="bookDiscountEligibleGuests"
                                            style="display:block;font-size:11.5px;font-weight:700;color:#334155;margin-bottom:4px;">
                                            Number of Eligible Guests with Valid ID
                                        </label>
                                        <select name="eligible_discount_guests" id="bookDiscountEligibleGuests"
                                            style="width:100%;max-width:220px;padding:6px 10px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;background:#fff;">
                                            <option value="1">1 eligible guest (1 ID)</option>
                                        </select>
                                        <small id="bookDiscountScopeHelp"
                                            style="display:block;margin-top:4px;font-size:11px;color:#475569;"></small>
                                    </div>
                                    <div
                                        style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin-bottom:10px;">
                                        <div>
                                            <label for="bookDiscountHolderName"
                                                style="display:block;font-size:11.5px;font-weight:600;color:#334155;margin-bottom:4px;">
                                                ID Holder Full Name <span class="req-star">*</span>
                                            </label>
                                            <input type="text" name="discount_holder_name" id="bookDiscountHolderName"
                                                value="{{ old('discount_holder_name') }}" placeholder="Full name printed on ID"
                                                maxlength="120"
                                                style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #cbd5e1;font-size:13px;">
                                        </div>
                                        <div>
                                            <label for="bookDiscountIdNumber"
                                                style="display:block;font-size:11.5px;font-weight:600;color:#334155;margin-bottom:4px;">
                                                ID Number <span class="req-star">*</span>
                                            </label>
                                            <input type="text" name="discount_id_number" id="bookDiscountIdNumber"
                                                value="{{ old('discount_id_number') }}" placeholder="ID number" maxlength="80"
                                                style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #cbd5e1;font-size:13px;">
                                        </div>
                                    </div>
                                    <div>
                                        <label for="bookDiscountProofImage"
                                            style="display:block;font-size:11.5px;font-weight:600;color:#334155;margin-bottom:4px;">
                                            Upload <span id="bookDiscountIdUploadLabel">Valid ID</span> Photo <span
                                                class="req-star">*</span>
                                            <span style="font-weight:400;color:#64748b;">(JPG, PNG, or WebP · max 5 MB)</span>
                                        </label>
                                        <input type="file" name="discount_proof_image" id="bookDiscountProofImage"
                                            accept="image/jpeg,image/png,image/webp"
                                            style="width:100%;padding:7px 10px;border-radius:8px;border:1px dashed #94a3b8;background:#f8fafc;font-size:12.5px;">
                                        <div id="bookDiscountProofPreview" hidden
                                            style="margin-top:8px;display:flex;align-items:center;gap:10px;padding:8px;border-radius:8px;border:1px solid #e2e8f0;background:#f8fafc;">
                                            <img id="bookDiscountProofImg"
                                                src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7"
                                                alt="ID proof preview"
                                                style="width:52px;height:52px;object-fit:cover;border-radius:6px;border:1px solid #cbd5e1;">
                                            <div style="flex:1;min-width:0;">
                                                <div id="bookDiscountProofName"
                                                    style="font-size:12px;font-weight:600;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                                                </div>
                                                <div style="font-size:11px;color:#059669;font-weight:600;"><i
                                                        class="bi bi-check-circle-fill"></i> ID photo ready for verification
                                                </div>
                                            </div>
                                            <button type="button" id="bookDiscountProofClear"
                                                style="border:0;background:#fee2e2;color:#b91c1c;border-radius:6px;padding:4px 8px;font-size:11.5px;font-weight:700;cursor:pointer;">Remove</button>
                                        </div>
                                    </div>
                                    <div id="bookDiscountExtraIdsWrap"
                                        style="margin-top:10px;display:flex;flex-direction:column;gap:8px;"></div>
                                    <div id="bookMixedClaimsSection"
                                        style="margin-top:10px;padding-top:10px;border-top:1px dashed #cbd5e1;">
                                        <div
                                            style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
                                            <span style="font-size:11.5px;font-weight:700;color:#334155;">
                                                Have another guest with a different discount? <span
                                                    style="font-weight:500;color:#64748b;">(e.g., Senior + Student)</span>
                                            </span>
                                            <button type="button" id="bookAddMixedClaimBtn"
                                                style="border:1px solid #0284c7;background:#f0f9ff;color:#0369a1;border-radius:8px;padding:4px 10px;font-size:11.5px;font-weight:700;cursor:pointer;">
                                                + Add Another Guest Discount
                                            </button>
                                        </div>
                                        <div id="bookMixedClaimsList" style="display:flex;flex-direction:column;gap:8px;"></div>
                                    </div>
                                    <small style="display:block;margin-top:7px;font-size:11px;color:#64748b;">
                                        Complete all ID details above to apply the discount. Please also bring your original
                                        valid ID upon check-in.
                                    </small>
                                    <small style="display:block;margin-top:4px;font-size:10.5px;color:#0369a1;line-height:1.4;">
                                        <i class="bi bi-shield-lock-fill"></i>
                                        {{ \App\Support\ResortPolicy::idPrivacyNotice() }}
                                    </small>
                                </div>

                                <div id="bookDiscountError" hidden role="alert"
                                    style="margin-top:8px;padding:8px 11px;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:12px;font-weight:600;">
                                </div>
                            </div>
                        @endif

                        @php
                            $bookingTax = app(\App\Services\Tax\TaxConfigurationService::class)->current();
                            $bookingTaxActive = $bookingTax->chargesGuestVat();
                            $bookingTaxRate = (float) ($bookingTax->vat_rate ?? 12);
                            $bookingTaxRateLabel = rtrim(rtrim(number_format($bookingTaxRate, 2), '0'), '.');
                            $bookingTaxExclusive = $bookingTax->pricing_method === \App\Models\TaxConfiguration::METHOD_EXCLUSIVE;
                            $bookingTaxDivisor = number_format(1 + ($bookingTaxRate / 100), 2);
                            $reviewDownPct = \App\Support\BookingRules::downPaymentEnabled() ? \App\Support\BookingRules::downPaymentPercent() : 0;
                        @endphp
                        <div class="lp-recap-total">
                            <div><span id="reviewBaseLabel">Rooms and cottages</span><strong id="reviewBase">₱0.00</strong>
                            </div>
                            <div id="reviewExtrasRow" hidden><span>Activities / add-ons</span><strong
                                    id="reviewExtras">₱0.00</strong></div>
                            <div id="reviewDiscountRow" hidden><span id="reviewDiscountLabel">Discount</span><strong
                                    id="reviewDiscount" style="color:#059669;">-₱0.00</strong></div>
                            @if($bookingTaxActive)
                                <div id="reviewTaxableRow"><span>VATable sales</span><strong id="reviewTaxable">₱0.00</strong>
                                </div>
                                <div id="reviewVatRow"><span>{{ $bookingTax->tax_name ?: 'VAT' }}
                                        ({{ $bookingTaxRateLabel }}% of VATable
                                        sales){{ $bookingTaxExclusive ? '' : ' · included' }}</span><strong
                                        id="reviewVat">₱0.00</strong></div>
                            @endif
                            <div class="lp-recap-grand"><span>Full total</span><strong id="reviewTotal">₱0.00</strong></div>
                        </div>

                        <h3 class="lp-guest-head"><label for="bookNote">Special Request</label></h3>
                        <textarea id="bookNote" name="special_requests" maxlength="900"
                            placeholder="Special requests (optional)">{{ old('special_requests') }}</textarea>
                        <p class="lp-guest-note">Special requests depend on availability and are not guaranteed.</p>

                        <div class="lp-recap-actions">
                            <button type="button" class="lp-btn lp-btn-outline" id="reviewBack"><i
                                    class="bi bi-arrow-left"></i> Back</button>
                            <button type="button" class="lp-continue" id="reviewContinue">Continue to payment</button>
                        </div>
                    </div>
                </div>

                <div class="lp-book-main lp-guest-main lp-pay-step" data-panel="4" data-view="pay" hidden>
                    <div class="lp-book-head">
                        <div class="lp-label">Step 4 of 5</div>
                        <h2>Payment</h2>
                    </div>
                    <p class="lp-ex-lead">Total to pay: <strong class="js-stay-total" id="payTotal"
                            data-base="0">₱0.00</strong>. Choose how you will pay, then book.</p>
                    <span id="payBase" hidden>₱0.00</span>
                    <span id="payExtras" hidden>₱0.00</span>
                    <span id="payBaseLabel" hidden>Room charges</span>
                    <span id="payExtrasRow" hidden></span>
                    <ul class="lp-pay-items" id="payItems" hidden></ul>
                    <p class="lp-guest-note" id="payParty" hidden></p>

                    @include('partials.guest-payment-fields', ['chooseMethod' => true, 'methodList' => true])

                    <div class="lp-recap-actions lp-ex-actions">
                        <button type="button" class="lp-btn lp-btn-outline" id="payBack"><i class="bi bi-arrow-left"></i>
                            Back</button>
                        @if($guestReady)
                            <button type="submit" class="lp-btn lp-btn-sand lp-continue" id="bookNowBtn">Continue <i
                                    class="bi bi-arrow-right"></i></button>
                        @else
                            <button type="button" class="lp-btn lp-btn-sand lp-continue" id="loginToBook">Log in to
                                book</button>
                        @endif
                    </div>
                </div>
            </form>

            <div data-panel="5" hidden>
                <div class="lp-confirm lp-book-main">
                    <i class="bi bi-check-circle"></i>
                    <h2>Reservation received</h2>
                    <p class="lp-ref" id="doneRef">{{ $doneRef }}</p>
                    <p id="doneNote" style="color:#475569;max-width:520px;margin:12px auto 8px;">The resort desk can see
                        this booking. Keep the reference for check-in.</p>
                    @include('partials.confirm-receipt', ['doneBookings' => $doneBookings ?? []])
                    <div class="lp-confirm-actions">
                        <a class="lp-btn lp-btn-sand" href="{{ route('tourist.bookings') }}">My bookings</a>
                        <a class="lp-btn lp-btn-outline" href="{{ url('/') }}">Back to home</a>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection

@push('scripts')
    <script>
        (function () {
            const UNITS = @json($bookingUnits);
            const EXCLUSIVE_BUSY = @json($exclusiveBusy ?? []);
            const FULL_RESORT = @json($fullResortDays ?? []);
            let CHECK_IN_TIME = @json(\App\Support\BookingRules::checkInTime());
            let CHECK_OUT_TIME = @json($checkOutTime ?? \App\Support\BookingRules::checkOutTime());
            let MIN_NIGHTS = Math.max(1, Number(@json(\App\Support\BookingRules::minNights())));
            let HOURLY_STAYS_ENABLED = @json(\App\Support\BookingRules::hourlyStaysEnabled());
            const AVAILABILITY_URL = @json(route('public.booking.availability'));
            const RESUME = @json($resumeUrl);
            const DONE = @json($doneRef);
            const STORE_URL = @json(route('tourist.bookings.store'));
            const EXCLUSIVE_URL = @json(route('tourist.bookings.special-resort'));
            const EXCLUSIVE_NIGHT = @json((float) ($exclusiveNightlyRate ?? 0));
            const EXCLUSIVE_TITLE = @json($exclusiveTitle ?? 'Exclusive full resort');
            const EXCLUSIVE_INFO = @json($exclusiveInformation ?? '');
            let VISITOR_CAP = @json((int) ($visitorCap ?? 100));
            const text = (value) => String(value).replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
            const params = new URLSearchParams(location.search);
            const PARTY_FROM_SEARCH = params.has('adults') || params.has('children');
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            const earliestDate = new Date(today.getFullYear(), today.getMonth(), today.getDate() + 1);
            const earliestIso = earliestDate.getFullYear() + '-' + String(earliestDate.getMonth() + 1).padStart(2, '0') + '-' + String(earliestDate.getDate()).padStart(2, '0');
            const maxDate = new Date(today.getFullYear() + 1, today.getMonth(), today.getDate());
            const maxIso = maxDate.getFullYear() + '-' + String(maxDate.getMonth() + 1).padStart(2, '0') + '-' + String(maxDate.getDate()).padStart(2, '0');
            const state = { cursor: new Date(today.getFullYear(), today.getMonth(), 1), inn: null, out: null, stay: 'night', unit: params.get('unit') || '', pinned: false, kind: 'room', kindPicked: false, roomStyle: 'all', cottageStyle: 'all', party: '', adults: Number(params.get('adults') || 0), children: Number(params.get('children') || 0), rooms: Math.max(1, Number(params.get('rooms') || 1)), picked: [], pendingActs: [], view: 'review' };
            let dateTarget = 'in';
            const $ = (id) => document.getElementById(id);
            const NIGHT_BAR = $('calBarTimes').innerHTML;
            const toMinutes = (value) => {
                const [h, m] = String(value || '00:00').split(':').map(Number);
                return (h || 0) * 60 + (m || 0);
            };
            const clock = (total) => {
                const hh = Math.floor(total / 60) % 24;
                return ((hh % 12) || 12) + ':' + String(total % 60).padStart(2, '0') + ' ' + (hh < 12 ? 'AM' : 'PM');
            };
            const hhmm = (total) => String(Math.floor(total / 60)).padStart(2, '0') + ':' + String(total % 60).padStart(2, '0');
            const HOURS_URL = @js(route('public.booking.hours', [], false));
            let OPENING_MINUTES = toMinutes(@json(\App\Support\BookingRules::openingTime()));
            let CLOSING_MINUTES = toMinutes(@json(\App\Support\BookingRules::closingTime()));
            let CLOSING_LABEL = clock(CLOSING_MINUTES);
            function timeRange() {
                return {
                    first: Math.min(6 * 60, Math.floor(OPENING_MINUTES / 60) * 60),
                    last: Math.max(22 * 60, Math.ceil(CLOSING_MINUTES / 60) * 60),
                };
            }
            function hourlyTimes() {
                const hours = Math.max(1, Math.min(12, Number($('hourCount').value || 1)));
                const begin = toMinutes($('hourStart').value);
                return { hours, start: clock(begin), end: clock(begin + hours * 60) };
            }
            function fillHourStart(preferred) {
                const select = $('hourStart');
                const wanted = toMinutes(preferred || select.value || select.dataset.default || '14:00');
                const { first, last } = timeRange();
                const allowed = (time) => time >= OPENING_MINUTES && time + 60 <= CLOSING_MINUTES;
                let pick = null;
                for (let time = first; time <= last - 60; time += 60) {
                    if (allowed(time) && (pick === null || time <= wanted)) pick = time;
                }
                select.innerHTML = '';
                for (let time = first; time <= last - 60; time += 60) {
                    const option = new Option(clock(time), hhmm(time), false, time === pick);
                    option.disabled = !allowed(time);
                    if (option.disabled) option.title = time < OPENING_MINUTES ? 'Before opening time, ' + clock(OPENING_MINUTES) : 'Too close to closing time, ' + CLOSING_LABEL;
                    select.add(option);
                }
                fillHourEnd();
            }
            function fillHourEnd() {
                const begin = toMinutes($('hourStart').value);
                const most = Math.max(1, Math.min(12, Math.floor((CLOSING_MINUTES - begin) / 60)));
                const hours = Math.max(1, Math.min(most, Number($('hourCount').value || 1)));
                const select = $('hourEnd');
                const { first, last } = timeRange();
                select.innerHTML = '';
                for (let time = first + 60; time <= last; time += 60) {
                    const n = (time - begin) / 60;
                    const open = n >= 1 && n <= most && begin + 60 <= CLOSING_MINUTES;
                    const option = new Option(clock(time), open ? String(n) : '', false, open && n === hours);
                    option.disabled = !open;
                    if (!open) option.title = time > CLOSING_MINUTES ? 'After closing time, ' + CLOSING_LABEL : 'Pick a time after check-in';
                    select.add(option);
                }
                $('hourCount').value = String(hours);
            }
            async function refreshHours() {
                try {
                    const response = await fetch(HOURS_URL, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                    if (!response.ok) return;
                    const hours = await response.json();
                    const opening = toMinutes(hours.opening);
                    const closing = toMinutes(hours.closing);
                    if (opening === OPENING_MINUTES && closing === CLOSING_MINUTES) return;
                    OPENING_MINUTES = opening;
                    CLOSING_MINUTES = closing;
                    CLOSING_LABEL = clock(closing);
                    fillHourStart();
                    paint();
                } catch (error) { }
            }
            fillHourStart();
            setInterval(refreshHours, 30000);
            document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshHours(); });
            const iso = (d) => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            const parse = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
            const pretty = (s) => {
                if (!s) return 'Select a date';
                const d = parse(s);
                return String(d.getMonth() + 1).padStart(2, '0') + '/' + String(d.getDate()).padStart(2, '0') + '/' + d.getFullYear();
            };
            const peso = (n) => '₱' + Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const nightsBetween = (a, b) => Math.round((parse(b) - parse(a)) / 86400000);

            function overlaps(unit, start, end) {
                return (unit.ranges || []).some((r) => r.check_in < end && r.check_out > start);
            }
            function partyCaps(unit) {
                const adults = Number(unit.adults || unit.occupancy || 1);
                const children = Number(unit.children || 0);
                const extraLabel = unit.extraRuleLabel ? (' · ' + unit.extraRuleLabel) : '';
                if (unit.kind === 'cottage') {
                    const guests = Math.max(adults + children, Number(unit.occupancy || 0));
                    return 'Up to ' + guests + (guests === 1 ? ' guest' : ' guests') + extraLabel;
                }
                return 'Up to ' + adults + (adults === 1 ? ' adult' : ' adults')
                    + (children > 0 ? ' · ' + children + (children === 1 ? ' child' : ' children') : '')
                    + extraLabel;
            }
            function lockedUnit() {
                if (!state.pinned || !state.unit) return null;
                return UNITS.find((unit) => String(unit.id) === String(state.unit)) || null;
            }
            function paintPinned() {
                const unit = lockedUnit();
                const box = $('pinnedStay');
                const select = $('guestCount');
                if (!unit) {
                    box.hidden = true;
                    Array.from(select.options).forEach((opt) => { opt.hidden = false; opt.disabled = false; });
                    $('checkStay').textContent = 'Continue';
                    return;
                }
                box.hidden = false;
                $('pinnedName').textContent = unit.name;
                $('pinnedMeta').textContent = unit.variant + ' ' + unit.type + ' · ' + partyCaps(unit).toLowerCase() + '. Choose your dates, then payment.';
                const unitMaxTotal = Number(unit.totalOccupancy || unit.occupancy || 1);
                Array.from(select.options).forEach((opt) => {
                    const over = Number(opt.value) > unitMaxTotal;
                    opt.hidden = over;
                    opt.disabled = over;
                });
                if (Number(select.value) > unitMaxTotal) select.value = String(unitMaxTotal);
                $('checkStay').textContent = 'Continue';
            }
            function exclusiveClash(start, end) {
                return EXCLUSIVE_BUSY.some((r) => r.check_in < end && r.check_out > start);
            }
            const fullResortOn = (key) => FULL_RESORT.find((r) => r.check_in <= key && key < r.check_out) || null;
            const fullResortIn = (start, end) => FULL_RESORT.find((r) => r.check_in < end && r.check_out > start) || null;
            function fullResortMessage(range) {
                return 'Someone booked the whole resort for a private event from ' + pretty(range.check_in) + ' to ' + pretty(range.check_out)
                    + '. No room, cottage, or hourly stay can be booked on this day. Please choose another date.';
            }
            let alertPinned = false;
            function showResortAlert(range, pin) {
                $('calAlertText').textContent = fullResortMessage(range);
                $('calAlert').hidden = false;
                if (pin) alertPinned = true;
            }
            function hideResortAlert(force) {
                if (force) alertPinned = false;
                if (!alertPinned) $('calAlert').hidden = true;
            }
            function morningTaken(unit, day) {
                const begin = toMinutes($('hourStart').value);
                return (unit.ranges || []).some((r) => !r.hourly && r.check_out === day && begin < toMinutes(CHECK_OUT_TIME));
            }
            function nightClosed(date) {
                const start = iso(date);
                const endDate = new Date(date); endDate.setDate(endDate.getDate() + 1);
                const end = iso(endDate);
                if (state.kind === 'exclusive') return exclusiveClash(start, end);
                const pinned = lockedUnit();
                if (pinned) return overlaps(pinned, start, end);
                return UNITS.length > 0 && UNITS.every((unit) => overlaps(unit, start, end));
            }
            function show(step, view) {
                if (view) state.view = view;
                document.querySelectorAll('[data-panel]').forEach((panel) => {
                    panel.hidden = String(panel.dataset.panel) !== String(step) || (!!panel.dataset.view && panel.dataset.view !== state.view);
                });
                document.querySelectorAll('.lp-step').forEach((btn) => {
                    const n = Number(btn.dataset.goto);
                    btn.classList.toggle('is-on', n === step);
                    btn.classList.toggle('is-done', n < step);
                });
                paintModes();
                if (step > 1) {
                    const top = $('lpSteps').getBoundingClientRect().top;
                    if (top < 70) window.scrollBy({ top: top - 96, behavior: 'smooth' });
                }
            }
            const STEP_FLOWS = {
                night: [['bi-calendar3', 'Check-in & Check-out Date'], ['bi-house-door', 'Select Room / Cottage'], ['bi-receipt', 'Full Total'], ['bi-wallet2', 'Payment'], ['bi-check-lg', 'Booking Confirmation']],
                hour: [['bi-clock', 'Date & Check-in Time'], ['bi-door-open', 'Select Room'], ['bi-receipt', 'Full Total'], ['bi-wallet2', 'Payment'], ['bi-check-lg', 'Booking Confirmation']],
                exclusive: [['bi-calendar3', 'Check-in & Check-out Date'], ['bi-stars', 'Event Information'], ['bi-receipt', 'Full Total'], ['bi-wallet2', 'Payment'], ['bi-check-lg', 'Booking Confirmation']],
            };
            function paintSteps() {
                const flow = state.kind === 'exclusive' ? 'exclusive' : (state.stay === 'hour' ? 'hour' : 'night');
                const bar = $('lpSteps');
                if (bar.dataset.flow === flow) return;
                const swap = !!bar.dataset.flow;
                bar.dataset.flow = flow;
                const steps = STEP_FLOWS[flow];
                bar.querySelectorAll('.lp-step').forEach((btn, i) => {
                    const row = steps[i];
                    btn.hidden = !row;
                    if (!row) return;
                    const [icon, label] = row;
                    btn.querySelector('i').className = 'bi ' + icon;
                    btn.querySelector('span').textContent = label;
                });
                if (swap) {
                    bar.classList.remove('is-swapping');
                    void bar.offsetWidth;
                    bar.classList.add('is-swapping');
                }
            }
            function paintModes() {
                const exclusive = state.kind === 'exclusive';
                $('exclusiveStart').classList.toggle('is-on', exclusive);
                $('exclusiveHint').hidden = !exclusive;
                const pinnedUnit = lockedUnit();
                const nightsOnly = !HOURLY_STAYS_ENABLED || !!(pinnedUnit && pinnedUnit.hourly === false);
                const hourButton = $('stayToggle').querySelector('[data-stay="hour"]');
                if (hourButton) {
                    hourButton.hidden = nightsOnly;
                    hourButton.title = state.kind === 'cottage' ? 'Cottages are booked by the day only.' : '';
                }
                if (nightsOnly && state.stay === 'hour') {
                    state.stay = 'night';
                    state.out = null;
                }
                $('stayToggle').querySelectorAll('button').forEach((item) => {
                    item.classList.toggle('is-on', !exclusive && item.dataset.stay === state.stay);
                    if (item.dataset.stay === 'night') {
                        item.textContent = state.kind === 'cottage' ? 'Per day' : 'Per night';
                    }
                });
                paintSteps();
            }
            function paint() {
                $('labelIn').textContent = pretty(state.inn);
                $('labelOut').textContent = state.stay === 'hour' ? 'Same day' : pretty(state.out);
                const popOpen = !$('datePop').hidden;
                [['openIn', 'in'], ['openOut', 'out']].forEach(([id, target]) => {
                    const on = popOpen && dateTarget === target;
                    $(id).classList.toggle('is-open', on);
                    $(id).classList.toggle('is-empty', target === 'in' ? !state.inn : !state.out);
                    $(id).setAttribute('aria-expanded', on ? 'true' : 'false');
                });
                const hourly = state.stay === 'hour';
                $('hourBox').hidden = !hourly;
                $('labelOutWrap').hidden = hourly;
                $('stayLengthWrap').hidden = hourly;
                $('dateFields').classList.toggle('is-hourly', hourly);
                $('legendClosed').textContent = state.kind === 'exclusive' ? 'Already booked' : 'Fully booked';
                $('legendResort').hidden = FULL_RESORT.length === 0;
                if (hourly) {
                    const times = hourlyTimes();
                    $('calBarTimes').innerHTML = '<strong>Check-in:</strong> ' + times.start + ' &nbsp;|&nbsp; <strong>Check-out:</strong> ' + times.end
                        + ' &nbsp;|&nbsp; ' + times.hours + (times.hours === 1 ? ' hour' : ' hours');
                    $('calBarNote').textContent = '* Hourly stays are same-day and must end by closing time, ' + CLOSING_LABEL + '.';
                } else {
                    $('stayLengthLabel').textContent = 'Number of night(s)';
                    $('stayLength').textContent = state.inn && state.out ? nightsBetween(state.inn, state.out) + ' night(s)' : '—';
                    $('calBarTimes').innerHTML = '<strong>Check-in:</strong> ' + CHECK_IN_LABEL + ' &nbsp;|&nbsp; <strong>Check-out:</strong> ' + CHECK_OUT_LABEL + (MIN_NIGHTS > 1 ? ' &nbsp;|&nbsp; <strong>Min stay:</strong> ' + MIN_NIGHTS + ' nights' : '');
                    $('calBarNote').textContent = state.kind === 'exclusive'
                        ? '* Gray dates already have a booking, so the full resort cannot be reserved then.'
                        : (MIN_NIGHTS > 1
                            ? '* Minimum overnight stay is ' + MIN_NIGHTS + ' nights. Gray dates are already fully booked.'
                            : '* Gray dates are already fully booked. Prices are shown on the next step.');
                }
                draw($('calA'), $('calTitleA'), state.cursor);
                $('calPrev').disabled = state.cursor <= new Date(today.getFullYear(), today.getMonth(), 1);
                $('calNext').disabled = state.cursor >= new Date(maxDate.getFullYear(), maxDate.getMonth(), 1);
                paintDateContinue();
            }
            function datesMissing() {
                const nightly = state.stay === 'night' || state.kind === 'exclusive';
                if (!state.inn) return nightly ? 'Choose your check-in and check-out dates first.' : 'Choose your check-in date first.';
                if (nightly && !state.out) return 'Choose your check-out date first.';
                if (nightly && state.inn && state.out && nightsBetween(state.inn, state.out) < MIN_NIGHTS) return 'Minimum stay is ' + MIN_NIGHTS + ' nights. Choose a later check-out date.';
                return '';
            }
            function paintDateContinue() {
                const missing = datesMissing();
                lpLock($('checkStay'), missing !== '', missing, needDates);
            }
            function draw(grid, title, month) {
                title.textContent = month.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
                const names = ['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'];
                grid.innerHTML = names.map((n) => '<div class="lp-cal-dow">' + n + '</div>').join('');
                const first = new Date(month.getFullYear(), month.getMonth(), 1);
                const days = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
                const blank = '<span class="lp-day-blank"></span>';
                for (let i = 0; i < first.getDay(); i++) grid.insertAdjacentHTML('beforeend', blank);
                const tail = (7 - ((first.getDay() + days) % 7)) % 7;
                for (let day = 1; day <= days; day++) {
                    const date = new Date(month.getFullYear(), month.getMonth(), day);
                    const key = iso(date);
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'lp-day';
                    btn.innerHTML = '<span>' + day + '</span>';
                    const past = date < earliestDate || date > maxDate;
                    const tooShort = !past && choosingOut() && key > state.inn && nightsBetween(state.inn, key) < MIN_NIGHTS;
                    const locked = !past && choosingOut() && (key <= state.inn || tooShort);
                    const exclusive = state.kind === 'exclusive';
                    const resort = past || locked ? null : (choosingOut() ? fullResortIn(state.inn, key) : fullResortOn(key));
                    const closed = !resort && (exclusive && choosingOut() ? !locked && exclusiveClash(state.inn, key) : nightClosed(date));
                    if (past || closed) btn.classList.add(past ? 'is-past' : 'is-closed');
                    if (past) {
                        btn.disabled = true;
                        if (date.getTime() === today.getTime()) btn.title = 'Online reservations start tomorrow. Please select tomorrow or a later date.';
                        else if (date > maxDate) btn.title = 'Reservations can only be booked up to 1 year in advance.';
                    }
                    if (closed && !past && exclusive) btn.title = 'Someone already booked this date, so the full resort is not free.';
                    if (resort) {
                        btn.classList.add('is-resort');
                        btn.insertAdjacentHTML('beforeend', '<i class="bi bi-lock-fill lp-day-lock" aria-hidden="true"></i>');
                        btn.setAttribute('aria-disabled', 'true');
                        btn.setAttribute('aria-label', day + ': full resort booked');
                        btn.title = 'Full resort booked on this day';
                        btn.addEventListener('mouseenter', () => showResortAlert(resort));
                        btn.addEventListener('focus', () => showResortAlert(resort));
                        btn.addEventListener('mouseleave', () => hideResortAlert());
                        btn.addEventListener('blur', () => hideResortAlert());
                        btn.addEventListener('click', () => showResortAlert(resort, true));
                    }
                    if (locked) {
                        btn.classList.add('is-locked');
                        btn.disabled = true;
                        btn.title = tooShort ? ('Minimum stay is ' + MIN_NIGHTS + ' nights.') : (key === state.inn ? 'Your check-in date. Use the Check-in box to change it.' : 'Before your check-in date');
                    }
                    if (state.inn && key === state.inn) btn.classList.add('is-start');
                    if (state.stay === 'night' && state.out && key === state.out) btn.classList.add('is-end');
                    if (state.stay === 'night' && state.inn && state.out && key > state.inn && key < state.out) btn.classList.add('is-in');
                    if (!past && !closed && !locked && !resort) btn.addEventListener('click', () => pick(key));
                    grid.appendChild(btn);
                }
                for (let i = 0; i < tail; i++) grid.insertAdjacentHTML('beforeend', blank);
            }
            function pick(key) {
                if (key < earliestIso || key > maxIso) return;
                hideResortAlert(true);
                if (state.stay === 'hour') {
                    state.inn = key; state.out = null;
                    paint(); closeDates();
                    refreshLiveAvailability();
                    return;
                }
                if (choosingOut()) {
                    if (key <= state.inn || nightsBetween(state.inn, key) < MIN_NIGHTS) return;
                    state.out = key;
                    paint(); closeDates();
                    refreshLiveAvailability();
                    return;
                }
                state.inn = key;
                if (state.out && (state.out <= key || nightsBetween(key, state.out) < MIN_NIGHTS || (state.kind === 'exclusive' && exclusiveClash(key, state.out)))) state.out = null;
                paint();
                if (state.out) { closeDates(); refreshLiveAvailability(); } else openDates('out');
            }
            function choosingOut() {
                return dateTarget === 'out' && state.stay === 'night' && !!state.inn && !$('datePop').hidden;
            }
            function openDates(target) {
                dateTarget = state.stay === 'hour' || !state.inn ? 'in' : target;
                const pop = $('datePop');
                const wasHidden = pop.hidden;
                pop.hidden = false;
                $('datePopTitle').textContent = dateTarget === 'out'
                    ? 'Choose your check-out date'
                    : (state.stay === 'hour' ? 'Choose the day of your visit' : 'Choose your check-in date');
                const shown = dateTarget === 'out' ? state.out || state.inn : state.inn;
                if (wasHidden && shown) {
                    const d = parse(shown);
                    const first = new Date(d.getFullYear(), d.getMonth(), 1);
                    state.cursor = first < today ? new Date(today.getFullYear(), today.getMonth(), 1) : first;
                }
                const trigger = $(dateTarget === 'out' ? 'openOut' : 'openIn');
                const room = $('dateArea').clientWidth - pop.offsetWidth;
                pop.style.left = Math.max(0, Math.min(trigger.offsetLeft, room)) + 'px';
                paint();
                if (wasHidden) {
                    const rect = pop.getBoundingClientRect();
                    if (rect.bottom > window.innerHeight) window.scrollBy({ top: Math.min(rect.bottom - window.innerHeight + 16, rect.top - 90), behavior: 'smooth' });
                }
            }
            function closeDates() {
                hideResortAlert(true);
                $('datePop').hidden = true;
                paint();
            }
            function needDates() {
                openDates(state.inn ? 'out' : 'in');
            }
            let BACKEND_AVAILABILITY = {};
            function buildAvailabilityUrl() {
                if (!AVAILABILITY_URL) return '';
                const url = new URL(AVAILABILITY_URL, window.location.origin);
                if (state.stay === 'hour' && state.inn) {
                    url.searchParams.set('check_in', state.inn);
                    url.searchParams.set('hour_start', $('hourStart')?.value || '14:00');
                    url.searchParams.set('hours_count', String(hoursChosen()));
                } else if (state.stay !== 'hour' && state.inn && state.out && state.out > state.inn) {
                    url.searchParams.set('check_in', state.inn);
                    url.searchParams.set('check_out', state.out);
                }
                return url.toString();
            }
            function showRoomInlineAlert(msg) {
                const box = $('roomInlineAlert');
                const txt = $('roomInlineAlertText');
                if (box && txt) {
                    txt.textContent = msg || '';
                    box.hidden = !msg;
                }
            }
            function catalogUnits() {
                const hours = Math.max(1, Math.min(12, Number($('hourCount').value || 1)));
                let start = null;
                let end = null;
                if (state.stay === 'hour' && state.inn) {
                    start = state.inn;
                    end = iso(new Date(parse(state.inn).getTime() + 86400000));
                } else if (state.inn && state.out) {
                    start = state.inn;
                    end = state.out;
                }
                return UNITS.filter((unit) => state.stay !== 'hour' || unit.hourly !== false).map((unit) => {
                    const total = state.stay === 'hour' ? unit.hour * hours : (start && end ? unit.night * nightsBetween(start, end) : Number(unit.night || 0));
                    const evalInfo = window.TalisayTourist && typeof window.TalisayTourist.evaluateUnitAvailability === 'function'
                        ? window.TalisayTourist.evaluateUnitAvailability(unit, BACKEND_AVAILABILITY, {
                            check_in: start,
                            check_out: end,
                            stay_type: state.stay,
                            hour_start: $('hourStart')?.value || '14:00',
                            hours_count: hours,
                            check_out_time: CHECK_OUT_TIME,
                        })
                        : null;
                    const mgmtUnavailable = evalInfo ? evalInfo.mgmtUnavailable : (unit.isAvailable === false);
                    const isBooked = evalInfo
                        ? (!evalInfo.available && !evalInfo.mgmtUnavailable && !!(start && end))
                        : (!!(start && end) && (overlaps(unit, start, end) || (state.stay === 'hour' && morningTaken(unit, start))));
                    const open = evalInfo ? (!!(start && end) && evalInfo.available) : (!!(start && end) && !mgmtUnavailable && !isBooked);
                    const unavailableMessage = evalInfo && !evalInfo.available
                        ? evalInfo.message
                        : (unit.name + ' is unavailable for your selected dates. Please choose another room or change your dates.');
                    return Object.assign({}, unit, { total, open, isBooked, mgmtUnavailable, unavailableMessage });
                });
            }
            function availableUnits() {
                return catalogUnits().filter((unit) => unit.open).sort((a, b) => (String(a.id) === String(state.unit) ? -1 : 0) - (String(b.id) === String(state.unit) ? -1 : 0));
            }
            const isDeluxe = (unit) => unit.deluxe === true || /deluxe/i.test(unit.variant || '');
            function resortQuote() {
                const nights = state.stay === 'night' && state.inn && state.out ? nightsBetween(state.inn, state.out) : 0;
                const summed = UNITS.reduce((sum, unit) => sum + Number(unit.night || 0), 0);
                const nightSum = EXCLUSIVE_NIGHT > 0 ? EXCLUSIVE_NIGHT : summed;
                const capacity = UNITS.reduce((sum, unit) => sum + Number(unit.occupancy || 0), 0);
                const blocked = nights > 0 && UNITS.some((unit) => overlaps(unit, state.inn, state.out));
                return { nights, total: nightSum * nights, capacity, blocked, units: UNITS.length };
            }
            function partySize() {
                const raw = state.party || ($('exclusiveGuests') ? $('exclusiveGuests').value : '') || $('guestCount').value || 2;
                return Math.max(1, Math.min(VISITOR_CAP, Number(raw) || 1));
            }
            function renderExclusive() {
                const quote = resortQuote();
                $('roomList').innerHTML = '';
                if (state.stay === 'hour') {
                    $('stayHint').textContent = 'An exclusive booking covers the whole resort overnight. Switch to Per night and choose your dates.';
                    $('roomList').innerHTML = '<p class="lp-room-empty">Exclusive full-resort booking is available by the night only.</p>';
                    return;
                }
                if (quote.blocked || !quote.units) {
                    $('stayHint').textContent = 'The whole resort is free only when every room and cottage is open.';
                    $('roomList').innerHTML = '<p class="lp-room-empty">Another reservation already uses one of these dates, so the full resort cannot be booked then. Try different dates.</p>';
                    return;
                }
                $('stayHint').textContent = 'This reserves every room and cottage for your group. Management confirms the request before the dates are locked in.';
                const row = document.createElement('article');
                row.className = 'lp-room-row';
                row.innerHTML = '<div class="lp-room-ph"><i class="bi bi-stars"></i></div>'
                    + '<div><h3>' + text(EXCLUSIVE_TITLE) + '</h3>'
                    + '<p>' + text(EXCLUSIVE_INFO || ('All ' + quote.units + ' rooms and cottages, private for your stay.')) + '</p>'
                    + '<p class="lp-exclusive-note">Up to ' + VISITOR_CAP + ' guests, the resort’s daily visitor cap. Every activity is included for free.</p>'
                    + '<label class="lp-exclusive-guests">Guests <input type="number" id="exclusiveGuests" min="1" max="' + VISITOR_CAP + '" value="' + partySize() + '"></label>'
                    + '<p class="lp-price">' + peso(quote.total) + ' · ' + quote.nights + (quote.nights === 1 ? ' night' : ' nights') + '</p></div>';
                row.querySelector('#exclusiveGuests').addEventListener('input', (event) => {
                    state.party = event.target.value;
                });
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'lp-btn lp-btn-navy';
                button.textContent = 'Select';
                button.addEventListener('click', () => {
                    state.party = $('exclusiveGuests').value;
                    if (document.body.dataset.signedIn === '1') { openExclusivePay(); return; }
                    openLoginModal(null, bookingReturn('pay'));
                });
                row.appendChild(button);
                $('roomList').appendChild(row);
            }
            function renderRooms() {
                const hourly = state.stay === 'hour';
                if (hourly && state.kind !== 'exclusive' && state.kind !== 'room') state.kind = 'room';
                if (hourly) state.actsView = false;
                document.querySelector('#bookFilters [data-kind-pick="cottage"]').hidden = hourly;
                document.querySelector('#bookFilters .lp-acts-pick').hidden = hourly;
                $('unitsTitle').textContent = hourly ? 'Choose your rooms' : 'Choose your rooms and cottages';
                const catalog = catalogUnits();
                const all = catalog.filter((unit) => unit.open);
                const rooms = all.filter((unit) => unit.kind !== 'cottage');
                const cottages = all.filter((unit) => unit.kind === 'cottage');
                const mixed = state.kind === 'all';
                const kindPool = mixed
                    ? catalog
                    : catalog.filter((unit) => state.kind === 'cottage' ? unit.kind === 'cottage' : unit.kind !== 'cottage');
                const kindList = state.kind === 'cottage' ? cottages : (mixed ? all : rooms);
                const style = state.kind === 'cottage' ? state.cottageStyle : state.roomStyle;
                const party = Number($('guestCount').value || 1);
                const needRooms = Math.max(1, Number(state.rooms || 1));
                const perRoom = Math.max(1, Math.ceil(party / needRooms));
                const fitScore = (unit) => {
                    const cap = Number(unit.totalOccupancy || unit.occupancy || 0);
                    const spareWhole = cap - party;
                    const spareSplit = cap - perRoom;
                    if (needRooms > 1) {
                        if (spareSplit < 0) return 9000;
                        return spareSplit * 10 + Number(unit.total || unit.night || 0) / 1000;
                    }
                    if (spareWhole < 0) return 9000;
                    return spareWhole * 10 + Number(unit.total || unit.night || 0) / 1000;
                };
                const matchesStyle = (unit, choice) => {
                    if (choice === 'all') return true;
                    if (unit.variantSlug !== undefined && unit.variantSlug !== null) {
                        return String(unit.variantSlug) === String(choice);
                    }
                    return choice === 'deluxe' ? isDeluxe(unit) : !isDeluxe(unit);
                };
                const styleLabelFor = (kind, choice) => {
                    if (choice === 'all') return 'All ' + (kind === 'cottage' ? 'cottages' : 'rooms');
                    const btn = document.querySelector('#bookFilters [data-kind-pick="' + kind + '"] [data-style="' + CSS.escape(choice) + '"]');
                    return btn ? (btn.dataset.label || choice) : choice;
                };
                const shown = kindPool
                    .filter((unit) => mixed || matchesStyle(unit, style))
                    .sort((a, b) => Number(b.open) - Number(a.open)
                        || (PARTY_FROM_SEARCH ? fitScore(a) - fitScore(b) : 0)
                        || String(a.name).localeCompare(String(b.name), undefined, { numeric: true }));
                const list = shown.filter((unit) => unit.open);
                const bestId = PARTY_FROM_SEARCH && list.length ? String(list[0].id) : '';
                const actsView = state.actsView && !mixed && state.kind !== 'exclusive';
                $('activityBlock').hidden = state.kind === 'exclusive' || hourly || (!mixed && !actsView);
                $('roomList').hidden = actsView;
                $('stayHint').hidden = actsView;
                $('pickBar').hidden = state.kind === 'exclusive';
                paintActsTab();
                if (state.kind === 'exclusive') {
                    $('bookFilters').hidden = true;
                    renderExclusive();
                    return;
                }
                $('bookFilters').hidden = mixed;
                if (!mixed) {
                    document.querySelectorAll('#bookFilters .lp-style-pick').forEach((pick) => {
                        const kind = pick.dataset.kindPick;
                        const active = !actsView && state.kind === kind;
                        const pool = kind === 'cottage' ? cottages : rooms;
                        const chosen = kind === 'cottage' ? state.cottageStyle : state.roomStyle;
                        const countFor = (choice) => pool.filter((unit) => matchesStyle(unit, choice)).length;
                        const group = kind === 'cottage' ? 'cottages' : 'rooms';
                        const labelFor = (choice, count) => styleLabelFor(kind, choice) + ' (' + count + ')';
                        const buttonLabel = chosen === 'all'
                            ? labelFor(chosen, countFor(chosen))
                            : ((kind === 'cottage' ? 'Cottages' : 'Rooms') + ' · ' + styleLabelFor(kind, chosen) + ' (' + countFor(chosen) + ')');
                        pick.querySelector('.lp-style-trigger').classList.toggle('is-on', active);
                        pick.querySelector('span').textContent = buttonLabel;
                        pick.querySelectorAll('[data-style]').forEach((btn) => {
                            btn.classList.toggle('is-on', active && btn.dataset.style === chosen);
                            btn.textContent = labelFor(btn.dataset.style, countFor(btn.dataset.style));
                        });
                    });
                }
                if (state.stay === 'hour' && state.kind === 'cottage') {
                    $('stayHint').textContent = 'Cottages are booked by the day only.';
                    $('roomList').innerHTML = '<p class="lp-room-empty">Cottages are booked by the day only. Switch to Per day, or choose Rooms for an hourly stay.</p>';
                    return;
                }
                const kindLabel = state.kind === 'cottage' ? 'cottages' : (mixed ? 'rooms and cottages' : 'rooms');
                const variantLabel = styleLabelFor(state.kind === 'cottage' ? 'cottage' : 'room', style).toLowerCase();
                const partyBits = [];
                if (state.adults > 0) partyBits.push(state.adults + (state.adults === 1 ? ' adult' : ' adults'));
                if (state.children > 0) partyBits.push(state.children + (state.children === 1 ? ' child' : ' children'));
                const partyText = partyBits.length ? partyBits.join(', ') : (party + (party === 1 ? ' guest' : ' guests'));
                const roomsText = needRooms > 1 ? (' across ' + needRooms + ' rooms') : '';
                $('stayHint').textContent = list.length
                    ? (PARTY_FROM_SEARCH
                        ? 'Found ' + list.length + ' open ' + kindLabel + ' for ' + partyText + roomsText + '. Best match is the closest fit for the guests you searched for' + (needRooms > 1 ? ', about ' + perRoom + ' per room' : '') + '.'
                        : (hourly
                            ? 'Found ' + list.length + ' open ' + kindLabel + ' for your time. Hourly stays are for rooms only; cottages and activities are booked by the day. Press Add on each room you want.'
                            : 'Found ' + list.length + ' open ' + kindLabel + ' for your dates. Press Add on each one you want. You can pick more than one, including rooms and cottages together.'))
                    : (mixed || style === 'all'
                        ? (all.length && !mixed ? 'No ' + kindLabel + ' are free for those dates. Try the other button.' : 'Nothing is free for those dates. Try another day.')
                        : (kindList.length ? 'No ' + variantLabel + ' ' + kindLabel + ' are free for those dates. Try another choice.' : (all.length ? 'No ' + kindLabel + ' are free for those dates. Try the other button.' : 'Nothing is free for those dates. Try another day.')));
                const occupiedOthers = catalog.filter((u) => u.isBooked && !u.mgmtUnavailable);
                const sameDayBox = $('sameDayNotice');
                const sameDayText = $('sameDayNoticeText');
                if (sameDayBox && sameDayText) {
                    if (occupiedOthers.length > 0 && all.length > 0) {
                        const occNames = occupiedOthers.slice(0, 4).map((u) => u.name).join(', ') + (occupiedOthers.length > 4 ? ' +' + (occupiedOthers.length - 4) + ' more' : '');
                        sameDayText.textContent = occupiedOthers.length + (occupiedOthers.length === 1 ? ' unit is' : ' units are')
                            + ' already occupied on ' + pretty(state.inn) + ' (' + occNames + '). '
                            + rooms.length + (rooms.length === 1 ? ' room' : ' rooms') + ' and '
                            + cottages.length + (cottages.length === 1 ? ' cottage' : ' cottages') + ' are still available for your dates.';
                        sameDayBox.hidden = false;
                    } else {
                        sameDayBox.hidden = true;
                    }
                }
                $('roomList').innerHTML = '';
                if (!shown.length) {
                    $('roomList').innerHTML = '<p class="lp-room-empty">' + (style === 'all' || !kindList.length ? 'Nothing in this group is free for those dates.' : 'Choose All ' + kindLabel + ' or the other style to see what is still open.') + '</p>';
                    return;
                }
                shown.forEach((unit) => {
                    const row = document.createElement('article');
                    row.className = 'lp-room-row' + (unit.open ? '' : ' is-unavailable') + (unit.open && String(unit.id) === bestId ? ' is-best' : '');
                    const reasonText = unit.unavailableMessage || (unit.mgmtUnavailable
                        ? (unit.statusReason || 'This accommodation is currently unavailable.')
                        : (unit.name + ' is unavailable for your selected dates. Please choose another room or change your dates.'));
                    if (!unit.open) {
                        row.setAttribute('aria-disabled', 'true');
                        row.title = reasonText;
                    }
                    const statusBadgeHtml = unit.open
                        ? '<span style="display:inline-flex;align-items:center;gap:4px;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:800;background:#dcfce7;color:#166534;border:1px solid #bbf7d0;margin-bottom:4px;"><i class="bi bi-check-circle-fill"></i> Available</span>'
                        : '<span style="display:inline-flex;align-items:center;gap:4px;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:800;background:#fee2e2;color:#991b1b;border:1px solid #fecaca;margin-bottom:4px;"><i class="bi bi-lock-fill"></i> Unavailable</span>';
                    const reasonHtml = !unit.open
                        ? '<p style="margin:4px 0 0;font-size:12px;color:#9a3412;font-weight:600;"><i class="bi bi-info-circle-fill"></i> ' + text(reasonText) + (unit.nextAvailable && !unit.mgmtUnavailable ? ' · Next open: ' + pretty(unit.nextAvailable) : '') + '</p>'
                        : '';
                    row.innerHTML = (unit.image ? '<img src="' + unit.image + '" alt="">' : '<div class="lp-room-ph"><i class="bi bi-image"></i></div>')
                        + '<div>'
                        + statusBadgeHtml + ' '
                        + (unit.open && String(unit.id) === bestId ? '<span class="lp-best" title="Closest fit for ' + partyText + roomsText + '">Best match</span>' : '')
                        + '<h3>' + text(unit.name) + '</h3><p>' + text(unit.variant + ' ' + unit.type) + '</p>'
                        + '<p><i class="bi bi-people"></i> ' + partyCaps(unit) + '</p>'
                        + (unit.beds ? '<p><i class="bi bi-moon"></i> ' + text(unit.beds) + '</p>' : '')
                        + reasonHtml
                        + '<p class="lp-price">' + peso(unit.total) + (state.stay === 'hour' ? ' · hourly' : '') + '</p></div>';
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'lp-btn lp-btn-navy';
                    if (unit.open) {
                        const paintButton = () => {
                            const on = isPicked(unit.id);
                            button.className = 'lp-btn ' + (on ? 'lp-btn-sand' : 'lp-btn-navy');
                            button.innerHTML = on ? '<i class="bi bi-check-lg"></i> Added' : '<i class="bi bi-plus-lg"></i> Add';
                            button.title = on ? 'Press again to remove' : '';
                            button.setAttribute('aria-pressed', on ? 'true' : 'false');
                            row.classList.toggle('is-picked', on);
                        };
                        paintButton();
                        button.addEventListener('click', () => { togglePick(unit.id); paintButton(); });
                    } else {
                        button.innerHTML = '<i class="bi bi-lock"></i> Unavailable';
                        button.disabled = true;
                        button.setAttribute('aria-disabled', 'true');
                        const badge = document.createElement('span');
                        badge.className = 'lp-unavailable-badge';
                        badge.innerHTML = '<i class="bi bi-lock-fill" aria-hidden="true"></i> Unavailable';
                        row.appendChild(badge);
                    }
                    const actions = document.createElement('div');
                    actions.className = 'lp-room-actions';
                    actions.appendChild(button);
                    if (unit.open) {
                        const details = document.createElement('a');
                        details.className = 'lp-btn lp-btn-outline';
                        details.href = '/stay/' + encodeURIComponent(unit.id) + '?' + new URLSearchParams({ back: roomsReturnUrl() }).toString();
                        details.innerHTML = '<i class="bi bi-info-circle"></i> View details';
                        actions.appendChild(details);
                    }
                    row.appendChild(actions);
                    $('roomList').appendChild(row);
                });
            }
            function roomsReturnUrl() {
                const q = new URLSearchParams({ check_in: state.inn || '', stay: state.stay, kind: state.kind });
                if (state.stay === 'hour') {
                    q.set('hours', $('hourCount').value);
                    q.set('hour_start', $('hourStart').value);
                } else {
                    q.set('check_out', state.out || '');
                }
                if (PARTY_FROM_SEARCH && state.adults > 0) {
                    q.set('adults', String(state.adults));
                    q.set('children', String(state.children || 0));
                }
                if (state.rooms > 1) q.set('rooms', String(state.rooms));
                q.set('room_style', state.roomStyle);
                q.set('cottage_style', state.cottageStyle);
                return '/booking?' + q.toString();
            }
            function exclusivePageUrl() {
                const guests = Math.max(1, Math.min(VISITOR_CAP, Number(state.party || $('guestCount').value || 2)));
                const q = new URLSearchParams({ check_in: state.inn || '', check_out: state.out || '', guests: String(guests) });
                return '/booking/exclusive?' + q.toString();
            }
            function goExclusive() {
                if (state.stay === 'hour') { alert('An exclusive booking is by the night. Choose Per night, then pick check-in and check-out.'); return; }
                if (!state.inn || !state.out) { needDates(); return; }
                location.href = exclusivePageUrl();
            }
            function continueFromDates() {
                if (state.kind === 'exclusive') { goExclusive(); return; }
                if (!state.inn || (state.stay === 'night' && !state.out)) { needDates(); return; }
                const pinned = lockedUnit();
                if (!pinned) { openRooms(); return; }
                const match = catalogUnits().find((unit) => String(unit.id) === String(pinned.id));
                if (!match) {
                    alert(pinned.name + ' is booked by the day only. Choose Per day, or pick a room for an hourly stay.');
                    return;
                }
                if (!match.open) {
                    alert(pinned.name + ' is already booked for those dates. Pick different dates, or choose another room.');
                    return;
                }
                state.kind = pinned.kind === 'cottage' ? 'cottage' : 'room';
                state.kindPicked = true;
                if (!isPicked(match.id)) state.picked.push(String(match.id));
                openReview();
            }
            function isPicked(id) {
                return state.picked.includes(String(id));
            }
            function pickedUnits() {
                const catalog = catalogUnits();
                return state.picked
                    .map((id) => catalog.find((unit) => String(unit.id) === String(id)))
                    .filter((unit) => unit && unit.open);
            }
            function togglePick(id) {
                const key = String(id);
                state.picked = isPicked(key) ? state.picked.filter((item) => item !== key) : state.picked.concat(key);
                if (state.pendingActs.length && pickedUnits().length) {
                    const waiting = state.pendingActs;
                    state.pendingActs = [];
                    applyActivities(waiting);
                }
                refreshActivityTotal();
            }
            function hoursChosen() {
                return Math.max(1, Math.min(12, Number($('hourCount').value || 1)));
            }
            function stayLength() {
                if (state.stay === 'hour') {
                    const hours = hoursChosen();
                    return hours + (hours === 1 ? ' hour' : ' hours');
                }
                const nights = state.inn && state.out ? nightsBetween(state.inn, state.out) : 0;
                return nights + (nights === 1 ? ' night' : ' nights');
            }
            function stayDates() {
                if (state.stay === 'hour') {
                    const times = hourlyTimes();
                    return pretty(state.inn) + ' · ' + times.start + ' to ' + times.end + ' (' + stayLength() + ')';
                }
                return pretty(state.inn) + ', ' + CHECK_IN_LABEL + ' to ' + pretty(state.out) + ', ' + CHECK_OUT_LABEL + ' · ' + stayLength();
            }
            function kindCount(units) {
                const rooms = units.filter((unit) => unit.kind !== 'cottage').length;
                const cottages = units.length - rooms;
                const bits = [];
                if (rooms) bits.push(rooms + (rooms === 1 ? ' room' : ' rooms'));
                if (cottages) bits.push(cottages + (cottages === 1 ? ' cottage' : ' cottages'));
                return bits.join(' and ');
            }
            function pickedActivities() {
                return Array.from(document.querySelectorAll('#activityPicks input:checked')).map((box) => {
                    const row = box.closest('.lp-activity-pick');
                    return {
                        id: box.value,
                        title: row.dataset.title || '',
                        people: Number(row.querySelector('select')?.value || 1),
                        price: Number(box.dataset.price || 0),
                    };
                });
            }
            function activityExtra() {
                return pickedActivities().reduce((sum, act) => sum + act.price * act.people, 0);
            }
            function paintPickBar() {
                const units = pickedUnits();
                const acts = pickedActivities().length;
                const total = units.reduce((sum, unit) => sum + Number(unit.total || 0), 0) + activityExtra();
                const what = kindCount(units) + (acts ? ' · ' + acts + (acts === 1 ? ' activity' : ' activities') : '');
                $('pickCount').textContent = units.length ? what + ' selected' : 'Nothing selected yet';
                $('pickTotal').textContent = units.length ? 'Total ' + peso(total) + ' · ' + stayLength() : 'Add a room or cottage to continue.';
                lpLock($('pickContinue'), !units.length, state.stay === 'hour' ? 'Add a room first, then press Continue.' : 'Add at least one room or cottage first, then press Continue.', () => {
                    if (state.actsView) { state.actsView = false; renderRooms(); }
                    $('bookFilters').scrollIntoView({ block: 'start', behavior: 'smooth' });
                });
                $('pickBar').classList.toggle('is-ready', units.length > 0);
                paintActsTab();
            }
            function paintActsTab() {
                const tab = $('actsTab');
                const added = pickedActivities().length;
                const offered = document.querySelectorAll('#activityPicks .lp-activity-pick').length;
                tab.querySelector('span').textContent = added ? 'Activities · ' + added + ' added' : 'Activities (' + offered + ')';
                tab.classList.toggle('is-on', !!state.actsView);
                tab.setAttribute('aria-pressed', state.actsView ? 'true' : 'false');
            }
            function openRooms() {
                if (state.kind === 'exclusive') { goExclusive(); return; }
                if (!state.inn || (state.stay === 'night' && !state.out)) { show(1); needDates(); return; }
                if (!state.kindPicked) {
                    const all = availableUnits();
                    const preferred = all.find((unit) => String(unit.id) === String(state.unit));
                    if (preferred) state.kind = preferred.kind === 'cottage' ? 'cottage' : 'room';
                    else if (params.get('find') === '1' || params.get('kind') === 'all') state.kind = 'all';
                    else if (!all.some((unit) => unit.kind !== 'cottage') && all.some((unit) => unit.kind === 'cottage')) state.kind = 'cottage';
                    else state.kind = 'room';
                }
                const catalog = catalogUnits();
                state.picked = state.picked.filter((id) => catalog.some((unit) => String(unit.id) === String(id) && unit.open));
                state.actsView = false;
                $('pickDates').textContent = stayDates();
                renderRooms();
                paintActivities();
                show(2);
                refreshLiveAvailability();
            }
            let liveAvailBusy = false;
            function refreshLiveAvailability() {
                if (liveAvailBusy || !AVAILABILITY_URL) return;
                liveAvailBusy = true;
                fetch(buildAvailabilityUrl(), { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
                    .then((res) => res.ok ? res.json() : null)
                    .then((data) => {
                        if (!data || !data.units) return;
                        BACKEND_AVAILABILITY = (data.availability && typeof data.availability === 'object') ? data.availability : {};
                        const prevOpenIds = new Set(catalogUnits().filter((u) => u.open).map((u) => String(u.id)));
                        UNITS.forEach((unit) => {
                            const key = String(unit.id);
                            if (Array.isArray(data.units[key])) unit.ranges = data.units[key];
                            if (data.unitStatuses && data.unitStatuses[key]) {
                                Object.assign(unit, data.unitStatuses[key]);
                            }
                        });
                        if (Array.isArray(data.exclusiveBusy)) {
                            EXCLUSIVE_BUSY.splice(0, EXCLUSIVE_BUSY.length, ...data.exclusiveBusy);
                        }
                        if (Array.isArray(data.fullResortDays)) {
                            FULL_RESORT.splice(0, FULL_RESORT.length, ...data.fullResortDays);
                        }
                        if (data.activityUsage && typeof data.activityUsage === 'object') {
                            Object.keys(ACTIVITY_USAGE).forEach((k) => delete ACTIVITY_USAGE[k]);
                            Object.assign(ACTIVITY_USAGE, data.activityUsage);
                        }
                        const catalog = catalogUnits();
                        const newlyOccupied = catalog.filter((u) => !u.open && prevOpenIds.has(String(u.id)));
                        if (newlyOccupied.length > 0 && state.inn) {
                            const toast = $('liveSameDayToast');
                            const toastText = $('liveSameDayToastText');
                            if (toast && toastText) {
                                const names = newlyOccupied.map((u) => u.name).join(', ');
                                toastText.textContent = names + ' is unavailable for your selected dates. Please choose another room or change your dates.';
                                toast.hidden = false;
                            }
                        }
                        const removedPicked = state.picked.filter((id) => !catalog.some((u) => String(u.id) === String(id) && u.open));
                        state.picked = state.picked.filter((id) => catalog.some((u) => String(u.id) === String(id) && u.open));
                        if (removedPicked.length > 0) {
                            const removedNames = removedPicked
                                .map((id) => UNITS.find((u) => String(u.id) === String(id))?.name || 'Your selected accommodation')
                                .join(', ');
                            showRoomInlineAlert(removedNames + ' is unavailable for your selected dates. Please choose another room or change your dates.');
                            paintPickBar();
                        }
                        if (data.policy) applyLivePolicy(data.policy);
                        renderRooms();
                        paintActivities();
                    })
                    .catch(() => { })
                    .finally(() => { liveAvailBusy = false; });
            }
            setInterval(refreshLiveAvailability, 10000);
            document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshLiveAvailability(); });
            window.addEventListener('booking-created', refreshLiveAvailability);
            window.addEventListener('booking-updated', refreshLiveAvailability);
            function useExclusiveForm(on) {
                const form = $('lpBookForm');
                form.action = on ? EXCLUSIVE_URL : STORE_URL;
                ['bookDate', 'bookStay', 'bookHours', 'bookHourStart', 'bookAdults', 'bookChildren'].forEach((id) => { $(id).disabled = on; });
                $('bookUnitInputs').querySelectorAll('input').forEach((input) => { input.disabled = on; });
                $('bookCheckIn').disabled = !on;
                $('editRoom').hidden = on;
                const note = $('bookNote');
                if (note) note.placeholder = on ? 'Event details or special requests' : 'Special requests (optional)';
            }
            const BOOKING_TAX = {!! json_encode([
        'active' => $bookingTaxActive,
        'rate' => $bookingTaxRate,
        'exclusive' => $bookingTaxExclusive,
    ]) !!};
            let BOOKING_DOWN_PCT = Number(@json((int) (\App\Support\BookingRules::downPaymentEnabled() ? \App\Support\BookingRules::downPaymentPercent() : 0)));
            function applyLivePolicy(policy) {
                if (!policy || typeof policy !== 'object') return;
                const pct = policy.down_payment_enabled ? Math.max(0, Math.min(99, Number(policy.down_payment_percent || 0))) : 0;
                BOOKING_DOWN_PCT = pct;
                if (policy.tax && typeof policy.tax === 'object') {
                    BOOKING_TAX.active = !!policy.tax.active;
                    BOOKING_TAX.rate = Number(policy.tax.rate || 0);
                    BOOKING_TAX.exclusive = !!policy.tax.exclusive;
                }
                const childNode = $('childFreePolicyText');
                if (childNode && policy.child_free_policy_text) childNode.textContent = policy.child_free_policy_text;

                document.querySelectorAll('.pay-fields').forEach((pf) => {
                    pf.dataset.downPercent = String(pct);
                    const dpCard = pf.querySelector('[data-dp-card]');
                    const dpPlan = pf.querySelector('[data-dp-plan-wrap]');
                    if (dpCard) dpCard.hidden = pct <= 0;
                    if (dpPlan) dpPlan.hidden = pct <= 0;
                    const dpTitle = pf.querySelector('[data-dp-title]');
                    if (dpTitle && policy.down_payment_title) dpTitle.textContent = policy.down_payment_title + ' (' + pct + '%)';
                    const dpNotice = pf.querySelector('[data-dp-notice]');
                    if (dpNotice && policy.down_payment_notice) dpNotice.textContent = policy.down_payment_notice;
                    const dpPctLabel = pf.querySelector('.js-dp-pct-label');
                    if (dpPctLabel) dpPctLabel.textContent = pct + '% Down Payment';
                    const dpRules = pf.querySelector('[data-dp-rules]');
                    if (dpRules && Array.isArray(policy.down_payment_rules)) {
                        dpRules.innerHTML = '';
                        policy.down_payment_rules.forEach((rule) => {
                            const li = document.createElement('li');
                            li.textContent = rule;
                            dpRules.appendChild(li);
                        });
                    }
                    const dpRadioTitle = pf.querySelector('[data-dp-radio-title]');
                    if (dpRadioTitle) dpRadioTitle.textContent = pct + '% Down Payment';
                    const dpRadioSub = pf.querySelector('[data-dp-radio-sub]');
                    if (dpRadioSub) dpRadioSub.textContent = 'Pay ' + pct + '% now · Remaining balance at resort';
                    const downInput = pf.querySelector('input[name="payment_plan"][value="down"]');
                    const fullInput = pf.querySelector('input[name="payment_plan"][value="full"]');
                    if (downInput) {
                        downInput.disabled = pct <= 0;
                        if (pct <= 0 && downInput.checked && fullInput) {
                            fullInput.checked = true;
                        }
                    }
                });
                let rulesChanged = false;
                if (typeof policy.min_nights !== 'undefined') {
                    const nextMin = Math.max(1, Number(policy.min_nights || 1));
                    if (nextMin !== MIN_NIGHTS) {
                        MIN_NIGHTS = nextMin;
                        if (state.stay === 'night' && state.inn && state.out && nightsBetween(state.inn, state.out) < MIN_NIGHTS) {
                            state.out = null;
                        }
                        rulesChanged = true;
                    }
                }
                if (typeof policy.hourly_stays_enabled !== 'undefined') {
                    const nextHourly = !!policy.hourly_stays_enabled;
                    if (nextHourly !== HOURLY_STAYS_ENABLED) {
                        HOURLY_STAYS_ENABLED = nextHourly;
                        rulesChanged = true;
                    }
                }
                if (policy.check_in_time && policy.check_in_time !== CHECK_IN_TIME) {
                    CHECK_IN_TIME = policy.check_in_time;
                    CHECK_IN_LABEL = clock(toMinutes(CHECK_IN_TIME));
                    rulesChanged = true;
                }
                if (policy.check_out_time && policy.check_out_time !== CHECK_OUT_TIME) {
                    CHECK_OUT_TIME = policy.check_out_time;
                    CHECK_OUT_LABEL = clock(toMinutes(CHECK_OUT_TIME));
                    rulesChanged = true;
                }
                if (policy.opening_time && policy.closing_time) {
                    const nextOpen = toMinutes(policy.opening_time);
                    const nextClose = toMinutes(policy.closing_time);
                    if (nextOpen !== OPENING_MINUTES || nextClose !== CLOSING_MINUTES) {
                        OPENING_MINUTES = nextOpen;
                        CLOSING_MINUTES = nextClose;
                        CLOSING_LABEL = clock(nextClose);
                        fillHourStart();
                        rulesChanged = true;
                    }
                }
                if (typeof policy.visitor_cap !== 'undefined') {
                    VISITOR_CAP = Math.max(1, Number(policy.visitor_cap || 100));
                }
                if (rulesChanged) {
                    paintModes();
                    paint();
                }
                if (typeof refreshActivityTotal === 'function') refreshActivityTotal();
            }
            function refreshActivityTotal() {
                const total = $('payTotal');
                if (!total) return;
                const baseRaw = Number(total.dataset.base || 0);
                const selectedUnits = (state.kind !== 'exclusive') ? pickedUnits() : [];
                let extraGuestFee = 0;
                if (selectedUnits.length > 0) {
                    const aNow = Math.max(1, Number($('payAdults')?.value || 1));
                    const cNow = Math.max(0, Number($('payChildren')?.value || 0));
                    const stayMult = state.stay === 'hour' ? 1 : Math.max(1, (state.inn && state.out ? nightsBetween(state.inn, state.out) : 1));
                    // Distribute adults and children across picked units matching BookingService::splitParty
                    const splitA = selectedUnits.map(() => 1);
                    const splitC = selectedUnits.map(() => 0);
                    let remA = Math.max(0, aNow - selectedUnits.length);
                    selectedUnits.forEach((u, idx) => {
                        const extraMaxAge = (u.extraMaxAge !== null && u.extraMaxAge !== undefined && u.extraMaxAge !== '') ? Number(u.extraMaxAge) : null;
                        const aCap = Math.max(1, Number(u.adults || u.occupancy || 1)) + (extraMaxAge === null ? Number(u.extraGuests || 0) : 0);
                        const add = Math.min(remA, Math.max(0, aCap - 1));
                        splitA[idx] += add;
                        remA -= add;
                    });
                    let remC = cNow;
                    selectedUnits.forEach((u, idx) => {
                        const totCap = Number(u.totalOccupancy || (Number(u.adults || u.occupancy || 1) + Number(u.children || 0) + Number(u.extraGuests || 0)));
                        const add = Math.min(remC, Math.max(0, totCap - splitA[idx]));
                        splitC[idx] += add;
                        remC -= add;
                    });
                    selectedUnits.forEach((u, idx) => {
                        const fee = Number(u.extraFee || 0);
                        const exAllow = Number(u.extraGuests || 0);
                        if (fee > 0 && exAllow > 0) {
                            const baseCap = Math.max(Number(u.occupancy || 1), Number(u.adults || 1) + Number(u.children || 0));
                            const exUsed = Math.min(exAllow, Math.max(0, (splitA[idx] + splitC[idx]) - baseCap));
                            extraGuestFee += exUsed * fee * stayMult;
                        }
                    });
                    extraGuestFee = Math.round(extraGuestFee * 100) / 100;
                }
                const base = Math.round((baseRaw + extraGuestFee) * 100) / 100;
                const locked = activitiesLocked();
                if (locked) {
                    document.querySelectorAll('#activityPicks input[type="checkbox"]:checked').forEach((box) => {
                        box.checked = false;
                        box.closest('.lp-activity-pick').querySelector('select').disabled = true;
                    });
                }
                $('actsLocked').hidden = !locked || !document.querySelector('#activityPicks .lp-activity-pick');
                const extra = activityExtra();
                [['payBase', 'payExtras', 'payExtrasRow'], ['reviewBase', 'reviewExtras', 'reviewExtrasRow']].forEach(([baseId, extraId, rowId]) => {
                    $(baseId).textContent = peso(base);
                    $(extraId).textContent = peso(extra);
                    $(rowId).hidden = extra <= 0;
                });
                const grossSubtotal = Math.round((base + extra) * 100) / 100;
                let discountAmt = 0;
                const discSel = $('bookDiscountSelect');
                const discOpt = discSel?.selectedOptions?.[0];
                const discCheck = syncDiscountVerificationUI(discOpt);
                const totalGuestsCount = Math.max(1, Number($('payAdults')?.value || 1) + Number($('payChildren')?.value || 0));

                // Smart unit-type filtering: disable 'room' discounts when no room is picked, and 'cottage' discounts when no cottage is picked
                if (discSel && selectedUnits.length > 0) {
                    const hasRoom = selectedUnits.some((u) => u && (u.kind === 'room' || u.type === 'room'));
                    const hasCottage = selectedUnits.some((u) => u && (u.kind === 'cottage' || u.type === 'cottage'));
                    Array.from(discSel.options).forEach((opt) => {
                        if (!opt.value) return;
                        const app = opt.dataset.appliesTo || 'all';
                        const incompat = (app === 'room' && !hasRoom) || (app === 'cottage' && !hasCottage);
                        opt.disabled = incompat;
                        opt.hidden = incompat;
                    });
                    if (discOpt && discOpt.disabled) {
                        discSel.value = '';
                    }
                }
                const activeDiscOpt = discSel?.selectedOptions?.[0];
                const discScope = activeDiscOpt?.dataset.scope || (activeDiscOpt?.dataset.requiresId === '1' ? 'per_id_single_unit' : 'entire_booking');
                const cottageProportional = activeDiscOpt?.dataset.cottageProportional === '1';
                const isCottageOnlySelection = selectedUnits.length > 0 && selectedUnits.every((u) => u && (u.kind === 'cottage' || u.type === 'cottage'));
                const effectiveDiscScope = (isCottageOnlySelection && cottageProportional) ? 'per_eligible_guest_share' : discScope;
                const maxUnitsPerId = Math.max(1, parseInt(discOpt?.dataset.maxUnits || '1', 10) || 1);
                const maxCap = parseFloat(discOpt?.dataset.maxCap || '0') || 0;
                const eligSel = $('bookDiscountEligibleGuests');
                const scopeBadge = $('bookDiscountScopeBadge');
                const scopeHelp = $('bookDiscountScopeHelp');
                const extraWrap = $('bookDiscountExtraIdsWrap');
                let eligibleIdCount = 1;
                if (discOpt && discOpt.value && discOpt.dataset.requiresId === '1' && eligSel) {
                    const maxEligible = discScope === 'per_id_single_unit' && selectedUnits.length > 0
                        ? Math.max(1, Math.min(totalGuestsCount, selectedUnits.length))
                        : Math.max(1, totalGuestsCount);
                    const prevVal = Math.max(1, Math.min(maxEligible, parseInt(eligSel.value || '1', 10) || 1));
                    if (eligSel.options.length !== maxEligible) {
                        eligSel.innerHTML = '';
                        for (let k = 1; k <= maxEligible; k++) {
                            const o = document.createElement('option');
                            o.value = String(k);
                            o.textContent = k === 1 ? '1 eligible guest (1 ID)' : (k + ' eligible guests (' + k + ' IDs)');
                            eligSel.appendChild(o);
                        }
                    }
                    eligSel.value = String(prevVal);
                    eligibleIdCount = prevVal;
                    if (scopeBadge) {
                        scopeBadge.textContent = discScope === 'per_id_single_unit'
                            ? '1 room per verified ID'
                            : (discScope === 'per_eligible_guest_share' ? 'Proportional per eligible guest' : 'Entire booking');
                    }
                    if (scopeHelp) {
                        if (discScope === 'per_id_single_unit') {
                            const unitsCovered = selectedUnits.length > 0 ? Math.min(selectedUnits.length, eligibleIdCount * maxUnitsPerId) : 1;
                            scopeHelp.textContent = selectedUnits.length > 1
                                ? ('Covers ' + unitsCovered + ' of ' + selectedUnits.length + ' selected rooms/cottages (1 unit per verified ID).')
                                : 'Applies to 1 room/cottage per verified Senior/PWD ID.';
                        } else if (discScope === 'per_eligible_guest_share') {
                            scopeHelp.textContent = 'Applies to ' + eligibleIdCount + ' of ' + totalGuestsCount + ' guest(s) proportionally.';
                        } else {
                            scopeHelp.textContent = 'Applies to the entire eligible booking after ID approval.';
                        }
                    }
                    if (extraWrap) {
                        const needExtra = Math.max(0, eligibleIdCount - 1);
                        while (extraWrap.children.length > needExtra) {
                            extraWrap.lastElementChild.remove();
                        }
                        for (let idx = extraWrap.children.length; idx < needExtra; idx++) {
                            const card = document.createElement('div');
                            card.style.cssText = 'padding:10px;border-radius:10px;border:1px solid #cbd5e1;background:#f8fafc;';
                            card.innerHTML =
                                '<div style="font-size:11.5px;font-weight:700;color:#0369a1;margin-bottom:6px;">Additional Valid ID #' + (idx + 2) + '</div>' +
                                '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:8px;margin-bottom:8px;">' +
                                '<input type="text" name="discount_extra_holders[]" placeholder="ID Holder #' + (idx + 2) + ' Full Name" maxlength="120" required style="width:100%;padding:7px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;">' +
                                '<input type="text" name="discount_extra_id_numbers[]" placeholder="ID Number #' + (idx + 2) + '" maxlength="80" required style="width:100%;padding:7px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;">' +
                                '</div>' +
                                '<input type="file" name="discount_extra_proof_images[]" accept="image/jpeg,image/png,image/webp" required style="width:100%;padding:6px 8px;border-radius:8px;border:1px dashed #94a3b8;background:#fff;font-size:12px;">';
                            extraWrap.appendChild(card);
                        }
                    }
                } else if (extraWrap) {
                    extraWrap.innerHTML = '';
                }

                let discScopeNote = '';
                if (discOpt && discOpt.value && discCheck.ready) {
                    const minAmt = parseFloat(discOpt.dataset.min || '0') || 0;
                    const val = parseFloat(discOpt.dataset.value || '0') || 0;
                    const appliesTo = discOpt.dataset.appliesTo || 'all';
                    let eligibleSub = grossSubtotal;
                    const mult = (typeof state !== 'undefined' && state.stay === 'hour')
                        ? Math.max(1, Number(hoursChosen() || 1))
                        : Math.max(1, (state.inn && state.out ? nightsBetween(state.inn, state.out) : 1));

                    if (appliesTo === 'activity') {
                        eligibleSub = Math.round(extra * 100) / 100;
                    } else if (selectedUnits.length > 0) {
                        const matchingUnits = selectedUnits.filter((u) => u && (appliesTo === 'all' || u.kind === appliesTo || u.type === appliesTo));
                        const unitTotals = matchingUnits.map((u) => Math.round(Number(state.stay === 'hour' ? (u.hour || u.hour_price || 0) : (u.night || u.price || 0)) * mult * 100) / 100);
                        if (effectiveDiscScope === 'per_id_single_unit') {
                            const maxDiscUnits = Math.min(unitTotals.length, eligibleIdCount * maxUnitsPerId);
                            const coveredSum = unitTotals.slice(0, maxDiscUnits).reduce((s, v) => s + v, 0);
                            eligibleSub = Math.round(coveredSum * 100) / 100;
                            if (unitTotals.length > 1) {
                                discScopeNote = ' (' + maxDiscUnits + ' of ' + unitTotals.length + ' units)';
                            }
                        } else if (appliesTo === 'room' || appliesTo === 'cottage') {
                            eligibleSub = Math.round(unitTotals.reduce((s, v) => s + v, 0) * 100) / 100;
                            if (appliesTo === 'cottage') {
                                discScopeNote = ' (Cottages only)';
                            }
                        }
                    }

                    if (effectiveDiscScope === 'per_eligible_guest_share' && eligibleSub > 0) {
                        const ratio = Math.min(1, eligibleIdCount / Math.max(1, totalGuestsCount));
                        eligibleSub = Math.round(eligibleSub * ratio * 100) / 100;
                        if (totalGuestsCount > 1) {
                            discScopeNote = ' (' + eligibleIdCount + ' of ' + totalGuestsCount + ' guests)';
                        }
                    }

                    if (eligibleSub > 0 && grossSubtotal >= minAmt) {
                        discountAmt = discOpt.dataset.type === 'fixed'
                            ? Math.min(eligibleSub, val)
                            : Math.round(eligibleSub * (Math.min(100, val) / 100) * 100) / 100;
                        if (maxCap > 0) {
                            const capTotal = discScope === 'per_id_single_unit' ? (maxCap * eligibleIdCount) : maxCap;
                            discountAmt = Math.min(discountAmt, capTotal);
                        }
                    }
                }
                const isPendingIdDiscount = Boolean(discOpt && discOpt.value && discOpt.dataset.requiresId === '1');
                const discRow = $('reviewDiscountRow');
                if (discRow) {
                    discRow.hidden = isPendingIdDiscount ? false : (discountAmt <= 0);
                    if ($('reviewDiscountLabel')) {
                        const baseLbl = discOpt?.dataset.label ? (discOpt.dataset.label) : 'Discount';
                        $('reviewDiscountLabel').textContent = isPendingIdDiscount
                            ? ('Pending Discount (' + baseLbl + ') · Under review')
                            : ('Applied Promotion (' + baseLbl + discScopeNote + ')');
                    }
                    if ($('reviewDiscount')) {
                        $('reviewDiscount').textContent = isPendingIdDiscount
                            ? 'To be determined upon verification'
                            : ('−' + peso(discountAmt));
                    }
                }
                const appliedDiscountNow = isPendingIdDiscount ? 0 : discountAmt;
                const subtotal = Math.max(0, Math.round((grossSubtotal - appliedDiscountNow) * 100) / 100);

                // Lock payment plan to 50% Downpayment when an ID-required discount is selected
                const pfWrap = document.querySelector('#lpBookForm .pay-fields');
                if (pfWrap) {
                    const dpPctNow = Number(pfWrap.dataset.downPercent || 0);
                    const downRadio = pfWrap.querySelector('input[name="payment_plan"][value="down"]');
                    const fullRadio = pfWrap.querySelector('input[name="payment_plan"][value="full"]');
                    const fullChoice = pfWrap.querySelector('[data-dp-full-choice]') || fullRadio?.closest('.pay-choice');
                    const lockNotice = pfWrap.querySelector('[data-dp-id-lock-notice]');
                    const lockToDown = isPendingIdDiscount && dpPctNow > 0;
                    if (fullRadio) {
                        fullRadio.disabled = lockToDown;
                        if (lockToDown && downRadio && !downRadio.disabled) {
                            downRadio.checked = true;
                            fullRadio.checked = false;
                            downRadio.closest('.pay-choice')?.classList.add('is-on');
                            fullChoice?.classList.remove('is-on');
                        }
                    }
                    if (fullChoice) {
                        fullChoice.style.opacity = lockToDown ? '0.5' : '';
                        fullChoice.style.pointerEvents = lockToDown ? 'none' : '';
                        fullChoice.title = lockToDown ? 'Unavailable while discount ID is pending verification' : '';
                    }
                    if (lockNotice) lockNotice.hidden = !lockToDown;
                }
                let grandTotal = subtotal;
                if (BOOKING_TAX.active && BOOKING_TAX.rate > 0) {
                    let taxable = subtotal;
                    let vat = 0;
                    if (BOOKING_TAX.exclusive) {
                        vat = Math.round(subtotal * (BOOKING_TAX.rate / 100) * 100) / 100;
                        grandTotal = Math.round((subtotal + vat) * 100) / 100;
                    } else {
                        taxable = Math.round((subtotal / (1 + BOOKING_TAX.rate / 100)) * 100) / 100;
                        vat = Math.round((subtotal - taxable) * 100) / 100;
                        grandTotal = subtotal;
                    }
                    const tNode = $('reviewTaxable');
                    const vNode = $('reviewVat');
                    if (tNode) tNode.textContent = peso(taxable);
                    if (vNode) vNode.textContent = peso(vat);
                }
                $('reviewTotal').textContent = peso(grandTotal);
                total.textContent = peso(grandTotal);
                document.querySelectorAll('#activityPicks .lp-act-card').forEach(paintActCard);
                paintPickBar();
                if (typeof refreshPayQuote === 'function') refreshPayQuote($('lpBookForm'));
            }
            function syncDiscountVerificationUI(discOpt) {
                const codeWrap = $('bookDiscountCodeWrap');
                const proofWrap = $('bookDiscountProofWrap');
                const descEl = $('bookDiscountDesc');
                const badge = $('bookDiscountStatusBadge');
                const errEl = $('bookDiscountError');
                const codeInput = $('bookDiscountCodeInput');
                const codeHint = $('bookDiscountCodeHint');
                const holderInput = $('bookDiscountHolderName');
                const idNumInput = $('bookDiscountIdNumber');
                const proofInput = $('bookDiscountProofImage');

                if (!discOpt || !discOpt.value) {
                    if (codeWrap) codeWrap.hidden = true;
                    if (proofWrap) proofWrap.hidden = true;
                    if (descEl) descEl.style.display = 'none';
                    if (badge) badge.style.display = 'none';
                    if (errEl) errEl.hidden = true;
                    [codeInput, holderInput, idNumInput, proofInput].forEach((el) => { if (el) el.required = false; });
                    return { ready: true, error: '' };
                }

                const reqCode = (discOpt.dataset.code || '').trim().toUpperCase();
                const reqId = discOpt.dataset.requiresId === '1';
                const reqIdLabel = (discOpt.dataset.requiredIdLabel || '').trim() || 'Valid ID';
                const desc = (discOpt.dataset.desc || '').trim();
                const idHeadingEl = $('bookDiscountIdHeading');
                const idUploadEl = $('bookDiscountIdUploadLabel');
                if (idHeadingEl) idHeadingEl.textContent = reqIdLabel;
                if (idUploadEl) idUploadEl.textContent = reqIdLabel;

                if (descEl) {
                    descEl.textContent = desc;
                    descEl.style.display = desc ? 'block' : 'none';
                }
                if (codeWrap) codeWrap.hidden = !reqCode;
                if (proofWrap) proofWrap.hidden = !reqId;
                if (codeInput) codeInput.required = !!reqCode;
                if (holderInput) holderInput.required = reqId;
                if (idNumInput) idNumInput.required = reqId;
                if (proofInput) proofInput.required = reqId;

                let error = '';
                if (reqCode) {
                    const entered = (codeInput?.value || '').trim().toUpperCase();
                    if (!entered) {
                        error = 'Enter the promo code to apply this discount.';
                        if (codeHint) { codeHint.textContent = 'Enter the promo code to activate this discount.'; codeHint.style.color = '#64748b'; }
                    } else if (entered !== reqCode) {
                        error = 'Promo code does not match. Check the code and try again.';
                        if (codeHint) { codeHint.textContent = 'Promo code does not match.'; codeHint.style.color = '#dc2626'; }
                    } else if (codeHint) {
                        codeHint.textContent = 'Promo code verified!';
                        codeHint.style.color = '#059669';
                    }
                }

                if (!error && reqId) {
                    const holderOk = (holderInput?.value || '').trim().length >= 2;
                    const idOk = (idNumInput?.value || '').trim().length >= 2;
                    const fileOk = !!(proofInput?.files && proofInput.files.length > 0);
                    if (!holderOk || !idOk || !fileOk) {
                        error = 'Fill in the ID holder name, ID number, and upload a clear photo of the valid ID to apply this discount.';
                    }
                }

                if (badge) {
                    badge.style.display = 'inline-block';
                    if (!error) {
                        badge.textContent = reqId ? 'Pending Discount · Under Review' : 'Promotion Applied';
                        badge.style.background = reqId ? '#fffbeb' : '#ecfdf5';
                        badge.style.color = reqId ? '#b45309' : '#047857';
                        badge.style.border = reqId ? '1px solid #fde68a' : '1px solid #a7f3d0';
                    } else {
                        badge.textContent = reqId ? 'Supporting ID required' : 'Promo code required';
                        badge.style.background = '#fffbeb';
                        badge.style.color = '#b45309';
                        badge.style.border = '1px solid #fde68a';
                    }
                }

                if (!error && errEl) errEl.hidden = true;
                return { ready: !error, error };
            }

            $('bookDiscountEligibleGuests')?.addEventListener('change', refreshActivityTotal);
            $('bookAddMixedClaimBtn')?.addEventListener('click', () => {
                const list = $('bookMixedClaimsList');
                const discSel = $('bookDiscountSelect');
                if (!list || !discSel) return;
                const totalGuests = Math.max(1, Number($('payAdults')?.value || 1) + Number($('payChildren')?.value || 0));
                const currentElig = Math.max(1, parseInt($('bookDiscountEligibleGuests')?.value || '1', 10) || 1);
                if (currentElig + list.children.length >= totalGuests) {
                    const errEl = $('bookDiscountError');
                    if (errEl) {
                        errEl.textContent = 'You cannot add more discount claimants than the declared number of guests (' + totalGuests + ').';
                        errEl.hidden = false;
                    }
                    return;
                }
                const idOpts = Array.from(discSel.options)
                    .filter((o) => o.value && o.dataset.requiresId === '1')
                    .map((o) => '<option value="' + o.value + '" data-type="' + (o.dataset.type || 'percent') + '" data-value="' + (o.dataset.value || '0') + '">' + o.textContent.trim() + '</option>')
                    .join('');
                if (!idOpts) return;
                const row = document.createElement('div');
                row.className = 'js-mixed-claim-row';
                row.style.cssText = 'padding:10px;border-radius:10px;border:1px solid #bae6fd;background:#f8fafc;';
                row.innerHTML =
                    '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;">' +
                    '<strong style="font-size:11.5px;color:#0369a1;">Additional Guest Discount Claim</strong>' +
                    '<button type="button" class="js-remove-mixed-claim" style="border:0;background:#fee2e2;color:#b91c1c;border-radius:6px;padding:2px 8px;font-size:11px;font-weight:700;cursor:pointer;">Remove</button>' +
                    '</div>' +
                    '<select name="discount_claim_ids[]" required style="width:100%;padding:7px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;margin-bottom:7px;background:#fff;">' + idOpts + '</select>' +
                    '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px;margin-bottom:7px;">' +
                    '<input type="text" name="discount_claim_holders[]" placeholder="ID Holder Full Name" maxlength="120" required style="width:100%;padding:7px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;">' +
                    '<input type="text" name="discount_claim_numbers[]" placeholder="Valid ID Number" maxlength="80" required style="width:100%;padding:7px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;">' +
                    '</div>' +
                    '<input type="file" name="discount_claim_proofs[]" accept="image/jpeg,image/png,image/webp" required style="width:100%;padding:6px 8px;border-radius:8px;border:1px dashed #94a3b8;background:#fff;font-size:12px;">';
                row.querySelector('.js-remove-mixed-claim')?.addEventListener('click', () => {
                    row.remove();
                    refreshActivityTotal();
                });
                row.querySelector('select')?.addEventListener('change', refreshActivityTotal);
                list.appendChild(row);
                refreshActivityTotal();
            });
            $('bookDiscountSelect')?.addEventListener('change', () => {
                if ($('bookDiscountError')) $('bookDiscountError').hidden = true;
                refreshActivityTotal();
            });
            ['bookDiscountCodeInput', 'bookDiscountHolderName', 'bookDiscountIdNumber'].forEach((id) => {
                $(id)?.addEventListener('input', refreshActivityTotal);
            });
            $('bookDiscountProofImage')?.addEventListener('change', (ev) => {
                const file = ev.target.files?.[0];
                const wrap = $('bookDiscountProofPreview');
                const img = $('bookDiscountProofImg');
                const nameEl = $('bookDiscountProofName');
                if (file && wrap && img && nameEl) {
                    nameEl.textContent = file.name;
                    const reader = new FileReader();
                    reader.onload = (e) => { img.src = e.target.result; wrap.hidden = false; };
                    reader.readAsDataURL(file);
                } else if (wrap) {
                    wrap.hidden = true;
                }
                refreshActivityTotal();
            });
            $('bookDiscountProofClear')?.addEventListener('click', () => {
                const inp = $('bookDiscountProofImage');
                if (inp) inp.value = '';
                if ($('bookDiscountProofPreview')) $('bookDiscountProofPreview').hidden = true;
                refreshActivityTotal();
            });
            const ACTIVITY_USAGE = @json((object) ($activityUsage ?? []));
            function activitySpotsLeft(row, day) {
                const limit = Number(row.dataset.limit || 0);
                if (!limit) return null;
                const used = Number((ACTIVITY_USAGE[row.dataset.activity] || {})[day] || 0);
                return Math.max(0, limit - used);
            }
            function paintActivities() {
                const day = state.inn;
                const party = Math.max(1, Number(state.adults + state.children) || Number($('guestCount').value || 1));
                document.querySelectorAll('#activityPicks .lp-activity-pick').forEach((row) => {
                    const box = row.querySelector('input[type="checkbox"]');
                    const select = row.querySelector('select');
                    const note = row.querySelector('.lp-activity-left');
                    const left = day ? activitySpotsLeft(row, day) : null;
                    const full = left === 0;
                    const most = Math.max(1, Math.min(Number(row.dataset.max || 30), left === null ? 999 : left));
                    row.classList.toggle('is-full', full);
                    row.setAttribute('aria-disabled', full ? 'true' : 'false');
                    row.title = full ? ('Fully booked on ' + pretty(day)) : '';
                    box.disabled = full;
                    if (full) box.checked = false;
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
                    const keep = Number(select.value || 0);
                    select.innerHTML = '';
                    for (let n = 1; n <= most; n++) select.add(new Option(String(n), String(n)));
                    select.value = String(Math.min(keep || Math.min(party, most), most));
                    select.disabled = !box.checked || full;
                    note.hidden = left === null;
                    if (left !== null) {
                        note.textContent = full
                            ? 'Fully booked on ' + pretty(day)
                            : left + (left === 1 ? ' spot' : ' spots') + ' left on ' + pretty(day);
                    }
                    row.querySelectorAll('[data-act-toggle], [data-act-details], select, a').forEach((el) => {
                        if (full) {
                            el.setAttribute('tabindex', '-1');
                            if ('disabled' in el) el.disabled = true;
                        } else if (el.matches('[data-act-details], a')) {
                            el.removeAttribute('tabindex');
                            if ('disabled' in el) el.disabled = false;
                        }
                    });
                });
                refreshActivityTotal();
            }
            document.getElementById('activityPicks')?.addEventListener('change', (event) => {
                if (event.target.matches('input[type="checkbox"]')) {
                    const row = event.target.closest('.lp-activity-pick');
                    const select = row.querySelector('select');
                    select.disabled = !event.target.checked;
                    if (event.target.checked) {
                        const party = Math.max(1, Number(state.adults + state.children) || Number($('guestCount').value || 1));
                        select.value = String(Math.min(party, select.options.length));
                    }
                }
                refreshActivityTotal();
            });
            function activitiesLocked() {
                return state.kind === 'exclusive' || state.stay === 'hour' || !pickedUnits().length;
            }
            function paintActCard(row) {
                const box = row.querySelector('input[type="checkbox"]');
                const button = row.querySelector('[data-act-toggle]');
                const on = box.checked;
                const full = row.classList.contains('is-full') || box.disabled;
                const locked = activitiesLocked();
                row.classList.toggle('is-picked', on && !full);
                row.classList.toggle('is-locked', locked && !full);
                button.disabled = full || locked;
                button.className = 'lp-btn ' + (on && !full ? 'lp-btn-sand' : 'lp-btn-navy');
                button.innerHTML = full
                    ? '<i class="bi bi-lock"></i> Fully booked'
                    : (on ? '<i class="bi bi-check-lg"></i> Added' : '<i class="bi bi-' + (locked ? 'lock' : 'plus-lg') + '"></i> Add');
                button.title = full ? 'This activity is full on your check-in day' : (locked ? 'Add a room or cottage first' : (on ? 'Press again to remove' : ''));
                button.setAttribute('aria-pressed', on && !full ? 'true' : 'false');
            }
            document.getElementById('activityPicks')?.addEventListener('click', (event) => {
                const row = event.target.closest('.lp-act-card');
                if (!row) return;
                if (row.classList.contains('is-full')) {
                    event.preventDefault();
                    event.stopPropagation();
                    return;
                }
                if (event.target.closest('[data-act-toggle]')) {
                    const box = row.querySelector('input[type="checkbox"]');
                    if (box.disabled || activitiesLocked()) return;
                    box.checked = !box.checked;
                    box.dispatchEvent(new Event('change', { bubbles: true }));
                } else if (event.target.closest('[data-act-details]')) {
                    const more = row.querySelector('.lp-act-more');
                    more.hidden = !more.hidden;
                    event.target.closest('[data-act-details]').setAttribute('aria-expanded', more.hidden ? 'false' : 'true');
                }
            });
            document.getElementById('roomList')?.addEventListener('click', (event) => {
                const row = event.target.closest('.lp-room-row.is-unavailable');
                if (!row) return;
                event.preventDefault();
                event.stopPropagation();
            }, true);
            function applyActivities(list) {
                if (list.length && activitiesLocked()) {
                    state.pendingActs = list;
                    refreshActivityTotal();
                    return;
                }
                list.forEach(([id, people]) => {
                    const box = document.querySelector('#activityPicks input[value="' + String(id).replace(/[^0-9]/g, '') + '"]');
                    if (!box || box.disabled) return;
                    box.checked = true;
                    const select = box.closest('.lp-activity-pick').querySelector('select');
                    select.disabled = false;
                    if (people && select.querySelector('option[value="' + Number(people) + '"]')) select.value = String(Number(people));
                });
                refreshActivityTotal();
            }
            const presetActivity = new URLSearchParams(window.location.search).get('activity');
            if (presetActivity) state.pendingActs = [[presetActivity, 0]];
            let CHECK_IN_LABEL = @json(\Carbon\Carbon::createFromFormat('H:i', \App\Support\BookingRules::checkInTime())->format('g:i A'));
            let CHECK_OUT_LABEL = @json(\Carbon\Carbon::createFromFormat('H:i', \App\Support\BookingRules::checkOutTime())->format('g:i A'));
            function syncPartySteppers() {
                const aEl = $('payAdults');
                const cEl = $('payChildren');
                if (!aEl || !cEl) return;
                const aMin = Number(aEl.min || 1);
                const aMax = Number(aEl.max || aMin);
                const aVal = Number(aEl.value || aMin);
                const cMin = Number(cEl.min || 0);
                const cMax = Number(cEl.max || 0);
                const cVal = Number(cEl.value || 0);
                const setBtn = (id, off) => {
                    const b = $(id);
                    if (!b) return;
                    b.disabled = off;
                    b.style.opacity = off ? '0.4' : '1';
                    b.style.cursor = off ? 'not-allowed' : 'pointer';
                };
                setBtn('payAdultsMinus', aVal <= aMin);
                setBtn('payAdultsPlus', aVal >= aMax);
                setBtn('payChildrenMinus', cVal <= cMin);
                setBtn('payChildrenPlus', cVal >= cMax);
            }
            function fillChildren(want) {
                const aEl = $('payAdults');
                const cEl = $('payChildren');
                const aMin = Number(aEl.min || 1);
                const adultCap = Number(aEl.dataset.cap || 1);
                const childCap = Number(aEl.dataset.children || 0);
                const clampedAdults = Math.min(adultCap, Math.max(aMin, parseInt(aEl.value || String(aMin), 10) || aMin));
                aEl.value = String(clampedAdults);
                const room = Math.max(0, childCap + adultCap - clampedAdults);
                cEl.min = '0';
                cEl.max = String(room);
                cEl.value = String(Math.min(Math.max(0, parseInt(want, 10) || 0), room));
                syncPartySteppers();
            }
            function paintParty() {
                const aEl = $('payAdults');
                const cEl = $('payChildren');
                const aMin = Number(aEl.min || 1);
                const aMax = Number(aEl.max || aMin);
                const cMax = Number(cEl.max || 0);
                const adults = Math.min(aMax, Math.max(aMin, parseInt(aEl.value || String(aMin), 10) || aMin));
                const children = Math.min(cMax, Math.max(0, parseInt(cEl.value || '0', 10) || 0));
                aEl.value = String(adults);
                cEl.value = String(children);
                const total = adults + children;
                state.adults = adults;
                state.children = children;
                $('bookGuests').value = total;
                $('bookAdults').value = adults;
                $('bookChildren').value = children;
                $('payParty').textContent = 'Guests: ' + adults + (adults === 1 ? ' adult' : ' adults')
                    + (children > 0 ? ', ' + children + (children === 1 ? ' child' : ' children') : '')
                    + ' (' + total + (total === 1 ? ' guest' : ' guests') + ').';
                if (state.kind === 'exclusive') state.party = String(total);
                else if ($('guestCount').querySelector('option[value="' + total + '"]')) $('guestCount').value = String(total);
                const extraRuleBanner = $('extraGuestRuleBanner');
                const extraRuleBannerText = $('extraGuestRuleBannerText');
                if (extraRuleBanner && extraRuleBannerText) {
                    const ruleUnits = state.kind === 'exclusive' ? [] : pickedUnits().filter((u) => Number(u.extraGuests || 0) > 0);
                    if (ruleUnits.length > 0) {
                        const baseTotalCap = ruleUnits.reduce((s, u) => s + Math.max(Number(u.occupancy || 1), Number(u.adults || 1) + Number(u.children || 0)), 0);
                        const overBase = Math.max(0, total - baseTotalCap);
                        const descriptions = ruleUnits.map((u) => '<strong>' + text(u.name) + '</strong>: ' + text(u.partyLabel || partyCaps(u)));
                        const usedNote = overBase > 0
                            ? ' <span style="display:inline-block;margin-left:4px;padding:1px 7px;border-radius:999px;background:#0284c7;color:#fff;font-weight:700;font-size:11px;">Using ' + overBase + ' extra ' + (overBase === 1 ? 'slot' : 'slots') + '</span>'
                            : '';
                        extraRuleBannerText.innerHTML = descriptions.join(' · ') + usedNote;
                        extraRuleBanner.hidden = false;
                        const ageRules = ruleUnits
                            .filter((u) => u.extraMaxAge !== null && u.extraMaxAge !== undefined && u.extraMaxAge !== '')
                            .map((u) => ({ name: u.name, maxAge: Number(u.extraMaxAge), extraSlots: Number(u.extraGuests || 0), baseCap: Math.max(Number(u.occupancy || 1), Number(u.adults || 1) + Number(u.children || 0)) }));
                        window.__bookingExtraGuestContext = { total, adults, children, overBase, ageRules };
                    } else {
                        extraRuleBanner.hidden = true;
                        window.__bookingExtraGuestContext = null;
                    }
                }
                syncPartySteppers();
                if (typeof refreshActivityTotal === 'function') refreshActivityTotal();
                window.dispatchEvent(new CustomEvent('booking:party-changed'));
            }
            function fillParty(caps, least, guests) {
                const aEl = $('payAdults');
                const adultCap = Math.max(least, Number(caps.adults) || least);
                const childCap = Math.max(0, Number(caps.children) || 0);
                const wanted = Math.max(least, Number(guests) || least);
                const adults = Math.min(adultCap, Math.max(least, state.adults > 0 ? state.adults : wanted));
                aEl.dataset.cap = String(adultCap);
                aEl.dataset.children = String(childCap);
                aEl.min = String(least);
                aEl.max = String(adultCap);
                aEl.value = String(adults);
                fillChildren(state.adults > 0 ? state.children : 0);
                paintParty();
            }
            $('payAdults').addEventListener('change', () => { fillChildren($('payChildren').value); paintParty(); });
            $('payAdults').addEventListener('input', () => { if ($('payAdults').value !== '') { fillChildren($('payChildren').value); paintParty(); } });
            $('payChildren').addEventListener('change', paintParty);
            $('payChildren').addEventListener('input', () => { if ($('payChildren').value !== '') paintParty(); });
            $('payAdultsMinus')?.addEventListener('click', () => {
                const aEl = $('payAdults');
                aEl.value = String(Math.max(Number(aEl.min || 1), (parseInt(aEl.value || '1', 10) || 1) - 1));
                fillChildren($('payChildren').value);
                paintParty();
            });
            $('payAdultsPlus')?.addEventListener('click', () => {
                const aEl = $('payAdults');
                aEl.value = String(Math.min(Number(aEl.max || 1), (parseInt(aEl.value || '1', 10) || 1) + 1));
                fillChildren($('payChildren').value);
                paintParty();
            });
            $('payChildrenMinus')?.addEventListener('click', () => {
                const cEl = $('payChildren');
                cEl.value = String(Math.max(0, (parseInt(cEl.value || '0', 10) || 0) - 1));
                paintParty();
            });
            $('payChildrenPlus')?.addEventListener('click', () => {
                const cEl = $('payChildren');
                cEl.value = String(Math.min(Number(cEl.max || 0), (parseInt(cEl.value || '0', 10) || 0) + 1));
                paintParty();
            });
            function reviewRow(image, icon, title, lines, price, note, removeId, removeKind = 'unpick') {
                return '<article class="lp-recap-item">'
                    + (image ? '<img src="' + text(image) + '" alt="">' : '<div class="lp-recap-ph"><i class="bi ' + icon + '"></i></div>')
                    + '<div class="lp-recap-info"><h4>' + text(title) + '</h4>' + lines.map((line) => '<p>' + line + '</p>').join('') + '</div>'
                    + '<div class="lp-recap-price"><strong>' + price + '</strong>' + (note ? '<span>' + text(note) + '</span>' : '')
                    + (removeId ? '<button type="button" class="lp-pick-link" data-' + removeKind + '="' + text(removeId) + '">Remove</button>' : '')
                    + '</div></article>';
            }
            function paintReviewActivities() {
                const acts = pickedActivities();
                $('reviewActivitiesWrap').hidden = !acts.length;
                $('reviewActivities').innerHTML = acts.map((act) => reviewRow('', 'bi-compass', act.title,
                    [act.people + (act.people === 1 ? ' person' : ' people') + ' · ' + pretty(state.inn)],
                    act.price > 0 ? peso(act.price * act.people) : 'Included',
                    act.price > 0 ? peso(act.price) + ' × ' + act.people : '', act.id, 'unact')).join('');
                return acts;
            }
            function paintReviewUnits(units, hours) {
                const row = (unit) => reviewRow(unit.image, 'bi-image', unit.name,
                    [text(unit.variant + ' ' + unit.type), '<i class="bi bi-people"></i> ' + partyCaps(unit)],
                    peso(unit.total),
                    state.stay === 'hour' ? peso(unit.hour) + ' × ' + hours + 'h' : peso(unit.night) + ' × ' + stayLength(),
                    units.length > 1 ? unit.id : '');
                const rooms = units.filter((unit) => unit.kind !== 'cottage');
                const cottages = units.filter((unit) => unit.kind === 'cottage');
                $('reviewRoomsWrap').hidden = !rooms.length;
                $('reviewUnitsHead').textContent = rooms.length === 1 ? 'Room' : 'Rooms';
                $('reviewUnits').innerHTML = rooms.map(row).join('');
                $('reviewCottagesWrap').hidden = !cottages.length;
                $('reviewCottagesHead').textContent = cottages.length === 1 ? 'Cottage' : 'Cottages';
                $('reviewCottages').innerHTML = cottages.map(row).join('');
                $('editRoom').hidden = !rooms.length;
                $('editCottage').hidden = rooms.length > 0;
            }
            function paintPayItems(items) {
                $('payItems').innerHTML = items.map(([name, amount]) => '<li><span>' + text(name) + '</span><strong>' + amount + '</strong></li>').join('');
            }
            function openReview() {
                if (state.kind === 'exclusive') { openExclusivePay(); return; }
                const units = pickedUnits();
                if (!units.length) { openRooms(); return; }
                const hours = hoursChosen();
                useExclusiveForm(false);
                $('bookUnitInputs').innerHTML = units.map((unit) => '<input type="hidden" name="units[]" value="' + text(unit.id) + '">').join('');
                $('bookDate').value = state.inn;
                $('bookOut').value = state.stay === 'night' ? state.out : '';
                $('bookStay').value = state.stay;
                $('bookHours').value = hours;
                $('bookHourStart').value = $('hourStart').value;
                $('reviewDates').textContent = stayDates();
                paintReviewUnits(units, hours);
                const acts = paintReviewActivities();
                const stayMult = state.stay === 'hour'
                    ? Math.max(1, Number(hours || 1))
                    : Math.max(1, (state.inn && state.out ? nightsBetween(state.inn, state.out) : 1));
                const combinedRate = Math.round(units.reduce((sum, unit) => sum + Number(state.stay === 'hour' ? (unit.hour || 0) : (unit.night || 0)), 0) * 100) / 100;
                const base = Math.round(combinedRate * stayMult * 100) / 100;
                const unitPrefix = units.length === 1
                    ? (units[0].kind === 'cottage' ? 'Cottage' : 'Room')
                    : (units.every((u) => u.kind === 'cottage') ? 'Cottages' : (units.every((u) => u.kind !== 'cottage') ? 'Rooms' : 'Rooms and cottages'));
                const label = unitPrefix + ' (' + peso(combinedRate) + ' × ' + stayLength() + ')';
                $('reviewBaseLabel').textContent = label;
                $('payBaseLabel').textContent = label;
                $('payTotal').dataset.base = String(base);
                const caps = units.reduce((sum, unit) => {
                    const extraGuests = Math.max(0, Number(unit.extraGuests || 0));
                    const hasAgeCap = unit.extraMaxAge !== null && unit.extraMaxAge !== undefined && unit.extraMaxAge !== '';
                    const adultUnitCap = Math.max(1, Number(unit.adults || unit.occupancy || 1)) + (hasAgeCap ? 0 : extraGuests);
                    const childUnitCap = Math.max(0, Number(unit.children || 0)) + (hasAgeCap ? extraGuests : 0);
                    return {
                        adults: sum.adults + adultUnitCap,
                        children: sum.children + childUnitCap,
                        extraGuests: sum.extraGuests + extraGuests,
                    };
                }, { adults: 0, children: 0, extraGuests: 0 });
                fillParty(caps, units.length, $('guestCount').value);
                const extraParts = units.filter((u) => u.extraRuleLabel).map((u) => u.name + ' (' + u.extraRuleLabel + ')');
                $('partyHint').textContent = 'Your ' + (units.length === 1 ? 'choice fits' : 'choices fit') + ' up to ' + caps.adults + (caps.adults === 1 ? ' adult' : ' adults')
                    + (caps.children > 0 ? ' and ' + caps.children + (caps.children === 1 ? ' child' : ' children') : '')
                    + (extraParts.length > 0 ? ' — includes add-on: ' + extraParts.join(', ') + '.' : '. Children can also use any free adult places.')
                    + (units.length > 1 ? ' Each room or cottage needs at least one adult.' : '');
                paintPayItems(units.map((unit) => [unit.name + ' · ' + stayLength(), peso(unit.total)])
                    .concat(acts.map((act) => [act.title + ' · ' + act.people + (act.people === 1 ? ' person' : ' people'), act.price > 0 ? peso(act.price * act.people) : 'Included'])));
                window.__bookingPickedUnits = units;
                window.dispatchEvent(new CustomEvent('booking:units-changed'));
                refreshActivityTotal();
                show(3, 'review');
            }
            ['reviewUnits', 'reviewCottages'].forEach((id) => $(id).addEventListener('click', (event) => {
                const remove = event.target.closest('[data-unpick]');
                if (!remove) return;
                togglePick(remove.dataset.unpick);
                openReview();
            }));
            $('reviewActivities').addEventListener('click', (event) => {
                const remove = event.target.closest('[data-unact]');
                if (!remove) return;
                const box = Array.from(document.querySelectorAll('#activityPicks input[type="checkbox"]')).find((input) => input.value === remove.dataset.unact);
                if (box) {
                    box.checked = false;
                    const row = box.closest('.lp-activity-pick');
                    const people = row.querySelector('select');
                    if (people) people.disabled = true;
                    if (row.classList.contains('lp-act-card')) paintActCard(row);
                }
                refreshActivityTotal();
                if (state.kind === 'exclusive') openExclusivePay(); else openReview();
            });
            function openExclusivePay() {
                const quote = resortQuote();
                if (state.stay !== 'night' || !state.out || quote.blocked || !quote.units) return;
                const guests = partySize();
                state.party = String(guests);
                useExclusiveForm(true);
                $('bookUnitInputs').innerHTML = '';
                $('bookCheckIn').value = state.inn;
                $('bookOut').value = state.out;
                $('bookGuests').value = guests;
                $('reviewDates').textContent = stayDates();
                $('reviewRoomsWrap').hidden = false;
                $('reviewCottagesWrap').hidden = true;
                $('reviewUnitsHead').textContent = 'Your booking';
                $('reviewUnits').innerHTML = reviewRow('', 'bi-stars', EXCLUSIVE_TITLE,
                    [text(EXCLUSIVE_INFO || ('All ' + quote.units + ' rooms and cottages, private for your group.'))],
                    peso(quote.total), quote.nights + (quote.nights === 1 ? ' night' : ' nights'), '');
                refreshActivityTotal();
                paintReviewActivities();
                const label = 'Full resort (' + peso(EXCLUSIVE_NIGHT) + ' × ' + quote.nights + (quote.nights === 1 ? ' night' : ' nights') + ')';
                $('reviewBaseLabel').textContent = label;
                $('payBaseLabel').textContent = label;
                $('payTotal').dataset.base = String(Math.round(EXCLUSIVE_NIGHT * quote.nights * 100) / 100);
                state.adults = 0;
                fillParty({ adults: VISITOR_CAP, children: 0 }, 1, guests);
                $('partyHint').textContent = 'Up to ' + VISITOR_CAP + ' guests, the resort’s daily visitor cap.';
                paintPayItems([[EXCLUSIVE_TITLE + ' · ' + label, peso(quote.total)], ['All activities', 'Free']]);
                window.__bookingPickedUnits = units;
                window.dispatchEvent(new CustomEvent('booking:units-changed'));
                refreshActivityTotal();
                show(3, 'review');
            }
            function openPayment() {
                if (typeof window.__validateGuestManifestBeforePayment === 'function') {
                    const gmRes = window.__validateGuestManifestBeforePayment();
                    if (gmRes && !gmRes.valid) return;
                }
                const discSel = $('bookDiscountSelect');
                const discOpt = discSel?.selectedOptions?.[0];
                if (discOpt && discOpt.value) {
                    const chk = syncDiscountVerificationUI(discOpt);
                    if (!chk.ready) {
                        const errEl = $('bookDiscountError');
                        if (errEl) { errEl.textContent = chk.error; errEl.hidden = false; }
                        $('bookDiscountBox')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return;
                    }
                }
                if (document.body.dataset.signedIn !== '1') { openLoginModal(null, bookingReturn('pay')); return; }
                const bookFormEl = $('lpBookForm');
                if (bookFormEl) {
                    if (state.kind === 'exclusive') {
                        bookFormEl.dataset.bookingCategory = 'exclusive';
                    } else {
                        const pickedObjs = state.picked.map((id) => UNITS.find((u) => String(u.id) === String(id))).filter(Boolean);
                        const allCottages = pickedObjs.length > 0 && pickedObjs.every((u) => u.kind === 'cottage');
                        bookFormEl.dataset.bookingCategory = allCottages ? 'cottage' : 'room';
                    }
                }
                show(4, 'pay');
                if (typeof showPayPanels === 'function') showPayPanels(bookFormEl);
                document.querySelector('[data-panel="4"]')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            $('pickContinue').addEventListener('click', openReview);
            $('reviewContinue').addEventListener('click', openPayment);
            $('reviewBack').addEventListener('click', () => { if (state.kind === 'exclusive') show(1); else openRooms(); });
            $('payBack').addEventListener('click', () => show(3, 'review'));
            $('lpBookForm').addEventListener('keydown', (event) => {
                if (event.key === 'Enter' && event.target.matches('input') && state.view !== 'pay') event.preventDefault();
            });
            $('stayToggle').addEventListener('click', (event) => {
                const button = event.target.closest('[data-stay]');
                if (!button) return;
                state.stay = button.dataset.stay;
                state.out = null;
                if (state.kind === 'exclusive') {
                    state.kind = state.pinned && lockedUnit() ? (lockedUnit().kind === 'cottage' ? 'cottage' : 'room') : 'room';
                    state.kindPicked = state.pinned;
                }
                paintModes();
                $('hourBox').hidden = state.stay !== 'hour';
                $('labelOutWrap').hidden = state.stay === 'hour';
                if (!$('datePop').hidden) openDates('in'); else paint();
                if (state.inn) refreshLiveAvailability();
            });
            $('hourStart').addEventListener('change', () => { fillHourEnd(); paint(); if (state.inn) refreshLiveAvailability(); });
            $('hourEnd').addEventListener('change', () => { $('hourCount').value = $('hourEnd').value; paint(); if (state.inn) refreshLiveAvailability(); });
            $('openIn').addEventListener('click', () => {
                if (!$('datePop').hidden && dateTarget === 'in') closeDates(); else openDates('in');
            });
            let noticeTimer = null;
            function hideCheckInNotice() {
                clearTimeout(noticeTimer);
                $('outNotice').hidden = true;
                $('openIn').classList.remove('is-attention');
            }
            function askCheckInFirst() {
                closeDates();
                $('outNotice').hidden = false;
                $('openIn').classList.remove('is-attention');
                void $('openIn').offsetWidth;
                $('openIn').classList.add('is-attention');
                $('openIn').focus();
                clearTimeout(noticeTimer);
                noticeTimer = setTimeout(hideCheckInNotice, 4000);
            }
            $('openIn').addEventListener('click', hideCheckInNotice);
            $('openOut').addEventListener('click', () => {
                if (!state.inn) { askCheckInFirst(); return; }
                if (!$('datePop').hidden && dateTarget === 'out') closeDates(); else openDates('out');
            });
            $('datePopClose').addEventListener('click', closeDates);
            $('datePopClear').addEventListener('click', () => { state.inn = null; state.out = null; openDates('in'); });
            document.addEventListener('click', (event) => {
                if (!event.target.isConnected) return;
                if (!$('datePop').hidden && !$('dateArea').contains(event.target)) closeDates();
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !$('datePop').hidden) { closeDates(); $(dateTarget === 'out' ? 'openOut' : 'openIn').focus(); }
            });
            $('calPrev').addEventListener('click', () => { state.cursor = new Date(state.cursor.getFullYear(), state.cursor.getMonth() - 1, 1); paint(); });
            $('calNext').addEventListener('click', () => { state.cursor = new Date(state.cursor.getFullYear(), state.cursor.getMonth() + 1, 1); paint(); });
            function closeBookMenus() {
                document.querySelectorAll('#bookFilters .lp-style-menu').forEach((menu) => { menu.hidden = true; });
                document.querySelectorAll('#bookFilters .lp-style-pick .lp-style-trigger').forEach((trigger) => trigger.setAttribute('aria-expanded', 'false'));
            }
            document.querySelectorAll('#bookFilters .lp-style-pick').forEach((pick) => {
                const trigger = pick.querySelector('.lp-style-trigger');
                const menu = pick.querySelector('.lp-style-menu');
                trigger.addEventListener('click', (event) => {
                    event.stopPropagation();
                    const open = menu.hidden;
                    closeBookMenus();
                    if (open) {
                        menu.hidden = false;
                        trigger.setAttribute('aria-expanded', 'true');
                    }
                });
            });
            document.addEventListener('click', (event) => {
                if (!event.target.closest('#bookFilters')) closeBookMenus();
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') closeBookMenus();
            });
            document.querySelectorAll('#bookFilters [data-style]').forEach((button) => {
                button.addEventListener('click', (event) => {
                    event.stopPropagation();
                    if (!state.inn) return;
                    const kind = button.dataset.kind;
                    const style = button.dataset.style;
                    if (kind === 'cottage') state.cottageStyle = style;
                    else state.roomStyle = style;
                    state.kind = kind;
                    state.kindPicked = true;
                    state.actsView = false;
                    closeBookMenus();
                    renderRooms();
                });
            });
            $('actsTab').addEventListener('click', () => {
                closeBookMenus();
                state.actsView = !state.actsView;
                renderRooms();
            });
            $('actsToRooms').addEventListener('click', () => {
                state.actsView = false;
                renderRooms();
                $('bookFilters').scrollIntoView({ block: 'start', behavior: 'smooth' });
            });
            $('exclusiveStart').addEventListener('click', () => {
                state.kind = 'exclusive';
                state.kindPicked = true;
                state.pinned = false;
                paintPinned();
                if (state.stay === 'hour') {
                    state.stay = 'night';
                    $('hourBox').hidden = true;
                    $('labelOutWrap').hidden = false;
                }
                if (state.inn && (nightClosed(parse(state.inn)) || fullResortOn(state.inn))) { state.inn = null; state.out = null; }
                if (state.inn && state.out && exclusiveClash(state.inn, state.out)) state.out = null;
                paint();
                paintModes();
                if (state.inn && state.out) openRooms();
            });
            $('checkStay').addEventListener('click', continueFromDates);
            $('editDates').addEventListener('click', () => show(1));
            ['editRoom', 'editCottage'].forEach((id) => $(id).addEventListener('click', () => {
                state.pinned = false;
                paintPinned();
                openRooms();
            }));
            function bookingReturn(step) {
                const exclusive = state.kind === 'exclusive';
                const q = new URLSearchParams({
                    check_in: state.inn || '', check_out: state.out || '', guests: exclusive ? String(partySize()) : $('guestCount').value,
                    stay: state.stay, hours: $('hourCount').value, hour_start: $('hourStart').value, step: step || 'pay'
                });
                if (exclusive) {
                    q.set('exclusive', '1');
                } else {
                    if (state.picked.length) q.set('units', state.picked.join(','));
                    const acts = pickedActivities();
                    if (acts.length) q.set('acts', acts.map((act) => act.id + ':' + act.people).join(','));
                    if (state.adults > 0) {
                        q.set('adults', String(state.adults));
                        q.set('children', String(state.children || 0));
                    }
                    q.set('kind', state.kind === 'cottage' ? 'cottage' : (state.kind === 'all' ? 'all' : 'room'));
                }
                return '/booking?' + q.toString();
            }
            const login = $('loginToBook');
            if (login) login.addEventListener('click', () => openLoginModal(null, bookingReturn('pay')));
            document.querySelectorAll('.lp-step').forEach((btn) => btn.addEventListener('click', () => {
                if (!btn.classList.contains('is-done')) return;
                const step = Number(btn.dataset.goto);
                if (step === 2 && state.pinned) {
                    state.pinned = false;
                    paintPinned();
                    if (state.inn && (state.stay === 'hour' || state.out)) { openRooms(); return; }
                }
                if (step === 3) { show(3, 'review'); return; }
                if (step === 4) { openPayment(); return; }
                show(step);
            }));

            if (params.get('check_in')) state.inn = params.get('check_in');
            if (params.get('check_out')) state.out = params.get('check_out');
            let resortOnArrival = null;
            if (state.inn && (resortOnArrival = fullResortIn(state.inn, state.out && state.out > state.inn ? state.out : iso(new Date(parse(state.inn).getTime() + 86400000))))) {
                state.inn = null;
                state.out = null;
            }
            if (params.get('adults') || params.get('children')) {
                state.adults = Math.max(1, Number(params.get('adults') || 1));
                state.children = Math.max(0, Number(params.get('children') || 0));
                $('guestCount').value = String(Math.max(1, state.adults + state.children));
            } else if (params.get('guests')) {
                $('guestCount').value = params.get('guests');
                state.adults = Math.max(1, Number(params.get('guests') || 2));
                state.children = 0;
            }
            if (params.get('rooms')) state.rooms = Math.max(1, Number(params.get('rooms') || 1));
            const STYLES = ['all', 'normal', 'deluxe'];
            if (STYLES.includes(params.get('room_style'))) state.roomStyle = params.get('room_style');
            if (STYLES.includes(params.get('cottage_style'))) state.cottageStyle = params.get('cottage_style');
            if (params.get('kind') === 'exclusive' || params.get('exclusive') === '1') {
                state.kind = 'exclusive';
                state.kindPicked = true;
                state.party = params.get('guests') || '';
            } else if (params.get('kind') === 'room' || params.get('kind') === 'cottage') {
                state.kind = params.get('kind');
                state.kindPicked = true;
            } else if (params.get('unit') && UNITS.some((unit) => String(unit.id) === String(params.get('unit')))) {
                state.pinned = true;
                const chosen = UNITS.find((unit) => String(unit.id) === String(params.get('unit')));
                state.kind = chosen.kind === 'cottage' ? 'cottage' : 'room';
                state.kindPicked = true;
            } else if (params.get('find') === '1' || params.get('kind') === 'all') {
                state.kind = 'all';
                state.kindPicked = true;
            }
            paintPinned();
            if (params.get('stay') === 'hour') $('stayToggle').querySelector('[data-stay="hour"]')?.click();
            if (params.get('hours')) $('hourCount').value = params.get('hours');
            fillHourStart(params.get('hour_start'));
            const FROM_FORM = @json((bool) old('booking_date'));
            let resumeActs = (params.get('acts') || '').split(',').filter(Boolean).map((pair) => pair.split(':'));
            if (params.get('units')) state.picked = params.get('units').split(',').filter((id) => UNITS.some((unit) => String(unit.id) === id));
            @if(old('booking_date'))
                state.inn = @json(old('booking_date'));
                state.out = @json(old('check_out_date'));
                state.picked = @js(array_map('strval', (array) old('units', old('accommodation_unit_id') ? [old('accommodation_unit_id')] : [])));
                state.adults = Number(@json(old('adults'))) || state.adults;
                state.children = Number(@json(old('children'))) || 0;
                resumeActs = @js(collect((array) old('activity_ids', []))->map(fn($id) => [(string) $id, (string) (old('activity_people')[$id] ?? 1)])->values()->all());
            @endif
            @if(old('check_in_date') && !old('booking_date'))
                state.inn = @json(old('check_in_date'));
                state.out = @json(old('check_out_date'));
                state.kind = 'exclusive';
                state.kindPicked = true;
                state.party = @json((string) old('guests_count'));
            @endif
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                if (state.inn) state.cursor = new Date(parse(state.inn).getFullYear(), parse(state.inn).getMonth(), 1);
            paint();
            paintModes();
            if (resortOnArrival && !DONE) {
                openDates('in');
                showResortAlert(resortOnArrival, true);
            }
            if (!DONE && params.get('exclusive') === '1' && params.get('edit') !== '1' && state.inn && state.out && state.stay !== 'hour') {
                location.replace(exclusivePageUrl());
                return;
            }
            if (DONE) {
                $('doneRef').textContent = DONE;
                if (String(DONE).indexOf('TBRS') === 0) {
                    $('doneNote').textContent = 'Management will review this exclusive request before the whole resort is reserved for your dates. Keep the reference.';
                }
                show(5);
            }
            else if (params.get('edit') === '1') { /* stay on the calendar so the dates can be changed */ }
            else if (state.inn && (state.stay === 'hour' || state.out)) {
                const step = params.get('step');
                const signedIn = document.body.dataset.signedIn === '1';
                paintActivities();
                applyActivities(resumeActs);
                if (state.pinned) {
                    continueFromDates();
                } else {
                    openRooms();
                    const resumeExclusive = step === 'pay' || @json((bool) old('check_in_date'));
                    if (resumeExclusive && state.kind === 'exclusive' && state.stay !== 'hour') {
                        openExclusivePay();
                        if (signedIn && @json((bool) old('check_in_date'))) openPayment();
                    } else if ((step === 'pay' || step === 'review' || FROM_FORM) && state.picked.length) {
                        openReview();
                        if (signedIn && (step === 'pay' || FROM_FORM)) openPayment();
                    }
                }
            }
        })();
    </script>
@endpush