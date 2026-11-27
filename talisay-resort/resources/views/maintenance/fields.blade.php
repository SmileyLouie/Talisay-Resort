@if($section === 'activities')
    <div class="fm-row">
        <label>Title</label>
        <input type="text" name="title" value="{{ old('title', $row->title ?? '') }}" class="form-control-clean text-xs" required placeholder="Activity title">
    </div>
    <div class="fm-row">
        <label>Schedule<span class="hint">Shown under the activity on the public site.</span></label>
        <input type="text" name="schedule" value="{{ old('schedule', $row->schedule ?? '') }}" class="form-control-clean text-xs" placeholder="Schedule">
    </div>
    <div class="fm-row">
        <label>Description</label>
        <textarea name="description" rows="2" class="form-control-clean text-xs" placeholder="Description">{{ old('description', $row->description ?? '') }}</textarea>
    </div>
    <div class="fm-row">
        <label>Price</label>
        <div class="flex items-center gap-2">
            <input type="number" step="0.01" min="0" name="price" value="{{ old('price', $row->price ?? '') }}" class="form-control-clean text-xs" style="max-width: 140px;" placeholder="Price">
            <span class="text-xs text-slate-400">PHP</span>
        </div>
    </div>
    <div class="fm-row">
        <label>People per booking<span class="hint">Leave blank for no limit.</span></label>
        <input type="number" min="1" max="500" name="max_guests" value="{{ old('max_guests', $row->max_guests ?? '') }}" class="form-control-clean text-xs" style="max-width: 140px;" placeholder="Max guests">
    </div>
    <div class="fm-row">
        <label>People per day<span class="hint">Total spots each day. Leave blank for no limit.</span></label>
        <input type="number" min="1" max="5000" name="daily_limit" value="{{ old('daily_limit', $row->daily_limit ?? '') }}" class="form-control-clean text-xs" style="max-width: 140px;" placeholder="Daily limit">
    </div>
    <div class="fm-row">
        <label>Icon class</label>
        <input type="text" name="icon" value="{{ old('icon', $row->icon ?? 'bi-water') }}" class="form-control-clean text-xs" placeholder="Icon class">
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
        <label>Label</label>
        <input type="text" name="label" value="{{ old('label', $row->label ?? '') }}" class="form-control-clean text-xs" required placeholder="Label">
    </div>
    <div class="fm-row">
        <label>Applies to</label>
        <select name="applies_to" class="form-select-clean text-xs">
            @foreach(['room' => 'Rooms only', 'cottage' => 'Cottages only', 'both' => 'Rooms and cottages'] as $value => $label)
                <option value="{{ $value }}" @selected(old('applies_to', $row->applies_to ?? 'both') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="fm-row">
        <label>Default rate<span class="hint">Filled in automatically when this variant is chosen on a new room (per night) or cottage (per day).</span></label>
        <div class="flex items-center gap-2">
            <input type="number" step="0.01" min="0" name="price_per_night" value="{{ old('price_per_night', $row->price_per_night ?? '') }}" class="form-control-clean text-xs" style="max-width: 160px;" placeholder="Default rate">
            <span class="text-xs text-slate-400">PHP · rooms /night · cottages /day</span>
        </div>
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
    <div class="fm-row">
        <label>Name</label>
        <input type="text" name="name" value="{{ old('name', $row->name ?? '') }}" class="form-control-clean text-xs" required placeholder="Method name">
    </div>
    <div class="fm-row">
        <label>Code</label>
        <input type="text" name="code" value="{{ old('code', $row->code ?? '') }}" class="form-control-clean text-xs" {{ ($row->is_system ?? false) ? 'readonly' : '' }} placeholder="Method code">
    </div>
    @php
        $payCode = is_object($row) ? (string) ($row->code ?? '') : '';
        $payKind = is_object($row) ? (string) ($row->kind ?? '') : 'ewallet';
        $needsAccount = in_array($payKind, ['ewallet', 'bank', 'online'], true) || $payCode === 'gcash';
        $payAccountName = old('account_name', is_object($row) ? (string) ($row->account_name ?? '') : '');
        $payAccountNumber = old('account_number', is_object($row) ? (string) ($row->account_number ?? '') : '');
        if ($payAccountName === '' && $payCode === 'gcash') {
            $payAccountName = setting('gcash_name', '');
        }
        if ($payAccountNumber === '' && $payCode === 'gcash') {
            $payAccountNumber = setting('gcash_number', '');
        }
        $kindLabels = [
            'ewallet' => 'E-wallet (GCash)',
            'card' => 'Debit or credit card',
            'cash' => 'Cash on arrival',
            'bank' => 'Bank transfer',
            'online' => 'Other online payment',
        ];
    @endphp
    <div class="fm-row">
        <label>Kind</label>
        <div>
            @if($row->is_system ?? false)
                <strong class="text-xs">{{ $kindLabels[$payKind] ?? ucfirst($payKind) }}</strong>
                <span class="hint">
                    @if($payCode === 'gcash')
                        Part of Online payment. Guests send money to this account, then upload the reference and receipt.
                    @elseif($payCode === 'card')
                        Part of Online payment. Guests pay by card, then upload the reference and receipt.
                    @elseif($payCode === 'cash')
                        Guests pay at the front desk on check-in.
                    @endif
                </span>
                <input type="hidden" name="kind" value="{{ $payKind }}">
            @else
                <select name="kind" class="form-select-clean text-xs">
                    @foreach($kindLabels as $value => $label)
                        <option value="{{ $value }}" @selected(old('kind', $payKind) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            @endif
        </div>
    </div>
    @if($needsAccount)
    <div class="fm-row">
        <label>Account name<span class="hint">The name guests send the payment to.</span></label>
        <input type="text" name="account_name" value="{{ $payAccountName }}" class="form-control-clean text-xs" placeholder="Account name">
    </div>
    <div class="fm-row">
        <label>Account number<span class="hint">GCash mobile number or bank account. Guests need this to pay online.</span></label>
        <input type="text" name="account_number" value="{{ $payAccountNumber }}" class="form-control-clean text-xs" placeholder="Mobile number">
    </div>
    @if($payCode === 'gcash')
    <div class="fm-row">
        <label>Payment QR code</label>
        <div class="text-xs text-slate-500">
            <strong class="text-emerald-700"><i class="bi bi-qr-code-scan me-1"></i>Auto-generated automatically</strong> — The system creates a live localhost GCash QR code for every booking with the exact amount.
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
        <label>Guest instructions</label>
        <textarea name="instructions" rows="2" class="form-control-clean text-xs" placeholder="Payment instructions">{{ old('instructions', $row->instructions ?? '') }}</textarea>
    </div>
    <div class="fm-row">
        <label>Order</label>
        <input type="number" min="0" name="sort_order" value="{{ old('sort_order', $row->sort_order ?? 0) }}" class="form-control-clean text-xs" style="max-width: 120px;">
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
        <label>Keywords<span class="hint">Words a guest might type. Separate more than one with a comma.</span></label>
        <input type="text" name="keyword" value="{{ old('keyword', $row->keyword ?? '') }}" class="form-control-clean text-xs" required placeholder="Keywords (comma-separated)">
    </div>
    <div class="fm-row">
        <label>Topic</label>
        <select name="category" class="form-select-clean text-xs">
            @foreach(['rates' => 'Rates', 'hours' => 'Hours', 'policies' => 'Policies', 'directions' => 'Directions', 'facilities' => 'Facilities', 'booking_help' => 'Booking help', 'general' => 'General'] as $value => $label)
                <option value="{{ $value }}" @selected(old('category', $row->category ?? 'general') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="fm-row">
        <label>Reply<span class="hint">The answer the chatbot gives when a message matches the keywords.</span></label>
        <textarea name="response" rows="4" class="form-control-clean text-xs" required placeholder="Bot response">{{ old('response', $row->response ?? '') }}</textarea>
    </div>
    <div class="fm-row">
        <label>Chatbot</label>
        <label class="flex items-center gap-2 text-xs font-medium text-slate-600 mb-0">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $row->is_active ?? true) ? 'checked' : '' }}>
            Use this reply
        </label>
    </div>
@else
    <div class="fm-row">
        <label>Amenity</label>
        <input type="text" name="name" value="{{ old('name', $row->name ?? '') }}" class="form-control-clean text-xs" required placeholder="Amenity name">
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
