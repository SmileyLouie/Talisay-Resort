@extends('layouts.app')

@section('title', 'My Profile - Talisay Smart Tourism')

@push('styles')
<style>
    .avatar-wrapper { position: relative; width: 110px; height: 110px; margin: 0 auto 10px; }
    .avatar-img { width: 100%; height: 100%; border-radius: 24px; object-fit: cover; border: 4px solid #e0f2fe; box-shadow: 0 4px 14px rgba(14, 165, 233, 0.15); }
    .avatar-placeholder { width: 100%; height: 100%; border-radius: 24px; background: linear-gradient(135deg, #0284c7, #0ea5e9); color: white; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 36px; border: 4px solid #e0f2fe; box-shadow: 0 4px 14px rgba(14, 165, 233, 0.2); }
    .btn-remove-avatar { display: inline-flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 700; color: #e11d48; background: #fff1f2; border: 1px solid #fecdd3; border-radius: 10px; padding: 5px 12px; cursor: pointer; }
    .btn-remove-avatar:hover { background: #ffe4e6; color: #be123c; }
    .sec-item { border: 1px solid #e2e8f0; border-radius: 16px; overflow: hidden; background: #fff; }
    .sec-item + .sec-item { margin-top: 10px; }
    .sec-item > summary { list-style: none; display: flex; align-items: center; gap: 14px; padding: 14px 16px; cursor: pointer; }
    .sec-item > summary::-webkit-details-marker { display: none; }
    .sec-item > summary:hover { background: #f8fafc; }
    .sec-ico { width: 40px; height: 40px; border-radius: 12px; background: #f0f9ff; color: #0284c7; display: grid; place-items: center; flex-shrink: 0; }
    .sec-copy { flex: 1; min-width: 0; }
    .sec-copy strong { display: block; font-size: 13px; color: #0f172a; }
    .sec-copy em { display: block; font-style: normal; font-size: 11px; color: #64748b; margin-top: 2px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sec-chevron { color: #94a3b8; transition: transform .18s ease; }
    .sec-item[open] > summary .sec-chevron { transform: rotate(90deg); }
    .sec-body { padding: 0 16px 16px; border-top: 1px solid #f1f5f9; }
    .sec-tip { display: flex; gap: 10px; align-items: flex-start; background: #f0f9ff; border: 1px solid #bae6fd; border-radius: 14px; padding: 12px 14px; margin-bottom: 14px; font-size: 12px; color: #0c4a6e; line-height: 1.5; }
    .sec-tip i { color: #0284c7; margin-top: 2px; }
    .sec-note { margin: 10px 0 0; font-size: 11px; color: #64748b; }
    html[data-theme="dark"] .sec-item { background: #0f172a; border-color: #1e293b; }
    html[data-theme="dark"] .sec-item > summary:hover { background: #111827; }
    html[data-theme="dark"] .sec-ico { background: #082f49; color: #7dd3fc; }
    html[data-theme="dark"] .sec-copy strong { color: #f8fafc; }
    html[data-theme="dark"] .sec-copy em, html[data-theme="dark"] .sec-note { color: #94a3b8; }
    html[data-theme="dark"] .sec-body { border-top-color: #1e293b; }
    html[data-theme="dark"] .sec-tip { background: #082f49; border-color: #0c4a6e; color: #e0f2fe; }
</style>
@endpush

@section('content')
@php
    $user = auth()->user();
    $openContact = (bool) ($pendingContact ?? null)
        || $errors->has('email')
        || $errors->has('phone')
        || session('code_for') === 'contact'
        || request('edit') === 'contact';
    $openPassword = (bool) ($pendingPassword ?? null)
        || $errors->has('current_password')
        || $errors->has('password')
        || session('code_for') === 'password'
        || request('edit') === 'password';
@endphp

<div class="mb-8">
    <div class="flex items-center gap-2 mb-1">
        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold bg-sky-100/80 text-sky-800 border border-sky-200">
            <i class="bi bi-person-fill text-[10px] text-sky-600"></i>
            Account Profile
        </span>
    </div>
    <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight mb-1">My Profile Settings</h1>
    <p class="text-sm text-slate-500 mb-0">Update your profile, then use Login &amp; security to change email, phone, or password with a verification code.</p>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <div class="lg:col-span-4">
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6 text-center">
            @if(session('success'))
            <div class="mb-4 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-xl px-3 py-2">
                <i class="bi bi-check-circle-fill me-1"></i> {{ session('success') }}
            </div>
            @endif

            <div class="avatar-wrapper">
                @if($user->avatar)
                    <img src="{{ Storage::url($user->avatar) }}" id="avatarPreview" class="avatar-img" alt="{{ $user->name }}">
                @else
                    <div class="avatar-placeholder" id="avatarPlaceholder">{{ initials($user->name) }}</div>
                    <img id="avatarPreview" class="avatar-img" style="display:none;" alt="Preview">
                @endif
            </div>

            @if($user->avatar)
            <form method="POST" action="{{ route('profile.avatar.destroy') }}" class="mb-3" onsubmit="return confirm('Remove your profile picture?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn-remove-avatar"><i class="bi bi-trash3-fill"></i> Remove Photo</button>
            </form>
            @endif

            <h3 class="font-extrabold text-lg text-slate-900 mb-0.5">{{ $user->name }}</h3>
            <p class="text-xs text-slate-400 mb-3">{{ $user->email }}</p>

            @php
                $roleBadges = [
                    'admin'   => ['bg' => 'bg-rose-50 text-rose-700 border-rose-200', 'icon' => 'bi-shield-fill', 'label' => 'Administrator'],
                    'staff'   => ['bg' => 'bg-teal-50 text-teal-700 border-teal-200', 'icon' => 'bi-person-badge-fill', 'label' => 'Resort Staff'],
                    'tourist' => ['bg' => 'bg-sky-50 text-sky-700 border-sky-200', 'icon' => 'bi-person-fill', 'label' => 'Tourist Guest'],
                ];
                $badge = $roleBadges[$user->role] ?? $roleBadges['tourist'];
            @endphp
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold border {{ $badge['bg'] }}">
                <i class="bi {{ $badge['icon'] }}"></i> {{ $badge['label'] }}
            </span>

            <div class="mt-5 space-y-2 text-left">
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-0.5">Phone</span>
                    <span class="text-xs font-bold text-slate-700">{{ $user->phone ?? 'Not set' }}</span>
                </div>
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-0.5">Member Since</span>
                    <span class="text-xs font-bold text-slate-700">{{ $user->created_at->format('F d, Y') }}</span>
                </div>
            </div>
        </div>
    </div>

    <div class="lg:col-span-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6">
            <div class="pb-3 border-b border-slate-100 mb-6">
                <h3 class="text-base font-extrabold text-slate-900 mb-0.5">Profile</h3>
                <p class="text-xs text-slate-400 mb-0">Your display name and photo. Email and phone are under Login &amp; security.</p>
            </div>

            @if($errors->has('name') || $errors->has('avatar'))
            <div class="bg-rose-50 border border-rose-200 text-rose-800 p-3.5 rounded-2xl mb-4 text-xs">
                <ul class="mb-0 ps-3">
                    @foreach($errors->get('name') as $error)<li>{{ $error }}</li>@endforeach
                    @foreach($errors->get('avatar') as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
            @endif

            <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" data-av-who="self">
                @csrf
                @method('PUT')
                <input type="hidden" name="email" value="{{ $user->email }}">
                <input type="hidden" name="phone" value="{{ $user->phone }}">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Full Name <span class="req-star" aria-hidden="true">*</span></label>
                        <input type="text" name="name" class="w-full form-control-clean text-xs font-semibold" value="{{ old('name', $user->name) }}" required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Upload New Avatar</label>
                        <input type="file" name="avatar" class="w-full form-control-clean text-xs" accept="image/*" onchange="previewImage(this)">
                        <span class="text-[10px] text-slate-400 mt-1 block">JPG, PNG or GIF (max 2MB)</span>
                    </div>
                </div>
                <div class="mt-6 flex justify-end">
                    <button type="submit" class="btn-ocean text-xs px-5 py-2.5">
                        <i class="bi bi-check2-circle text-base"></i>
                        <span>Save Profile</span>
                    </button>
                </div>
            </form>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6">
            <div class="pb-3 border-b border-slate-100 mb-4">
                <h3 class="text-base font-extrabold text-slate-900 mb-0.5">Login &amp; security</h3>
                <p class="text-xs text-slate-400 mb-0">Change email, phone, or password. A 6-digit code is emailed before the change is saved.</p>
            </div>

            <div class="sec-tip">
                <i class="bi bi-shield-check"></i>
                <span>A new email receives the code itself. Phone and password codes go to your current email address.</span>
            </div>

            @if($pendingContact)
                @include('partials.account-code-card', ['pending' => $pendingContact])
            @endif

            <details class="sec-item" @if($openContact) open @endif>
                <summary>
                    <span class="sec-ico"><i class="bi bi-person-vcard"></i></span>
                    <span class="sec-copy">
                        <strong>Contact info</strong>
                        <em>{{ $user->email }}@if($user->phone) · {{ $user->phone }}@endif</em>
                    </span>
                    <i class="bi bi-chevron-right sec-chevron"></i>
                </summary>
                <div class="sec-body pt-4">
                    @if($errors->has('email') || $errors->has('phone'))
                    <div class="bg-rose-50 border border-rose-200 text-rose-800 p-3.5 rounded-2xl mb-4 text-xs">
                        <ul class="mb-0 ps-3">
                            @foreach($errors->get('email') as $e)<li>{{ $e }}</li>@endforeach
                            @foreach($errors->get('phone') as $e)<li>{{ $e }}</li>@endforeach
                        </ul>
                    </div>
                    @endif
                    <form method="POST" action="{{ route('profile.update') }}" data-av-who="self">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="name" value="{{ $user->name }}">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Email Address <span class="req-star" aria-hidden="true">*</span></label>
                                <input type="email" name="email" class="w-full form-control-clean text-xs font-semibold" value="{{ old('email', $user->email) }}" required>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Phone Number</label>
                                <input type="tel" name="phone" class="w-full form-control-clean text-xs" value="{{ old('phone', $user->phone) }}" placeholder="Mobile number">
                            </div>
                        </div>
                        <p class="sec-note">Nothing changes until you enter the code we email you.</p>
                        <div class="mt-4 flex justify-end">
                            <button type="submit" class="btn-ocean text-xs px-5 py-2.5">
                                <i class="bi bi-envelope-check text-base"></i>
                                <span>Send verification code</span>
                            </button>
                        </div>
                    </form>
                </div>
            </details>

            @if($pendingPassword)
                @include('partials.account-code-card', ['pending' => $pendingPassword])
            @endif

            <details class="sec-item" @if($openPassword) open @endif>
                <summary>
                    <span class="sec-ico"><i class="bi bi-key"></i></span>
                    <span class="sec-copy">
                        <strong>Change password</strong>
                        <em>Use a strong password you do not reuse elsewhere</em>
                    </span>
                    <i class="bi bi-chevron-right sec-chevron"></i>
                </summary>
                <div class="sec-body pt-4">
                    @if($errors->has('current_password') || $errors->has('password'))
                    <div class="bg-rose-50 border border-rose-200 text-rose-800 p-3.5 rounded-2xl mb-4 text-xs">
                        <ul class="mb-0 ps-3">
                            @foreach($errors->get('current_password') as $e)<li>{{ $e }}</li>@endforeach
                            @foreach($errors->get('password') as $e)<li>{{ $e }}</li>@endforeach
                        </ul>
                    </div>
                    @endif
                    <form method="POST" action="{{ route('profile.password') }}" data-av-who="self">
                        @csrf
                        @method('PUT')
                        <div class="space-y-4">
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Current Password <span class="req-star" aria-hidden="true">*</span></label>
                                <input type="password" name="current_password" class="w-full form-control-clean text-xs" placeholder="Your current password" required>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-slate-600 mb-1">New Password <span class="req-star" aria-hidden="true">*</span></label>
                                    <input type="password" name="password" class="w-full form-control-clean text-xs" placeholder="Password" required>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-600 mb-1">Confirm New Password <span class="req-star" aria-hidden="true">*</span></label>
                                    <input type="password" name="password_confirmation" class="w-full form-control-clean text-xs" placeholder="Password" required>
                                </div>
                            </div>
                        </div>
                        <p class="sec-note">We email a 6-digit code to confirm before the new password is saved.</p>
                        <div class="mt-4 flex justify-end">
                            <button type="submit" class="btn-secondary-clean text-xs px-5 py-2.5">
                                <i class="bi bi-shield-lock text-base"></i>
                                <span>Send verification code</span>
                            </button>
                        </div>
                    </form>
                </div>
            </details>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function previewImage(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const preview = document.getElementById('avatarPreview');
            const placeholder = document.getElementById('avatarPlaceholder');
            preview.src = e.target.result;
            preview.style.display = 'block';
            if (placeholder) placeholder.style.display = 'none';
        }
        reader.readAsDataURL(input.files[0]);
    }
}
</script>
@endpush
