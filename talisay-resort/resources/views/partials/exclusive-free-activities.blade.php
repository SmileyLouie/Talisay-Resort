@php $freeActivities = $activities ?? \App\Models\ResortActivity::bookable(); @endphp
@once
<style>
    .ex-free-acts { display: flex; gap: 10px; align-items: flex-start; padding: 12px 14px; border-radius: 14px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; font-size: 13px; line-height: 1.55; }
    .ex-free-acts > i { font-size: 18px; line-height: 1.2; }
    .ex-free-acts strong { display: block; color: #064e3b; }
    .ex-free-acts p { margin: 2px 0 0; }
    html[data-theme="dark"] .ex-free-acts { background: #10301f; border-color: #1f5135; color: #a7f3d0; }
    html[data-theme="dark"] .ex-free-acts strong { color: #d1fae5; }
</style>
@endonce
<div class="ex-free-acts">
    <i class="bi bi-gift"></i>
    <div>
        @if($freeActivities->isNotEmpty())
            <strong>{{ $freeActivities->count() === 1 ? 'The activity is' : 'All '.$freeActivities->count().' activities are' }} free</strong>
            <p>{{ $freeActivities->pluck('title')->join(', ', ' and ') }} {{ $freeActivities->count() === 1 ? 'is' : 'are' }} booked for the whole group automatically at no extra cost. The total covers only the rooms and cottages.</p>
        @else
            <strong>Activities are free</strong>
            <p>No activities are open right now. Any activity added later is free on an exclusive booking.</p>
        @endif
    </div>
</div>
