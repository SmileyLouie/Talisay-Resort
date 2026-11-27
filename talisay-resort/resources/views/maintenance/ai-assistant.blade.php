@php
    $cfg = $chatbotConfig ?? null;
    $providers = $aiProviders ?? [];
    $currentProvider = $cfg?->provider ?? 'gemini';
    $hasKey = $cfg?->hasApiKey() ?? false;
    $currentModel = $cfg?->model ?? 'gemini-3.6-flash';
    $endpoint = $cfg?->api_endpoint ?: match ($currentProvider) {
        'openai' => 'https://api.openai.com/v1',
        'anthropic' => 'https://api.anthropic.com',
        'gemini' => 'https://generativelanguage.googleapis.com/v1beta',
        default => '',
    };
    $hideContacts = \App\Models\SystemSetting::get('ai_hide_contacts', '1') !== '0';
    $showConnection = auth()->user()?->isAdmin() ?? false;
    $canEditBot = $showConnection || (auth()->user()?->hasPermission('chatbot', 'manage') ?? false);
@endphp

<form method="POST" action="{{ route('settings.chatbot.save') }}" id="chatbotForm" class="fm-ai" data-no-required-stars>
    @csrf
    <input type="hidden" name="temperature" value="{{ $cfg?->temperature ?? 0.7 }}">
    <input type="hidden" name="max_tokens" value="{{ $cfg?->max_tokens ?? 600 }}">
    <input type="hidden" name="response_language" value="{{ $cfg?->response_language ?? 'en' }}">
    <input type="hidden" name="personality" value="{{ $cfg?->personality ?? 'friendly' }}">
    <input type="hidden" name="welcome_message" value="{{ $cfg?->welcome_message ?? '' }}">
    <input type="hidden" name="fallback_message" value="{{ $cfg?->fallback_message ?? '' }}">
    @unless($showConnection)
        <input type="hidden" name="provider" value="{{ $currentProvider }}">
        <input type="hidden" name="model" value="{{ $currentModel }}">
        <input type="hidden" name="api_endpoint" value="{{ $endpoint }}">
        <input type="hidden" name="is_enabled" value="{{ ($cfg?->is_enabled ?? true) ? '1' : '0' }}">
        <input type="hidden" name="hide_contacts" value="{{ $hideContacts ? '1' : '0' }}">
        <input type="hidden" name="system_prompt" value="{{ $cfg?->system_prompt }}">
    @endunless

    <div class="fm-panel">
        <div class="fm-ai-head">
            <div>
                <h2>{{ $showConnection ? 'AI assistant (bring your own key)' : 'AI assistant knowledge' }}</h2>
                <p>{{ $showConnection ? 'Connection settings, plus knowledge used under Extra instructions. Saved answers are edited under Chat replies.' : 'Tone, resort rules, announcements, and suggestion chips used by Bobords.' }}</p>
            </div>
            @if($showConnection)
                <span class="fm-ai-badge {{ $hasKey ? 'is-ready' : 'is-off' }}">{{ $hasKey ? 'Key saved' : 'No key yet' }}</span>
            @endif
        </div>

        @if($showConnection)
        <label class="fm-ai-toggle">
            <input type="hidden" name="is_enabled" value="0">
            <input type="checkbox" name="is_enabled" value="1" {{ ($cfg?->is_enabled ?? true) ? 'checked' : '' }}>
            <span>Turn on the AI assistant<small>When this is off, nothing is sent to the AI provider.</small></span>
        </label>

        <div class="fm-ai-section">Connection</div>

        <div class="fm-ai-split">
            <label class="fm-ai-field">
                <span>Provider</span>
                <select name="provider" id="providerSelect" class="form-select-clean" onchange="onProviderChange(this.value)">
                    @foreach($providers as $pid => $pdata)
                        <option value="{{ $pid }}" @selected($currentProvider === $pid)>{{ $pdata['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="fm-ai-field">
                <span>Model <span class="req-star" aria-hidden="true">*</span></span>
                <input type="text" name="model" id="modelInput" class="form-control-clean" value="{{ $currentModel }}" required>
            </label>
        </div>

        <label class="fm-ai-field">
            <span>Base URL</span>
            <input type="url" name="api_endpoint" id="apiEndpointInput" class="form-control-clean" value="{{ $endpoint }}" placeholder="https://api.openai.com/v1">
        </label>

        <label class="fm-ai-field">
            <span>API key</span>
            <input type="password" name="api_key" id="apiKeyInput" class="form-control-clean" value="" autocomplete="new-password" placeholder="{{ $hasKey ? 'Leave blank to keep the saved key' : 'Paste an API key' }}">
            @if($hasKey)
                <small class="fm-ai-hint"><i class="bi bi-shield-lock"></i> A key is already saved ({{ $cfg->maskedApiKey }}). Leave this blank to keep it.</small>
            @endif
        </label>
        @endif

        <div class="fm-ai-section">{{ $showConnection ? 'Extra instructions & knowledge' : 'Knowledge' }}</div>

        @if($showConnection)
        <label class="fm-ai-field">
            <span>Extra instructions</span>
            <textarea name="system_prompt" id="systemPromptInput" rows="6" class="form-control-clean" placeholder="Reply style guidance" @disabled(! $canEditBot)>{{ $cfg?->system_prompt }}</textarea>
            <small class="fm-ai-hint">Added to every chat. Describe the tone and anything the assistant should always or never say.</small>
        </label>
        @endif

        <label class="fm-ai-field">
            <span>Persona</span>
            <textarea name="chatbot_persona" id="chatbot_persona" rows="3" class="form-control-clean" placeholder="How Bobords introduces itself" @disabled(! $canEditBot)>{{ old('chatbot_persona', $persona ?? '') }}</textarea>
            <small class="fm-ai-hint">How the assistant introduces itself and speaks to guests.</small>
        </label>

        <label class="fm-ai-field">
            <span>Resort rules</span>
            <textarea name="chatbot_custom_rules" id="chatbot_custom_rules" rows="4" class="form-control-clean bot-mono" placeholder="House rules" @disabled(! $canEditBot)>{{ old('chatbot_custom_rules', $customRules ?? '') }}</textarea>
            <small class="fm-ai-hint">Policies the assistant should follow.</small>
        </label>

        <label class="fm-ai-field">
            <span>Announcement</span>
            <input type="text" name="chatbot_announcement" id="chatbot_announcement" class="form-control-clean" value="{{ old('chatbot_announcement', $announcement ?? '') }}" placeholder="Announcement" @disabled(! $canEditBot)>
        </label>

        <label class="fm-ai-field">
            <span>Suggestion chips</span>
            <input type="text" name="chatbot_chips" id="chatbot_chips" class="form-control-clean" value="{{ old('chatbot_chips', $quickChips ?? '') }}" placeholder="Suggested topics" @disabled(! $canEditBot)>
            <small class="fm-ai-hint">Comma-separated quick questions for public guests.</small>
        </label>

        @if($showConnection)
        <label class="fm-ai-toggle">
            <input type="hidden" name="hide_contacts" value="0">
            <input type="checkbox" name="hide_contacts" value="1" {{ $hideContacts ? 'checked' : '' }}>
            <span>Never send contact details to the AI provider<small>Phone and ID numbers are shortened before they leave the resort.</small></span>
        </label>
        @endif

        @if($canEditBot)
        <div class="fm-ai-actions">
            <button type="submit" class="btn-ocean"><i class="bi bi-check2-circle"></i><span>Save</span></button>
            @if($showConnection)
            <button type="button" class="btn-secondary-clean" id="testConnectionBtn" onclick="testAIConnection()"><i class="bi bi-plug"></i><span>Test connection</span></button>
            @endif
        </div>
        @endif
        <div id="testConnectionResult" class="hidden" role="status"></div>
    </div>
</form>

<script>
    (function () {
        const providers = {{ Js::from($providers) }};
        const endpoints = {
            openai: 'https://api.openai.com/v1',
            anthropic: 'https://api.anthropic.com',
            gemini: 'https://generativelanguage.googleapis.com/v1beta',
        };

        window.onProviderChange = function (provider) {
            const endpoint = document.getElementById('apiEndpointInput');
            const model = document.getElementById('modelInput');
            if (endpoint && endpoints[provider] !== undefined) {
                endpoint.value = endpoints[provider];
            } else if (endpoint && provider === 'custom') {
                endpoint.value = '';
            }
            if (model && providers[provider] && providers[provider].default_model) {
                model.value = providers[provider].default_model;
            }
        };

        window.testAIConnection = async function () {
            const button = document.getElementById('testConnectionBtn');
            const box = document.getElementById('testConnectionResult');
            const show = (ok, text) => {
                box.className = 'fm-ai-note ' + (ok ? 'text-emerald-700' : 'text-rose-700');
                box.textContent = text;
            };

            button.disabled = true;
            show(true, 'Testing the connection…');
            try {
                const res = await fetch({{ Js::from(route('settings.chatbot.test')) }}, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': {{ Js::from(csrf_token()) }},
                    },
                    body: JSON.stringify({
                        provider: document.getElementById('providerSelect').value,
                        model: document.getElementById('modelInput').value,
                        api_key: document.getElementById('apiKeyInput').value,
                        api_endpoint: document.getElementById('apiEndpointInput').value,
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const first = data.errors ? Object.values(data.errors)[0][0] : (data.message || 'The test could not run.');
                    show(false, first);
                } else {
                    show(!!data.success, data.message || (data.success ? 'Connected.' : 'The provider did not answer.'));
                }
            } catch (e) {
                show(false, 'Could not reach the server. Check your connection and try again.');
            } finally {
                button.disabled = false;
            }
        };
    })();
</script>
