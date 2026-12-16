@if($section === 'activities')
    <div class="fm-row">
        <label>Title <span class="req-star">*</span></label>
        <input type="text" name="title" value="{{ old('title', $row->title ?? '') }}" class="form-control-clean text-xs" minlength="3" maxlength="80" required placeholder="Activity title" aria-label="Activity title">
    </div>
    <div class="fm-row">
        <label>Description <span class="req-star">*</span></label>
        <textarea name="description" rows="2" minlength="10" maxlength="500" class="form-control-clean text-xs" required placeholder="Description (at least 10 characters)" aria-label="Description">{{ old('description', $row->description ?? '') }}</textarea>
    </div>
    <div class="fm-row">
        <label>Price <span class="req-star">*</span></label>
        <div class="flex items-center gap-2">
            <input type="number" step="0.01" min="0" max="1000000" name="price" value="{{ old('price', $row->price ?? '') }}" class="form-control-clean text-xs" style="max-width: 140px;" required placeholder="0.00" aria-label="Price">
            <span class="text-xs text-slate-400">PHP</span>
        </div>
    </div>
    <div class="fm-row">
        <label>Daily booking limit<span class="hint">Max bookings/spots per day (e.g. 4). Blurs when full.</span></label>
        <input type="number" min="1" max="5000" step="1" name="daily_limit" value="{{ old('daily_limit', $row->daily_limit ?? '') }}" class="form-control-clean text-xs" style="max-width: 160px;" placeholder="Optional" aria-label="Daily booking limit">
    </div>
    <div class="fm-row">
        <label>Guests (optional)<span class="hint">Optional. Most guests per booking.</span></label>
        <input type="number" min="1" max="500" step="1" name="max_guests" value="{{ old('max_guests', $row->max_guests ?? '') }}" class="form-control-clean text-xs" style="max-width: 160px;" placeholder="Optional (no limit)" aria-label="Guests">
    </div>
    <div class="fm-row">
        <label>Photo</label>
        <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control-clean text-xs">
    </div>
    <div class="fm-row">
        <label>Order</label>
        <input type="number" min="0" name="sort_order" value="{{ old('sort_order', $row->sort_order ?? 0) }}" class="form-control-clean text-xs" style="max-width: 120px;">
    </div>
    <div class="fm-row">
        <label>Public site</label>
        <label class="flex items-center gap-2 text-xs font-medium text-slate-600 mb-0">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $row->is_active ?? true) ? 'checked' : '' }}>
            Show this activity
        </label>
    </div>
    <div class="fm-row">
        <label>Booking</label>
        <label class="flex items-center gap-2 text-xs font-medium text-slate-600 mb-0">
            <input type="hidden" name="is_bookable" value="0">
            <input type="checkbox" name="is_bookable" value="1" {{ old('is_bookable', $row->is_bookable ?? true) ? 'checked' : '' }}>
            Guests can add this to a booking
        </label>
    </div>
@elseif($section === 'variants')
    <div class="fm-row">
        <label>Label <span class="req-star">*</span></label>
        <input type="text" name="label" value="{{ old('label', $row->label ?? '') }}" class="form-control-clean text-xs" minlength="2" maxlength="80" required placeholder="Label" aria-label="Variant label">
    </div>
    <div class="fm-row">
        <label>Applies to <span class="req-star">*</span></label>
        <select name="applies_to" class="form-select-clean text-xs" required>
            @foreach(['room' => 'Rooms only', 'cottage' => 'Cottages only', 'both' => 'Rooms and cottages'] as $value => $label)
                <option value="{{ $value }}" @selected(old('applies_to', $row->applies_to ?? 'both') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="fm-row">
        <label>Status</label>
        <label class="flex items-center gap-2 text-xs font-medium text-slate-600 mb-0">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $row->is_active ?? true) ? 'checked' : '' }}>
            Active
        </label>
    </div>
@elseif($section === 'payments')
    @php
        $payCode = is_object($row) ? (string) ($row->code ?? '') : '';
        $payKind = is_object($row) ? (string) ($row->kind ?? '') : 'ewallet';
        $needsAccount = in_array($payKind, ['card', 'ewallet', 'bank', 'online'], true) || in_array($payCode, ['card', 'gcash', 'gotyme'], true);
        $payAccountName = old('account_name', is_object($row) ? (string) ($row->account_name ?? '') : '');
        $payAccountNumber = old('account_number', is_object($row) ? (string) ($row->account_number ?? '') : '');
        if ($payAccountName === '' && $payCode === 'gcash') {
            $payAccountName = setting('gcash_name', '');
        } elseif ($payAccountName === '' && $payCode === 'gotyme') {
            $payAccountName = setting('gotyme_name', '');
        } elseif ($payAccountName === '' && $payCode === 'card') {
            $payAccountName = setting('card_name', \App\Models\PaymentMethod::DEFAULT_CARD_NAME);
        }
        if ($payAccountNumber === '' && $payCode === 'gcash') {
            $payAccountNumber = setting('gcash_number', '');
        } elseif ($payAccountNumber === '' && $payCode === 'gotyme') {
            $payAccountNumber = setting('gotyme_number', '');
        } elseif ($payAccountNumber === '' && $payCode === 'card') {
            $payAccountNumber = setting('card_number', \App\Models\PaymentMethod::DEFAULT_CARD_NUMBER);
        }
        $nameLabel = $payCode === 'card' ? 'Admin cardholder name' : 'Account name';
        $nameHint = $payCode === 'card'
            ? 'The admin cardholder name where client card payments are credited.'
            : 'The name guests send the payment to.';
        $numberLabel = $payCode === 'card' ? 'Admin card number' : 'Account number';
        $numberHint = match ($payCode) {
            'card' => 'The admin card or receiving bank card number where client card payments go automatically.',
            'gcash' => 'GCash mobile number. Guests need this to pay online.',
            'gotyme' => 'GoTyme account or mobile number. Guests need this to pay online.',
            default => 'Mobile number or bank account. Guests need this to pay online.',
        };
        $numberPlaceholder = match ($payCode) {
            'card' => 'e.g. 4532 0198 7654 3210',
            'gotyme' => 'GoTyme account or mobile number',
            default => 'Mobile number',
        };
    @endphp
    <input type="hidden" name="kind" value="{{ $payKind }}">
    <div class="fm-row">
        <label>Name <span class="req-star">*</span></label>
        <input type="text" name="name" value="{{ old('name', $row->name ?? '') }}" class="form-control-clean text-xs" minlength="2" maxlength="80" required placeholder="Method name" aria-label="Method name">
    </div>
    @if($needsAccount)
    <div class="fm-row">
        <label>{{ $nameLabel }} <span class="req-star">*</span><span class="hint">{{ $nameHint }}</span></label>
        <input type="text" name="account_name" value="{{ $payAccountName }}" class="form-control-clean text-xs" minlength="2" maxlength="80" required placeholder="{{ $nameLabel }}" aria-label="{{ $nameLabel }}">
    </div>
    <div class="fm-row">
        <label>{{ $numberLabel }} <span class="req-star">*</span><span class="hint">{{ $numberHint }}</span></label>
        <input type="text" name="account_number" value="{{ $payAccountNumber }}" class="form-control-clean text-xs" minlength="8" maxlength="40" required placeholder="{{ $numberPlaceholder }}" aria-label="{{ $numberLabel }}">
    </div>
    @if($payCode === 'card')
    <div class="fm-row">
        <label>Card settlement</label>
        <div class="text-xs text-slate-500">
            <strong class="text-emerald-700"><i class="bi bi-credit-card-2-front-fill me-1"></i>Automatic direct payment</strong> — When a client pays by card, the payment is processed automatically and credited directly to this admin card.
        </div>
    </div>
    @elseif(in_array($payCode, ['gcash', 'gotyme'], true))
    <div class="fm-row">
        <label>Payment QR code</label>
        <div class="text-xs text-slate-500">
            <strong class="text-emerald-700"><i class="bi bi-qr-code-scan me-1"></i>Auto-generated automatically</strong> — The system creates a live {{ $payCode === 'gotyme' ? 'GoTyme' : 'GCash' }} QR code for every booking with the exact amount.
        </div>
    </div>
    @else
    <div class="fm-row">
        <label>Payment QR code<span class="hint">Optional static QR image for this method.</span></label>
        <div>
            @if(is_object($row) && ($row->qr_path ?? null))
                <img src="{{ '/storage/'.ltrim($row->qr_path, '/') }}" alt="Current QR code" style="width:110px;height:110px;object-fit:contain;border:1px solid rgba(148,163,184,.35);border-radius:10px;background:#fff;margin-bottom:6px;">
                <label class="flex items-center gap-2 text-xs font-medium text-slate-600 mb-1">
                    <input type="checkbox" name="remove_qr" value="1"> Remove this QR code
                </label>
            @endif
            <input type="file" name="qr_image" accept="image/jpeg,image/png,image/webp" class="form-control-clean text-xs">
        </div>
    </div>
    @endif
    @endif
    <div class="fm-row">
        <label>Guest instructions <span class="req-star">*</span></label>
        <textarea name="instructions" rows="2" minlength="5" maxlength="400" class="form-control-clean text-xs" required placeholder="Payment instructions" aria-label="Guest instructions">{{ old('instructions', $row->instructions ?? '') }}</textarea>
    </div>
    <div class="fm-row">
        <label>Booking page</label>
        <label class="flex items-center gap-2 text-xs font-medium text-slate-600 mb-0">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $row->is_active ?? true) ? 'checked' : '' }}>
            Offer this method to guests
        </label>
    </div>
@elseif($section === 'replies')
    <div class="fm-row">
        <label>Keywords <span class="req-star">*</span><span class="hint">Words a guest might type. Separate more than one with a comma.</span></label>
        <input type="text" name="keyword" value="{{ old('keyword', $row->keyword ?? '') }}" class="form-control-clean text-xs" minlength="2" maxlength="255" required placeholder="Keywords (comma-separated)" aria-label="Keywords">
    </div>
    <div class="fm-row">
        <label>Topic <span class="req-star">*</span></label>
        <select name="category" class="form-select-clean text-xs" required>
            @foreach(['rates' => 'Rates', 'hours' => 'Hours', 'policies' => 'Policies', 'directions' => 'Directions', 'facilities' => 'Facilities', 'booking_help' => 'Booking help', 'general' => 'General'] as $value => $label)
                <option value="{{ $value }}" @selected(old('category', $row->category ?? 'general') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="fm-row">
        <label>Reply <span class="req-star">*</span><span class="hint">The answer the chatbot gives when a message matches the keywords.</span></label>
        <textarea name="response" rows="4" minlength="5" maxlength="2000" class="form-control-clean text-xs" required placeholder="Bot response" aria-label="Reply">{{ old('response', $row->response ?? '') }}</textarea>
    </div>
    <div class="fm-row">
        <label>Chatbot</label>
        <label class="flex items-center gap-2 text-xs font-medium text-slate-600 mb-0">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $row->is_active ?? true) ? 'checked' : '' }}>
            Use this reply
        </label>
    </div>
@elseif($section === 'discounts')
    @php
        $discPresets = \App\Models\Discount::standardPresets();
        $discPresetMap = [];
        foreach ($discPresets as $grpItems) {
            foreach ($grpItems as $pName => $pCfg) {
                $discPresetMap[$pName] = $pCfg;
            }
        }
        $selectedDiscName = old('name', $row->name ?? '');
    @endphp
    @php
        $isCustomDiscName = $selectedDiscName !== '' && ! array_key_exists($selectedDiscName, $discPresetMap);
        $oldCustomName = old('custom_name', $isCustomDiscName ? $selectedDiscName : '');
        $selectDiscVal = old('name') === '__custom__' || $isCustomDiscName ? '__custom__' : $selectedDiscName;
    @endphp
    <div class="fm-row">
        <label>Discount name <span class="req-star">*</span><span class="hint">Choose a standard discount or add a new custom name.</span></label>
        <div class="space-y-2 w-full">
            <select name="name" class="form-select-clean text-xs" required aria-label="Discount name"
                data-discount-presets='@json($discPresetMap)'
                onchange="(function(sel){
                    var form = sel.closest('form');
                    if (!form) return;
                    var customWrap = form.querySelector('[data-custom-discount-wrap]');
                    var customInput = form.querySelector('input[name=&quot;custom_name&quot;]');
                    var isCustom = sel.value === '__custom__';
                    if (customWrap) customWrap.hidden = !isCustom;
                    if (customInput) {
                        customInput.disabled = !isCustom;
                        customInput.required = isCustom;
                        if (isCustom) customInput.focus();
                    }
                    if (isCustom) {
                        var reqCustom = form.querySelector('input[type=&quot;checkbox&quot;][name=&quot;requires_id&quot;]');
                        if (reqCustom) reqCustom.dispatchEvent(new Event('change'));
                        return;
                    }
                    var map = {};
                    try { map = JSON.parse(sel.getAttribute('data-discount-presets') || '{}'); } catch (e) {}
                    var cfg = map[sel.value];
                    if (!cfg) return;
                    var typeEl = form.querySelector('select[name=&quot;type&quot;]');
                    var valEl = form.querySelector('input[name=&quot;value&quot;]');
                    var descEl = form.querySelector('textarea[name=&quot;description&quot;]');
                    var reqEl = form.querySelector('input[type=&quot;checkbox&quot;][name=&quot;requires_id&quot;]');
                    if (typeEl && cfg.type) { typeEl.value = cfg.type; typeEl.dispatchEvent(new Event('change')); }
                    if (valEl && cfg.value !== undefined) valEl.value = cfg.value;
                    if (descEl && cfg.description) descEl.value = cfg.description;
                    if (reqEl) {
                        reqEl.checked = !!cfg.requires_id;
                        reqEl.dispatchEvent(new Event('change'));
                    }
                })(this)">
                <option value="" disabled @selected($selectDiscVal === '')>Select discount...</option>
                <option value="__custom__" @selected($selectDiscVal === '__custom__')>+ Add new / custom discount name</option>
                @foreach($discPresetMap as $presetName => $presetCfg)
                    <option value="{{ $presetName }}" @selected($selectDiscVal === $presetName)>{{ $presetName }}</option>
                @endforeach
            </select>
            <div data-custom-discount-wrap @if($selectDiscVal !== '__custom__') hidden @endif>
                <input type="text" name="custom_name" value="{{ $oldCustomName }}"
                    class="form-control-clean text-xs w-full" maxlength="120"
                    placeholder="Enter new discount name" aria-label="Custom discount name"
                    oninput="(function(inp){ var f=inp.closest('form'); var r=f?f.querySelector('input[type=checkbox][name=requires_id]'):null; if(r) r.dispatchEvent(new Event('change')); })(this)"
                    @disabled($selectDiscVal !== '__custom__') @required($selectDiscVal === '__custom__')>
            </div>
        </div>
    </div>
    @php
        $discTypeVal = old('type', $row->type ?? 'percent');
        $isPctDisc = $discTypeVal === 'percent';
        $rawDiscVal = old('value', $row->value ?? '');
        if ($rawDiscVal !== '' && is_numeric($rawDiscVal)) {
            $rawDiscVal = rtrim(rtrim(number_format((float) $rawDiscVal, 2, '.', ''), '0'), '.');
        }
    @endphp
    <div class="fm-row">
        <label>Discount type <span class="req-star">*</span></label>
        <select name="type" class="form-select-clean text-xs" required
            onchange="(function(sel){
                var form = sel.closest('form');
                if (!form) return;
                var isPct = sel.value === 'percent';
                var lbl = form.querySelector('[data-disc-val-label]');
                var hint = form.querySelector('[data-disc-val-hint]');
                var prefix = form.querySelector('[data-disc-val-prefix]');
                var suffix = form.querySelector('[data-disc-val-suffix]');
                var inp = form.querySelector('input[name=&quot;value&quot;]');
                if (lbl) lbl.textContent = isPct ? 'Percentage (%)' : 'Fixed amount (₱)';
                if (hint) hint.textContent = isPct ? 'Enter a percentage from 1 to 100.' : 'Enter a fixed peso discount amount.';
                if (prefix) prefix.hidden = isPct;
                if (suffix) suffix.hidden = !isPct;
                if (inp) {
                    inp.max = isPct ? '100' : '1000000';
                    inp.step = isPct ? '1' : '0.01';
                    inp.placeholder = isPct ? 'Percentage (1–100)' : 'Peso amount';
                    inp.style.paddingLeft = isPct ? '' : '2rem';
                    inp.style.paddingRight = isPct ? '2.25rem' : '';
                    var num = parseFloat(inp.value);
                    if (isPct && !isNaN(num) && num > 100) inp.value = '100';
                }
            })(this)">
            <option value="percent" @selected($isPctDisc)>Percentage (%)</option>
            <option value="fixed" @selected(! $isPctDisc)>Fixed amount (₱)</option>
        </select>
    </div>
    <div class="fm-row">
        <label>
            <span data-disc-val-label>{{ $isPctDisc ? 'Percentage (%)' : 'Fixed amount (₱)' }}</span> <span class="req-star">*</span>
            <span class="hint" data-disc-val-hint>{{ $isPctDisc ? 'Enter a percentage from 1 to 100.' : 'Enter a fixed peso discount amount.' }}</span>
        </label>
        <div class="relative w-full">
            <span data-disc-val-prefix @if($isPctDisc) hidden @endif
                style="position:absolute;left:0.75rem;top:50%;transform:translateY(-50%);pointer-events:none;font-weight:700;font-size:0.8rem;color:#94a3b8;">₱</span>
            <input type="number" name="value"
                step="{{ $isPctDisc ? '1' : '0.01' }}"
                min="0.01"
                max="{{ $isPctDisc ? '100' : '1000000' }}"
                value="{{ $rawDiscVal }}"
                class="form-control-clean text-xs w-full"
                style="{{ $isPctDisc ? 'padding-right:2.25rem;' : 'padding-left:2rem;' }}"
                required
                placeholder="{{ $isPctDisc ? 'Percentage (1–100)' : 'Peso amount' }}"
                aria-label="Discount value"
                oninput="(function(inp){
                    var form = inp.closest('form');
                    var typeEl = form ? form.querySelector('select[name=&quot;type&quot;]') : null;
                    var isPct = !typeEl || typeEl.value === 'percent';
                    if (inp.value === '') return;
                    var num = parseFloat(inp.value);
                    if (isNaN(num)) return;
                    if (num < 0) { inp.value = ''; return; }
                    if (isPct && num > 100) inp.value = '100';
                    if (!isPct && num > 1000000) inp.value = '1000000';
                })(this)">
            <span data-disc-val-suffix @if(! $isPctDisc) hidden @endif
                style="position:absolute;right:0.75rem;top:50%;transform:translateY(-50%);pointer-events:none;font-weight:700;font-size:0.8rem;color:#94a3b8;">%</span>
        </div>
    </div>
    <div class="fm-row">
        <label>Applies to <span class="req-star">*</span></label>
        <select name="applies_to" class="form-select-clean text-xs" required>
            <option value="all" @selected(old('applies_to', $row->applies_to ?? 'all') === 'all')>All bookings</option>
            <option value="room" @selected(old('applies_to', $row->applies_to ?? 'all') === 'room')>Rooms only</option>
            <option value="cottage" @selected(old('applies_to', $row->applies_to ?? 'all') === 'cottage')>Cottages only</option>
            <option value="activity" @selected(old('applies_to', $row->applies_to ?? 'all') === 'activity')>Activities only</option>
        </select>
    </div>
    <div class="fm-row">
        <label>Calculation scope<span class="hint">Controls how multi-room or multi-guest bookings are discounted (e.g., 1 room per verified Senior/PWD ID).</span></label>
        <select name="discount_scope" class="form-select-clean text-xs">
            @foreach(\App\Models\Discount::scopeOptions() as $scopeVal => $scopeLbl)
                <option value="{{ $scopeVal }}" @selected(old('discount_scope', $row?->effectiveScope() ?? \App\Models\Discount::SCOPE_ENTIRE_BOOKING) === $scopeVal)>{{ $scopeLbl }}</option>
            @endforeach
        </select>
    </div>
    <div class="fm-row">
        <label>Max discount cap (₱)<span class="hint">Optional ceiling per discounted booking (leave blank for no cap).</span></label>
        <input type="number" name="max_discount_amount" step="0.01" min="0" max="1000000" value="{{ old('max_discount_amount', $row->max_discount_amount ?? '') }}" class="form-control-clean text-xs" placeholder="No cap" aria-label="Max discount cap">
    </div>
    <div class="fm-row">
        <label>Shared accommodation rule<span class="hint">Statutory discounts (Senior/PWD) apply once per qualifying charge and are never multiplied by occupant count. Mixed-occupancy claims remain under review until staff verifies the qualifying basis.</span></label>
        <label class="flex items-center gap-2 text-xs font-medium text-slate-600 mb-0">
            <input type="hidden" name="cottage_proportional" value="0">
            <input type="checkbox" name="cottage_proportional" value="1" {{ old('cottage_proportional', $row->cottage_proportional ?? ($row->requires_id ?? false)) ? 'checked' : '' }}>
            Apply configured proportional cottage sharing basis (when approved by resort policy)
        </label>
    </div>
    <div class="fm-row">
        <label>Maximum bookings<span class="hint">Optional. Leave blank for unlimited bookings.</span></label>
        <input type="number" name="max_bookings" step="1" min="1" max="100000" value="{{ old('max_bookings', $row->max_bookings ?? '') }}" class="form-control-clean text-xs" placeholder="Unlimited" aria-label="Maximum bookings">
    </div>
    <div class="fm-row">
        <label>Valid dates<span class="hint">Optional validity period (leave blank for always valid).</span></label>
        <div class="grid grid-cols-2 gap-2">
            <input type="date" name="valid_from" value="{{ old('valid_from', optional($row?->valid_from)->format('Y-m-d')) }}" class="form-control-clean text-xs" aria-label="Valid from">
            <input type="date" name="valid_until" value="{{ old('valid_until', optional($row?->valid_until)->format('Y-m-d')) }}" class="form-control-clean text-xs" aria-label="Valid until">
        </div>
    </div>
    <div class="fm-row">
        <label>Description<span class="hint">Optional rules or eligibility notes shown to guests/staff.</span></label>
        <textarea name="description" rows="2" maxlength="500" class="form-control-clean text-xs" placeholder="Description">{{ old('description', $row->description ?? '') }}</textarea>
    </div>
    @php
        $initialRequiresId = (bool) old('requires_id', $row->requires_id ?? false);
        $initialDiscNameForId = $selectDiscVal === '__custom__' ? (string) $oldCustomName : (string) $selectDiscVal;
        $initialAutoIdLabel = \App\Models\Discount::inferRequiredIdLabel($initialDiscNameForId);
    @endphp
    <div class="fm-row" style="align-items:flex-start;">
        <label>
            ID Verification
            <span class="hint">Check if guests must upload a valid ID. The required ID type is assigned automatically based on the discount name.</span>
        </label>
        <div class="w-full space-y-2.5" data-ver-maint>
            <label class="flex items-center gap-2 text-xs font-medium text-slate-700 mb-0 cursor-pointer">
                <input type="hidden" name="requires_id" value="0">
                <input type="checkbox" name="requires_id" value="1" {{ $initialRequiresId ? 'checked' : '' }}
                    onchange="(function(cb){
                        var form = cb.closest('form');
                        if (!form) return;
                        var preview = form.querySelector('[data-auto-id-preview]');
                        var labelEl = form.querySelector('[data-auto-id-label]');
                        var sel = form.querySelector('select[name=&quot;name&quot;]');
                        var customInp = form.querySelector('input[name=&quot;custom_name&quot;]');
                        var rawName = (sel && sel.value === '__custom__') ? (customInp ? customInp.value : '') : (sel ? sel.value : '');
                        var n = (rawName || '').toLowerCase().trim();
                        var idLabel = 'Government-Issued ID';
                        if (n.includes('senior') || n.includes('osca') || n.includes('elder')) idLabel = 'Senior Citizen ID';
                        else if (n.includes('pwd') || n.includes('disab')) idLabel = 'PWD ID';
                        else if (n.includes('student') || n.includes('school') || n.includes('scholar')) idLabel = 'Student ID';
                        else if (n.includes('athlete') || n.includes('coach') || n.includes('pnstm')) idLabel = 'PNSTM / Athlete ID';
                        else if (n.includes('birth')) idLabel = 'Government-Issued ID / Birth Certificate';
                        else if (n.includes('corporate') || n.includes('partner') || n.includes('company') || n.includes('employee') || n.includes('staff')) idLabel = 'Company / Partner ID';
                        else if (n.includes('military') || n.includes('afp') || n.includes('pnp') || n.includes('frontliner') || n.includes('teacher') || n.includes('gov')) idLabel = 'Official / Employment ID';
                        if (labelEl) labelEl.textContent = idLabel;
                        if (preview) preview.hidden = !cb.checked;
                    })(this)">
                Requires valid ID / document verification
            </label>

            <div data-auto-id-preview @if(! $initialRequiresId) hidden @endif
                class="flex items-center gap-2 rounded-xl border border-sky-200 bg-sky-50/80 px-3 py-2 text-xs text-sky-900">
                <i class="bi bi-person-vcard-fill text-sky-600"></i>
                <span>
                    Automatic required ID: <strong data-auto-id-label>{{ $initialAutoIdLabel }}</strong>
                </span>
            </div>

            <label class="flex items-center gap-2 text-xs font-medium text-slate-600 mb-0 pt-1 cursor-pointer">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" {{ old('is_active', $row->is_active ?? true) ? 'checked' : '' }}>
                Active (available for bookings)
            </label>
        </div>
    </div>
@else
    <div class="fm-row">
        <label>Amenity <span class="req-star">*</span></label>
        <input type="text" name="name" value="{{ old('name', $row->name ?? '') }}" class="form-control-clean text-xs" minlength="2" maxlength="80" required placeholder="Amenity name" aria-label="Amenity name">
    </div>
    <div class="fm-row">
        <label>Applies to <span class="req-star">*</span></label>
        <select name="applies_to" class="form-select-clean text-xs" required>
            @foreach(['room' => 'Rooms only', 'cottage' => 'Cottages only', 'both' => 'Rooms and cottages'] as $value => $label)
                <option value="{{ $value }}" @selected(old('applies_to', $row->applies_to ?? 'both') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="fm-row">
        <label>Status</label>
        <label class="flex items-center gap-2 text-xs font-medium text-slate-600 mb-0">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $row->is_active ?? true) ? 'checked' : '' }}>
            Active
        </label>
    </div>
@endif
