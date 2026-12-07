<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ResortActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class WebActivityController extends Controller
{
    public function index()
    {
        $activities = ResortActivity::query()->orderBy('sort_order')->orderBy('id')->get();

        return view('activities.manage', [
            'activities' => $activities,
            'showing' => $activities->where('is_active', true)->count(),
            'bookable' => $activities->where('is_bookable', true)->where('is_active', true)->count(),
        ]);
    }

    public function store(Request $request)
    {
        $activity = ResortActivity::create($this->validated($request) + $this->upload($request));
        AuditLog::log('activity_created', $activity);

        return redirect()->route('activities.manage')->with('success', $activity->title . ' added.');
    }

    public function update(Request $request, ResortActivity $activity)
    {
        $activity->update($this->validated($request, $activity) + $this->upload($request, $activity));
        AuditLog::log('activity_updated', $activity);

        return redirect()->route('activities.manage')->with('success', $activity->title . ' updated.');
    }

    public function updateWithoutId(Request $request)
    {
        $id = $request->input('editing_id') ?: $request->input('id');
        if ($id && ($activity = ResortActivity::find($id))) {
            return $this->update($request, $activity);
        }

        return redirect()->route('activities.manage');
    }

    public function destroy(ResortActivity $activity)
    {
        $hasUpcoming = \App\Models\BookingActivity::query()
            ->where('resort_activity_id', $activity->id)
            ->whereHas('booking', function ($q) {
                $q->whereIn('status', \App\Models\Booking::ACTIVE_STATUSES)
                    ->whereDate('check_out_date', '>=', now()->toDateString());
            })
            ->exists();
        if ($hasUpcoming) {
            return redirect()->route('activities.manage')
                ->with('error', "{$activity->title} cannot be deleted while it has active or upcoming bookings. Mark it unavailable instead.");
        }

        if ($activity->image_path) {
            Storage::disk('public')->delete($activity->image_path);
        }
        AuditLog::log('activity_removed', $activity);
        $activity->delete();

        return redirect()->route('activities.manage')->with('success', 'Activity deleted.');
    }

    private function validated(Request $request, ?ResortActivity $activity = null): array
    {
        $request->merge([
            'title' => trim((string) $request->input('title')),
        ]);
        $data = $request->validate([
            'title' => [
                'required',
                'string',
                'max:80',
                function (string $attribute, mixed $value, \Closure $fail) use ($activity) {
                    $normalized = mb_strtolower(trim((string) $value));
                    $exists = ResortActivity::query()
                        ->whereRaw('LOWER(TRIM(title)) = ?', [$normalized])
                        ->when($activity, fn($q) => $q->whereKeyNot($activity->id))
                        ->exists();
                    if ($exists) {
                        $fail('This activity already exists. Duplicate entries are not allowed.');
                    }
                },
            ],
            'description' => 'required|string|min:10|max:2000',
            'schedule' => 'nullable|string|max:120',
            'duration' => 'nullable|string|max:80',
            'meeting_point' => 'nullable|string|max:160',
            'included' => 'nullable|string|max:500',
            'what_to_bring' => 'nullable|string|max:500',
            'price' => 'required|numeric|min:0|max:1000000',
            'max_guests' => 'nullable|integer|min:1|max:500',
            'daily_limit' => 'nullable|integer|min:1|max:5000',
            'icon' => 'nullable|string|max:40',
            'sort_order' => 'nullable|integer|min:0',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:8192',
        ]);
        unset($data['image']);
        $data['icon'] = ($data['icon'] ?? '') !== '' ? $data['icon'] : 'bi-water';
        $data['price'] = $data['price'] ?? null;
        $data['max_guests'] = isset($data['max_guests']) ? (int) $data['max_guests'] : null;
        $data['daily_limit'] = isset($data['daily_limit']) ? (int) $data['daily_limit'] : null;
        $data['sort_order'] = (int) ($data['sort_order'] ?? ($activity->sort_order ?? 0));
        $data['is_active'] = $request->boolean('is_active', true);
        $data['is_bookable'] = $request->has('is_bookable')
            ? $request->boolean('is_bookable')
            : $data['is_active'];

        return $data;
    }

    private function upload(Request $request, ?ResortActivity $activity = null): array
    {
        if (!$request->hasFile('image')) {
            return [];
        }
        if ($activity?->image_path) {
            Storage::disk('public')->delete($activity->image_path);
        }

        return ['image_path' => $request->file('image')->store('activities', 'public')];
    }
}
