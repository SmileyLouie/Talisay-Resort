@extends('layouts.public')

@section('title', 'My profile – '.$resortInfo['name'])
@section('meta_description', 'Update your name, phone, photo, and password for your '.$resortInfo['name'].' guest account.')

@section('content')
@php
    $account = auth()->user();
    $avatar = $account->avatar ? '/storage/'.ltrim($account->avatar, '/') : null;
    $openContact = (bool) $pendingContact
        || $errors->has('email')
        || $errors->has('phone')
        || session('code_for') === 'contact'
        || request('edit') === 'contact';
    $openPassword = (bool) $pendingPassword
        || $errors->has('current_password')
        || $errors->has('password')
        || session('code_for') === 'password'
        || request('edit') === 'password';
@endphp

<section class="lp-banner lp-banner-short" style="background-image:url('/images/hero-landing.jpg')">
    <div class="lp-banner-box">
        <div class="lp-eyebrow">Your account</div>
        <h1>My profile</h1>
        <p>Keep your name and photo up to date. Email, phone, and password changes need a verification code.</p>
    </div>
</section>

<section class="lp-account-wrap">
    <div class="lp-section">
        @if(session('success'))
            <div class="lp-note lp-note-ok"><i class="bi bi-check-circle-fill"></i> {{ session('success') }}</div>
        @endif

        <div class="lp-profile-grid">
            <aside class="lp-id-card">
                @if($avatar)
                    <img src="{{ $avatar }}" id="avatarPreview" class="lp-avatar" alt="{{ $account->name }}">
                @else
                    <div class="lp-avatar" id="avatarPlaceholder">{{ initials($account->name) }}</div>
                    <img id="avatarPreview" class="lp-avatar" alt="" hidden>
                @endif

                <h2>{{ $account->name }}</h2>
                <p class="lp-mail">{{ $account->email }}</p>
                <span class="lp-guest-pill"><i class="bi bi-person-fill"></i> Guest</span>

                <div class="lp-id-facts">
                    <div class="lp-id-fact">
                        <strong>Phone</strong>
                        <span>{{ $account->phone ?: 'Not set yet' }}</span>
                    </div>
                    <div class="lp-id-fact">
                        <strong>Account</strong>
                        @if($account->is_active)
                            <span class="is-live"><i class="bi bi-circle-fill"></i> Active</span>
                        @else
                            <span>Deactivated</span>
                        @endif
                    </div>
                    <div class="lp-id-fact">
                        <strong>Member since</strong>
                        <span>{{ $account->created_at?->format('M/j/y') }}</span>
                    </div>
                </div>

                @if($account->avatar)
                    <form method="POST" action="{{ route('profile.avatar.destroy') }}" onsubmit="return confirm('Remove your profile photo?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="lp-remove-photo"><i class="bi bi-trash3"></i> Remove photo</button>
                    </form>
                @endif

                <a class="lp-bookings-link" href="{{ route('tourist.bookings') }}"><i class="bi bi-calendar-check"></i> My bookings</a>
            </aside>

            <div class="lp-account-stack">
                <form class="lp-account-card" method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="email" value="{{ $account->email }}">
                    <input type="hidden" name="phone" value="{{ $account->phone }}">
                    <h3>Profile</h3>
                    <p>Your display name and photo. Contact details are under Login &amp; security.</p>

                    @if($errors->has('name') || $errors->has('avatar'))
                        <div class="lp-note lp-note-bad">
                            <ul>
                                @foreach($errors->get('name') as $error)<li>{{ $error }}</li>@endforeach
                                @foreach($errors->get('avatar') as $error)<li>{{ $error }}</li>@endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="lp-fields">
                        <div class="lp-field">
                            <label for="profile-name">Full name <span class="req-star" aria-hidden="true">*</span></label>
                            <input id="profile-name" type="text" name="name" value="{{ old('name', $account->name) }}" required>
                        </div>
                        <div class="lp-field">
                            <label for="profile-avatar">Profile photo</label>
                            <label class="lp-file">
                                <input id="profile-avatar" type="file" name="avatar" accept="image/jpeg,image/png,image/gif,image/webp" onchange="previewAvatar(this)">
                                <span><i class="bi bi-image"></i> Choose a photo</span>
                                <em id="avatarFileName">JPG, PNG, or GIF, up to 2MB</em>
                            </label>
                        </div>
                    </div>
                    <div class="lp-account-actions">
                        <button type="submit" class="lp-btn lp-btn-sand"><i class="bi bi-check2-circle"></i> Save profile</button>
                    </div>
                </form>

                <div class="lp-account-card lp-security-card">
                    <h3>Login &amp; security</h3>
                    <p>Manage your email, phone number, and password. We email a 6-digit code before those changes take effect.</p>

                    <div class="lp-sec-tip">
                        <i class="bi bi-shield-check"></i>
                        <span>Verification protects your account. A new email gets the code; phone and password codes go to your current email.</span>
                    </div>

                    @if($pendingContact)
                        @include('partials.account-code-card', ['pending' => $pendingContact])
                    @endif

                    <details class="lp-sec-item" @if($openContact) open @endif>
                        <summary>
                            <span class="lp-sec-ico" aria-hidden="true"><i class="bi bi-person-vcard"></i></span>
                            <span class="lp-sec-copy">
                                <strong>Contact info</strong>
                                <em>{{ $account->email }}@if($account->phone) · {{ $account->phone }}@endif</em>
                            </span>
                            <i class="bi bi-chevron-right lp-sec-chevron" aria-hidden="true"></i>
                        </summary>
                        <div class="lp-sec-body">
                            @if($errors->has('email') || $errors->has('phone'))
                                <div class="lp-note lp-note-bad">
                                    <ul>
                                        @foreach($errors->get('email') as $error)<li>{{ $error }}</li>@endforeach
                                        @foreach($errors->get('phone') as $error)<li>{{ $error }}</li>@endforeach
                                    </ul>
                                </div>
                            @endif
                            <form method="POST" action="{{ route('profile.update') }}">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="name" value="{{ $account->name }}">
                                <div class="lp-fields">
                                    <div class="lp-field">
                                        <label for="contact-email">Email address <span class="req-star" aria-hidden="true">*</span></label>
                                        <input id="contact-email" type="email" name="email" value="{{ old('email', $account->email) }}" required>
                                    </div>
                                    <div class="lp-field">
                                        <label for="contact-phone">Phone number</label>
                                        <input id="contact-phone" type="tel" name="phone" value="{{ old('phone', $account->phone) }}" placeholder="Mobile number">
                                    </div>
                                </div>
                                <p class="lp-sec-note">Nothing changes until you enter the code we email you.</p>
                                <div class="lp-account-actions">
                                    <button type="submit" class="lp-btn lp-btn-navy"><i class="bi bi-envelope-check"></i> Send verification code</button>
                                </div>
                            </form>
                        </div>
                    </details>

                    @if($pendingPassword)
                        @include('partials.account-code-card', ['pending' => $pendingPassword])
                    @endif

                    <details class="lp-sec-item" @if($openPassword) open @endif>
                        <summary>
                            <span class="lp-sec-ico" aria-hidden="true"><i class="bi bi-key"></i></span>
                            <span class="lp-sec-copy">
                                <strong>Change password</strong>
                                <em>Use a strong password you do not reuse elsewhere</em>
                            </span>
                            <i class="bi bi-chevron-right lp-sec-chevron" aria-hidden="true"></i>
                        </summary>
                        <div class="lp-sec-body">
                            @if($errors->has('current_password') || $errors->has('password'))
                                <div class="lp-note lp-note-bad">
                                    <ul>
                                        @foreach($errors->get('current_password') as $error)<li>{{ $error }}</li>@endforeach
                                        @foreach($errors->get('password') as $error)<li>{{ $error }}</li>@endforeach
                                    </ul>
                                </div>
                            @endif
                            <form method="POST" action="{{ route('profile.password') }}">
                                @csrf
                                @method('PUT')
                                <div class="lp-fields">
                                    <div class="lp-field full">
                                        <label for="current-password">Current password <span class="req-star" aria-hidden="true">*</span></label>
                                        <input id="current-password" type="password" name="current_password" autocomplete="current-password" placeholder="Your current password" required>
                                    </div>
                                    <div class="lp-field">
                                        <label for="new-password">New password <span class="req-star" aria-hidden="true">*</span></label>
                                        <input id="new-password" type="password" name="password" autocomplete="new-password" placeholder="Password" required>
                                    </div>
                                    <div class="lp-field">
                                        <label for="confirm-password">Confirm new password <span class="req-star" aria-hidden="true">*</span></label>
                                        <input id="confirm-password" type="password" name="password_confirmation" autocomplete="new-password" placeholder="Password" required>
                                    </div>
                                </div>
                                <p class="lp-sec-note">We email a 6-digit code to confirm before the new password is saved.</p>
                                <div class="lp-account-actions">
                                    <button type="submit" class="lp-btn lp-btn-navy"><i class="bi bi-shield-lock"></i> Send verification code</button>
                                </div>
                            </form>
                        </div>
                    </details>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
function previewAvatar(input) {
    if (!input.files || !input.files[0]) return;
    const file = input.files[0];
    const name = document.getElementById('avatarFileName');
    if (name) name.textContent = file.name;
    const reader = new FileReader();
    reader.onload = function (e) {
        const preview = document.getElementById('avatarPreview');
        const placeholder = document.getElementById('avatarPlaceholder');
        if (!preview) return;
        preview.src = e.target.result;
        preview.hidden = false;
        if (placeholder) placeholder.hidden = true;
    };
    reader.readAsDataURL(file);
}
</script>
@endpush
