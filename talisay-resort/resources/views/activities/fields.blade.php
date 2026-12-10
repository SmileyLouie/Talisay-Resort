@php
    $activity = $activity ?? null;
@endphp
<div class="act-grid">
    <div class="span-2">
        <label>Title <span class="req-star">*</span></label>
        <input type="text" name="title" value="{{ old('title', $activity->title ?? '') }}" class="form-control-clean"
            minlength="3" maxlength="80" required placeholder="Activity title"
            aria-label="Activity title">
    </div>
    <div class="span-2">
        <label>What guests do <span class="req-star">*</span><span class="hint">This is the description on the public
                Activities page.</span></label>
        <textarea name="description" rows="3" minlength="10" maxlength="500" class="form-control-clean" required
            placeholder="Describe what guests will experience (at least 10 characters)"
            aria-label="Activity description">{{ old('description', $activity->description ?? '') }}</textarea>
    </div>
    <div>
        <label>Price <span class="req-star">*</span><span class="hint">Activity rate in PHP. Set 0 for free.</span></label>
        <div class="act-price">
            <input type="number" step="0.01" min="0" max="1000000" name="price"
                value="{{ old('price', $activity->price ?? '') }}" class="form-control-clean" required
                placeholder="0.00" aria-label="Price">
            <span>PHP</span>
        </div>
    </div>
    <div>
        @php $actPrefix = ($mode ?? 'create') === 'edit' ? 'editAct' : 'createAct'; @endphp
        <label for="{{ $actPrefix }}Photo">Photo<span class="hint">Optional. JPG, PNG, or WebP under 8 MB.</span></label>
        @if(($mode ?? 'create') === 'edit')
            <input type="hidden" name="remove_image" id="editActRemoveImage" value="0">
        @endif
        <div class="unit-file-bar" id="{{ $actPrefix }}PhotoBar">
            <label for="{{ $actPrefix }}Photo" class="unit-file-btn">{{ __('Choose File') }}</label>
            <div class="unit-file-list" id="{{ $actPrefix }}PhotoList">
                <span class="unit-file-empty">{{ __('No file chosen') }}</span>
            </div>
            <input type="file" name="image" id="{{ $actPrefix }}Photo" accept="image/jpeg,image/png,image/webp" class="unit-file-native">
        </div>
    </div>
    <div>
        <label>Available quantity<span class="hint">How many units or spots of this activity are available. Blurs when full.</span></label>
        <input type="number" min="1" max="5000" step="1" name="daily_limit"
            value="{{ old('daily_limit', $activity->daily_limit ?? '') }}" class="form-control-clean"
            placeholder="Optional (unlimited)" aria-label="Available quantity">
    </div>
    <div>
        <label>Max guests per booking <small class="text-slate-400 font-normal">(optional)</small><span class="hint">Maximum number of guests allowed in one booking.</span></label>
        <input type="number" min="1" max="500" step="1" name="max_guests"
            value="{{ old('max_guests', $activity->max_guests ?? '') }}" class="form-control-clean"
            placeholder="Optional (no limit)" aria-label="Max guests per booking">
    </div>
    <div>
        <label>Schedule <small class="text-slate-400 font-normal">(optional)</small></label>
        <input type="text" name="schedule" value="{{ old('schedule', $activity->schedule ?? '') }}" class="form-control-clean"
            maxlength="120" placeholder="Schedule" aria-label="Schedule">
    </div>
    <div>
        <label>Duration <small class="text-slate-400 font-normal">(optional)</small></label>
        <input type="text" name="duration" value="{{ old('duration', $activity->duration ?? '') }}" class="form-control-clean"
            maxlength="80" placeholder="Duration" aria-label="Duration">
    </div>
    <div class="span-2">
        <label class="act-check">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked(filter_var(old('is_active', $activity->is_active ?? true), FILTER_VALIDATE_BOOLEAN))>
            <span>Available for guests to book</span>
        </label>
    </div>
</div>