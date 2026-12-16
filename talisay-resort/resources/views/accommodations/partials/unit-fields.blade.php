@php
    $p = $prefix;
    $isEdit = $mode === 'edit';
    $useOld = !$isEdit && !old('_method');
    $val = fn ($key, $default = null) => $useOld ? old($key, $default) : $default;
    $variantOptions = $unitVariants;
    $checkedVariant = $val('variant', $variantOptions->first()?->slug ?? '');
@endphp

@php
    $oldName = (string) $val('unit_number', '');
    $startNumber = $isEdit ? '' : (preg_match('/(\d+)\s*$/', $oldName, $m) ? (int) $m[1] : $nextNumber);
@endphp
<div class="manual-row">
    <label for="{{ $p }}UnitNo">{{ __('Number') }}</label>
    <div class="unit-inline">
        <div class="unit-affix unit-number {{ $kind === 'cottage' ? 'is-cottage' : '' }}" id="{{ $p }}UnitNoWrap">
            <span>{{ $numberPrefix }}</span>
            <input type="number" id="{{ $p }}UnitNo" class="form-control-clean js-unit-no" min="1" step="1" value="{{ $startNumber }}"
                   data-prefix="{{ $numberPrefix }}" data-units='@json($unitNumberMap)' data-ignore="" required>
        </div>
        <span class="manual-hint unit-number-hint m-0" id="{{ $p }}UnitNoHint" aria-live="polite"></span>
    </div>
    <input type="hidden" name="unit_number" id="{{ $p }}UnitNumber" value="{{ $isEdit ? '' : $numberPrefix.' '.$startNumber }}">
</div>

<input type="hidden" name="unit_type" value="{{ $kind }}">

<div class="manual-row">
    <label for="{{ $p }}Variant">{{ __('Variant') }} @if($variantOptions->isNotEmpty())<span class="req-star">*</span>@endif</label>
    <div class="unit-inline" style="width:100%;justify-content:space-between;flex-wrap:wrap;gap:8px;align-items:center;">
        @if($variantOptions->isNotEmpty())
        <select name="variant" id="{{ $p }}Variant" class="form-select-clean js-unit-variant-select" style="flex:1 1 200px;max-width:260px;" required aria-label="{{ __('Variant') }}">
            <option value="" disabled @selected($isEdit || $checkedVariant === '')>{{ __('All variants') }}</option>
            @foreach($variantOptions as $opt)
                <option value="{{ $opt->slug }}" @selected(!$isEdit && $checkedVariant === $opt->slug)>{{ $opt->label }}</option>
            @endforeach
        </select>
        @else
        <select name="variant" id="{{ $p }}Variant" class="form-select-clean js-unit-variant-select" style="flex:1 1 200px;max-width:260px;" aria-label="{{ __('Variant') }}">
            <option value="">{{ __('No active variants yet') }}</option>
        </select>
        @endif
        @if(auth()->user()?->isAdmin() && !$isEdit)
        <button type="button" class="btn-secondary-clean text-xs" style="width:auto;white-space:nowrap;margin-left:auto;"
            onclick="openQuickAddVariantModal('{{ $p }}Variant')">
            <i class="bi bi-plus-lg"></i> {{ __('Add variant') }}
        </button>
        @endif
    </div>
</div>

@if($kind === 'cottage')
<div class="manual-row">
    <label for="{{ $p }}Guests">{{ __('Guests') }} <span class="req-star">*</span></label>
    <div class="unit-inline">
        <div class="unit-affix unit-narrow unit-guests-field">
            <input type="number" name="max_guests" id="{{ $p }}Guests" class="form-control-clean" min="1" max="50" step="1" value="{{ $val('max_guests', 6) }}" aria-label="Guests" required>
            <em>guests</em>
        </div>
        <span class="manual-hint m-0">Most guests allowed in this cottage.</span>
    </div>
</div>
@else
<div class="manual-row">
    <label for="{{ $p }}Adults">{{ __('Guests') }}</label>
    <div class="unit-inline">
        <div class="unit-affix unit-narrow">
            <input type="number" name="max_adults" id="{{ $p }}Adults" class="form-control-clean" min="1" max="50" step="1" value="{{ $val('max_adults', 2) }}" aria-label="Adults" required>
            <em>adults</em>
        </div>
        <div class="unit-affix unit-narrow">
            <input type="number" name="max_children" id="{{ $p }}Children" class="form-control-clean" min="0" max="50" step="1" value="{{ $val('max_children', 0) }}" aria-label="Children" required>
            <em>children</em>
        </div>
        <span class="manual-hint m-0">Standard adults and children included in base rate.</span>
    </div>
</div>
<div class="manual-row manual-row-top">
    <label for="{{ $p }}ExtraGuests">{{ __('Extra guest add-on') }} <span class="text-slate-400 font-normal text-xs">({{ __('optional') }})</span></label>
    <div class="w-full space-y-1.5">
        <div class="unit-inline" style="flex-wrap:wrap;gap:8px;">
            <div class="unit-affix unit-narrow">
                <span>+</span>
                <input type="number" name="extra_guests_allowed" id="{{ $p }}ExtraGuests" class="form-control-clean js-extra-guest-field" data-prefix="{{ $p }}" min="0" max="20" step="1" value="{{ $val('extra_guests_allowed', 0) }}" placeholder="0" aria-label="Extra guests allowed" oninput="syncExtraGuestRulePreview('{{ $p }}')">
                <em>extra</em>
            </div>
            <div class="unit-affix unit-narrow">
                <span>≤</span>
                <input type="number" name="extra_guest_max_age" id="{{ $p }}ExtraMaxAge" class="form-control-clean js-extra-guest-field" data-prefix="{{ $p }}" min="0" max="17" step="1" value="{{ $val('extra_guest_max_age', '') }}" placeholder="Any" aria-label="Max age for extra guests" oninput="syncExtraGuestRulePreview('{{ $p }}')">
                <em>yrs old</em>
            </div>
            <div class="unit-affix unit-narrow">
                <span>₱</span>
                <input type="number" name="extra_guest_fee" id="{{ $p }}ExtraFee" class="form-control-clean js-extra-guest-field" data-prefix="{{ $p }}" min="0" max="100000" step="0.01" value="{{ $val('extra_guest_fee', 0) }}" placeholder="0" aria-label="Fee per extra guest" oninput="syncExtraGuestRulePreview('{{ $p }}')">
                <em>/ extra</em>
            </div>
        </div>
        <div class="manual-hint m-0" id="{{ $p }}ExtraGuestPreview">
            Leave extra = 0 for no add-on. Example: <strong>+2 extra</strong>, <strong>≤ 3 yrs old</strong>, <strong>₱0</strong> allows 2 extra kids aged 3 &amp; below for free.
        </div>
    </div>
</div>
@endif

<div class="manual-row">
    <label for="{{ $p }}Price">{{ __($kind === 'cottage' ? 'Rate' : 'Rates') }} <span class="req-star">*</span></label>
    <div class="{{ $kind === 'cottage' ? 'unit-inline' : 'manual-split' }}">
        <div class="unit-affix">
            <span>₱</span>
            <input type="number" step="0.01" min="1" max="1000000" name="price_per_night" id="{{ $p }}Price" class="form-control-clean" value="{{ $val('price_per_night', '') }}" placeholder="0.00" aria-label="{{ $kind === 'cottage' ? 'Rate per day' : 'Rate per night' }}" @if($kind !== 'cottage') oninput="autoCalcHourlyRate(this, '{{ $p }}Hourly')" @endif required>
            <em>{{ $kind === 'cottage' ? 'per day' : 'per night' }}</em>
        </div>
        @if($kind === 'cottage')
        <span class="manual-hint m-0">Cottages are booked by the day only.</span>
        @else
        <div class="w-full space-y-1.5">
            <div class="unit-affix">
                <span>₱</span>
                <input type="number" step="0.01" min="0" max="1000000" name="price_per_hour" id="{{ $p }}Hourly" class="form-control-clean" value="{{ $val('price_per_hour', '') }}" placeholder="Per-hour rate" aria-label="Rate per hour" required>
                <em>per hour</em>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
                <label class="inline-flex items-center gap-1.5 m-0 cursor-pointer">
                    <input type="checkbox" id="{{ $p }}AutoHourly" class="js-auto-hourly" checked
                        onchange="toggleHourlyAutoMode(this, '{{ $p }}Price', '{{ $p }}Hourly')">
                    <span>{{ __('Auto-calculate (Nightly ÷ 12)') }}</span>
                </label>
                @if(auth()->user()?->isAdmin())
                    <a href="{{ route('utilities.index', ['tab' => 'property']) }}" class="text-sky-600 hover:underline font-semibold" target="_blank" rel="noopener">
                        <i class="bi bi-sliders"></i> {{ __('Hourly settings') }}
                    </a>
                @endif
            </div>
        </div>
        @endif
    </div>
</div>

<div class="manual-row">
    <label for="{{ $p }}FloorArea">{{ __('Floor area') }} <span class="text-slate-400 font-normal text-xs">({{ __('optional') }})</span></label>
    <div class="unit-affix unit-narrow">
        <input type="number" step="0.1" min="1" max="5000" name="floor_area_sqm" id="{{ $p }}FloorArea" class="form-control-clean" value="{{ $val('floor_area_sqm') }}" placeholder="Optional" aria-label="Floor area">
        <em>sqm</em>
    </div>
</div>

<div class="manual-row manual-row-top">
    <label for="{{ $p }}Description">{{ __('Description') }} <span class="text-slate-400 font-normal text-xs">({{ __('optional') }})</span></label>
    <textarea name="description" id="{{ $p }}Description" rows="2" maxlength="1000" class="form-control-clean" placeholder="Optional unit description" aria-label="Description">{{ $val('description') }}</textarea>
</div>

<div class="manual-row manual-row-top">
    <label for="{{ $p }}Amenities">{{ __('Amenities') }} <span class="req-star">*</span></label>
    <div class="unit-amenities" style="position:relative;width:100%;">
        <div class="unit-inline" style="width:100%;justify-content:space-between;flex-wrap:wrap;gap:8px;align-items:flex-start;">
            <div class="amenity-dd js-amenity-dd" style="flex:1 1 200px;max-width:260px;">
                <button type="button" class="amenity-dd-trigger js-amenity-dd-trigger" aria-expanded="false">
                    <span class="amenity-dd-text is-placeholder js-amenity-dd-text">{{ __('Select amenities') }}</span>
                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                </button>
                <div class="amenity-dd-menu js-amenity-dd-menu" hidden>
                    <div class="amenity-dd-head">
                        <span>{{ __('All amenities') }}</span>
                        <div class="amenity-dd-head-actions">
                            <button type="button" class="js-amenity-all">{{ __('Select all') }}</button>
                            <button type="button" class="js-amenity-clear">{{ __('Clear all') }}</button>
                        </div>
                    </div>
                    <div class="amenity-dd-list js-amenity-list">
                        @foreach($amenityItems as $item)
                            <label class="amenity-dd-item">
                                <input type="checkbox" class="js-amenity-check" value="{{ $item->name }}">
                                <span>{{ $item->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
            @if(auth()->user()?->isAdmin())
            <button type="button" class="btn-secondary-clean text-xs" style="width:auto;white-space:nowrap;margin-left:auto;"
                onclick="openQuickAddAmenityModal('{{ $p }}Amenities')">
                <i class="bi bi-plus-lg"></i> {{ __('Add amenity') }}
            </button>
            @endif
        </div>
        <textarea name="amenities" id="{{ $p }}Amenities" rows="1" minlength="2" class="js-amenities" aria-label="Amenities" required style="position:absolute;opacity:0;pointer-events:none;height:1px;width:1px;padding:0;border:0;">{{ $val('amenities') }}</textarea>
    </div>
</div>

<div class="manual-row manual-row-top">
    <label for="{{ $p }}TourVideo">{{ __('360° tour') }}</label>
    <div style="width:100%;">
        @if($isEdit)
            <input type="hidden" name="remove_tour_video" id="editRemoveTourVideo" value="0">
        @endif
        <div class="unit-file-bar" id="{{ $p }}TourFileBar">
            <label for="{{ $p }}TourVideo" class="unit-file-btn">{{ __('Choose File') }}</label>
            <div class="unit-file-list" id="{{ $p }}TourFileList">
                <span class="unit-file-empty">{{ __('No file chosen') }}</span>
            </div>
            <input type="file" name="tour_video" id="{{ $p }}TourVideo" accept="video/mp4,video/webm,video/quicktime,.mov,.m4v" class="unit-file-native">
        </div>
        <span class="manual-hint" id="{{ $p }}TourHint">Optional. MP4, WebM, or MOV, up to 200 MB.</span>
    </div>
</div>

<div class="manual-row manual-row-top">
    <label for="{{ $p }}Photos">{{ __('Photos') }}</label>
    <div style="width:100%;">
        @if($isEdit)
            <div id="editRemovedImagesInputs"></div>
        @endif
        <div class="unit-file-bar" id="{{ $p }}PhotoFileBar">
            <label for="{{ $p }}Photos" class="unit-file-btn">{{ __('Choose Files') }}</label>
            <div class="unit-file-list" id="{{ $p }}PhotoFileList">
                <span class="unit-file-empty">{{ __('No file chosen') }}</span>
            </div>
            <input type="file" name="images[]" id="{{ $p }}Photos" multiple accept="{{ $isEdit ? 'image/*' : 'image/jpeg,image/png,image/webp' }}" class="unit-file-native">
        </div>
        <span class="manual-hint" id="{{ $p }}PhotoHint">Optional. JPG, PNG, or WebP under 5 MB each. You can pick several.</span>
    </div>
</div>
