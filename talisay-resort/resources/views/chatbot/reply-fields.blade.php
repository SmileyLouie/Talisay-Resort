@php
    $prefix = 'reply'.($row->id ?? 'New');
    $field = fn (string $key, $default = '') => $useOld ? old($key, $row->{$key} ?? $default) : ($row->{$key} ?? $default);
@endphp
<div class="manual-row">
    <label for="{{ $prefix }}Keyword">{{ __('Keywords') }}</label>
    <div>
        <input type="text" id="{{ $prefix }}Keyword" name="keyword" value="{{ $field('keyword') }}" class="form-control-clean w-100" maxlength="255" required placeholder="Keywords (comma-separated)">
        <span class="manual-hint">{{ __('Words a guest might type. Separate more than one with a comma.') }}</span>
        @if($useOld) @error('keyword')<span class="manual-hint is-error">{{ $message }}</span>@enderror @endif
    </div>
</div>
<div class="manual-row">
    <label for="{{ $prefix }}Topic">{{ __('Topic') }}</label>
    <select id="{{ $prefix }}Topic" name="category" class="form-select-clean bot-reply-topic">
        @foreach($topics as $value => $label)
            <option value="{{ $value }}" @selected($field('category', 'general') === $value)>{{ __($label) }}</option>
        @endforeach
    </select>
</div>
<div class="manual-row manual-row-top">
    <label for="{{ $prefix }}Response">{{ __('Reply') }}</label>
    <div>
        <textarea id="{{ $prefix }}Response" name="response" rows="4" maxlength="2000" class="form-control-clean w-100" required placeholder="Bot response">{{ $field('response') }}</textarea>
        <span class="manual-hint">{{ __('The answer the chatbot gives when a message matches the keywords.') }}</span>
        @if($useOld) @error('response')<span class="manual-hint is-error">{{ $message }}</span>@enderror @endif
    </div>
</div>
<div class="manual-row">
    <span></span>
    <label class="bot-reply-switch">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" @checked((bool) $field('is_active', true))>
        <span>{{ __('Use this reply in the chatbot') }}</span>
    </label>
</div>
