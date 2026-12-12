<?php

namespace App\Http\Controllers;

use App\Models\AmenityItem;
use App\Models\AuditLog;
use App\Models\ChatbotIntent;
use App\Models\Discount;
use App\Models\GalleryPhoto;
use App\Models\PaymentMethod;
use App\Models\ResortActivity;
use App\Models\StaffPermission;
use App\Models\StaffRole;
use App\Models\SystemSetting;
use App\Models\TourAsset;
use App\Models\UnitVariant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WebFileMaintenanceController extends Controller
{
    public function index()
    {
        return redirect()->route('maintenance.section', 'variants');
    }

    public function section(string $section)
    {
        if ($section === 'gateway') {
            return redirect()->route('maintenance.section', 'payments');
        }
        if ($section === 'activities') {
            return redirect()->route('activities.manage');
        }
        if (in_array($section, ['replies', 'assistant'], true)) {
            return redirect()->route('chatbot.index', ['tab' => $section]);
        }
        if (in_array($section, ['resort', 'rules'], true)) {
            return redirect()->route('utilities.index', ['tab' => $section === 'resort' ? 'resort' : 'property']);
        }

        $recordTabs = [
            'accounts'  => 'users',
        ];

        if (isset($recordTabs[$section])) {
            return view('maintenance.index', $this->counts() + app(WebControllers::class)->settingsViewData(request()) + [
                'section' => $section,
                'onlyTab' => $recordTabs[$section],
                'rows'    => collect(),
            ]);
        }

        if (in_array($section, ['vat', 'discounts'], true)) {
            $taxConfig = app(\App\Services\Tax\TaxConfigurationService::class)->current();
            $taxHistory = \App\Models\TaxConfiguration::query()->with('creator:id,name')->latest('id')->limit(20)->get();
            $vatBookings = \App\Models\Booking::query()
                ->whereNotIn('status', [\App\Models\Booking::STATUS_CANCELLED, \App\Models\Booking::STATUS_EXPIRED])
                ->get(['total_amount', 'taxable_amount', 'tax_amount', 'discount_amount']);
            $vatSummary = [
                'gross' => round((float) $vatBookings->sum('total_amount'), 2),
                'vat_deducted' => round((float) $vatBookings->sum('tax_amount'), 2),
                'net_sales' => round((float) $vatBookings->sum(fn ($b) => (float) ($b->tax_amount > 0 ? $b->taxable_amount : $b->total_amount)), 2),
                'discounts_total' => round((float) $vatBookings->sum('discount_amount'), 2),
                'count' => $vatBookings->count(),
            ];
            $discountRows = $this->rows('discounts');
            $activeTab = ($section === 'discounts' || request()->query('tab') === 'discounts' || session('fm_active_tab') === 'discounts')
                ? 'discounts'
                : 'vat';

            return view('maintenance.index', $this->counts() + [
                'section' => 'vat',
                'activeTab' => $activeTab,
                'rows' => $discountRows,
                'discountRows' => $discountRows,
                'taxConfig' => $taxConfig,
                'taxHistory' => $taxHistory,
                'vatSummary' => $vatSummary,
            ]);
        }

        if ($section === 'exclusive') {
            $copy = \App\Models\Booking::exclusiveCopy();

            return view('maintenance.index', $this->counts() + [
                'section' => 'exclusive',
                'rows' => collect(),
                'exclusiveTitle' => $copy['title'],
                'exclusiveDescription' => $copy['description'],
                'exclusiveInformation' => $copy['information'],
                'exclusiveRate' => \App\Models\SystemSetting::get('exclusive_nightly_rate', ''),
                'exclusiveOccasions' => \App\Models\SystemSetting::get('exclusive_occasions', implode("\n", \App\Models\Booking::EXCLUSIVE_OCCASIONS)),
                'exclusiveComputed' => app(\App\Services\BookingService::class)->exclusiveNightlyRate(),
            ]);
        }

        abort_unless($this->isSection($section), 404);

        return view('maintenance.index', $this->counts() + [
            'section' => $section,
            'rows'    => $this->rows($section),
        ]);
    }

    public function store(Request $request, string $section)
    {
        abort_unless($this->isSection($section), 404);
        $data = $this->validated($request, $section);
        $model = $this->model($section)::create($data + $this->uploads($request, $section));
        $this->syncGcashAccount($section, $model);
        AuditLog::log('file_maintenance_created', $model, null, ['section' => $section] + $model->toArray());

        $message = $this->label($section).' added.';
        if ($section === 'payments' && $model->is_active && ! $model->offeredToGuests()) {
            $message .= ' Enter the account number so guests can choose it.';
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'record' => $model->fresh(),
            ], 201);
        }

        return redirect()
            ->to($this->listUrl($section))
            ->with('success', $message);
    }

    public function update(Request $request, string $section, int $id)
    {
        abort_unless($this->isSection($section), 404);
        $row = $this->model($section)::findOrFail($id);
        $data = $this->validated($request, $section, $row);
        $uploads = $this->uploads($request, $section, $row);
        $old = $row->toArray();
        $row->update($data + $uploads);
        $this->syncGcashAccount($section, $row);
        $syncedCount = 0;
        if ($section === 'roles' && $request->boolean('sync_existing_staff', true)) {
            $syncedCount = $this->syncStaffForRole($row, (string) ($old['position'] ?? ''));
        }
        AuditLog::log('file_maintenance_updated', $row, ['section' => $section] + $old, ['section' => $section] + $row->fresh()->toArray());

        $msg = $this->label($section).' updated.';
        if ($syncedCount > 0) {
            $msg .= ' '.$syncedCount.' assigned staff '.($syncedCount === 1 ? 'account was' : 'accounts were').' synced.';
        }

        return redirect()
            ->to($this->listUrl($section))
            ->with('success', $msg);
    }

    public function destroy(string $section, int $id)
    {
        abort_unless($this->isSection($section), 404);
        $row = $this->model($section)::findOrFail($id);
        if ($section === 'roles') {
            $assigned = $row->assignedStaffCount();
            if ($assigned > 0) {
                return back()->with('error', "Cannot remove \"{$row->name}\" because {$assigned} staff ".($assigned === 1 ? 'member currently holds' : 'members currently hold').' this job. Reassign them in Staff Role Management first.');
            }
        }
        if ($section !== 'variants' && ($row->is_system ?? false) === true) {
            return back()->with('error', 'Built-in records stay in the system.');
        }
        if ($section === 'activities' && $row->image_path) {
            Storage::disk('public')->delete($row->image_path);
        }

        $reassignedSummary = '';
        if ($section === 'variants') {
            $deletedSlug = (string) $row->slug;
            AuditLog::log('file_maintenance_removed', $row, ['section' => $section] + $row->toArray(), null);
            $row->delete();

            $affectedUnits = \App\Models\AccommodationUnit::query()
                ->where('variant', $deletedSlug)
                ->get();

            if ($affectedUnits->isNotEmpty()) {
                $replacements = [];
                foreach (['room', 'cottage'] as $kind) {
                    $fallback = UnitVariant::query()
                        ->where('is_active', true)
                        ->where(fn ($q) => $q->where('applies_to', 'both')->orWhere('applies_to', $kind))
                        ->orderBy('sort_order')
                        ->orderBy('id')
                        ->first();
                    if (! $fallback) {
                        $fallback = UnitVariant::query()
                            ->where(fn ($q) => $q->where('applies_to', 'both')->orWhere('applies_to', $kind))
                            ->orderBy('sort_order')
                            ->orderBy('id')
                            ->first();
                    }
                    $replacements[$kind] = $fallback;
                }

                $sync = app(\App\Services\SupabaseSyncService::class);
                foreach ($affectedUnits as $unit) {
                    $fallback = $replacements[$unit->unit_type] ?? null;
                    $unit->variant = $fallback ? (string) $fallback->slug : '';
                    $unit->save();
                    try {
                        $sync->pushUnit($unit);
                    } catch (\Throwable) {
                        // Keep local removal working even if Supabase sync is offline.
                    }
                }

                $count = $affectedUnits->count();
                $reassignedSummary = ' '.$count.' '.($count === 1 ? 'unit was' : 'units were').' updated across the system.';
            }

            return redirect()
                ->to($this->listUrl($section))
                ->with('success', $this->label($section).' removed.'.$reassignedSummary);
        }

        AuditLog::log('file_maintenance_removed', $row, ['section' => $section], null);
        $row->delete();

        return redirect()
            ->to($this->listUrl($section))
            ->with('success', $this->label($section).' removed.');
    }

    public function installPayments(Request $request)
    {
        $request->validate([
            'codes'   => 'nullable|array|max:100',
            'codes.*' => 'string|max:40',
            'group'   => 'nullable|string|max:40',
        ]);
        $known = collect(PaymentMethod::presets())->keyBy('code');
        $codes = collect($request->input('codes', []));
        if ($request->filled('group')) {
            $group = (string) $request->input('group');
            $codes = $known->filter(fn ($preset) => $preset['group'] === $group)->keys();
        }

        $added = [];
        foreach ($codes as $code) {
            $code = (string) $code;
            $preset = $known->get($code);
            if (! $preset || PaymentMethod::query()->where('code', $code)->exists()) {
                continue;
            }
            $added[] = PaymentMethod::create([
                'code' => $preset['code'],
                'name' => $preset['name'],
                'kind' => $preset['kind'],
                'instructions' => $preset['instructions'],
                'icon' => $preset['icon'],
                'sort_order' => $preset['sort_order'],
                'is_system' => false,
                'is_active' => true,
            ]);
        }

        if ($added === []) {
            return redirect()
                ->route('maintenance.section', 'payments')
                ->with('success', 'Those payments are already in the list.');
        }

        $names = collect($added)->pluck('name')->join(', ');
        $needsAccount = collect($added)->contains(fn (PaymentMethod $row) => ! in_array($row->kind, ['cash', 'card'], true));
        $message = $names.' added.';
        if ($needsAccount) {
            $message .= ' Enter the account number on each one. It appears on every booking form once that number is saved.';
        }

        return redirect()
            ->route('maintenance.section', 'payments')
            ->with('success', $message);
    }

    private function isSection(string $section): bool
    {
        return in_array($section, ['variants', 'payments', 'amenities', 'replies', 'discounts', 'roles'], true);
    }

    private function listUrl(string $section): string
    {
        return $section === 'replies'
            ? route('chatbot.index', ['tab' => 'replies'])
            : route('maintenance.section', $section);
    }

    private function label(string $section): string
    {
        return match ($section) {
            'activities' => 'Activity',
            'variants'   => 'Variant',
            'payments'   => 'Payment method',
            'amenities'  => 'Amenity',
            'discounts'  => 'Discount',
            'roles'      => 'Staff role',
            'replies'    => 'Chat reply',
            default      => 'Record',
        };
    }

    private function model(string $section): string
    {
        return match ($section) {
            'activities' => ResortActivity::class,
            'variants'   => UnitVariant::class,
            'payments'   => PaymentMethod::class,
            'amenities'  => AmenityItem::class,
            'discounts'  => Discount::class,
            'roles'      => StaffRole::class,
            'replies'    => ChatbotIntent::class,
        };
    }

    private function rows(string $section)
    {
        $query = $this->model($section)::query();
        if ($section === 'replies') {
            return $query->orderBy('category')->orderBy('keyword')->get();
        }
        if ($section === 'variants') {
            return $query->orderByRaw('LOWER(label) ASC')->orderBy('id')->get();
        }
        if ($section === 'amenities') {
            return $query->orderByRaw('LOWER(name) ASC')->get();
        }
        if ($section === 'discounts') {
            return $query->orderByDesc('is_active')->orderByDesc('id')->get();
        }
        if ($section === 'roles') {
            return $query->where('slug', '!=', 'housekeeping')->orderByRaw('LOWER(name) ASC')->orderBy('id')->get();
        }

        return $query->orderBy('sort_order')->orderBy('id')->get();
    }

    private function counts(): array
    {
        return [
            'activityCount' => ResortActivity::query()->count(),
            'variantCount'  => UnitVariant::query()->count(),
            'paymentCount'  => PaymentMethod::query()->count(),
            'amenityCount'  => AmenityItem::query()->count(),
            'discountCount' => Discount::ready() ? Discount::query()->count() : 0,
            'roleCount'     => StaffRole::ready() ? StaffRole::query()->where('slug', '!=', 'housekeeping')->count() : 0,
            'replyCount'    => ChatbotIntent::query()->count(),
            'galleryCount'  => GalleryPhoto::query()->count(),
            'tourCount'     => TourAsset::query()->count(),
            'userCount'     => User::query()->count(),
        ];
    }

    private function validated(Request $request, string $section, $row = null): array
    {
        if ($section === 'activities') {
            $data = $request->validate([
                'title'       => 'required|string|max:80',
                'description' => 'nullable|string|max:500',
                'schedule'    => 'nullable|string|max:120',
                'price'       => 'nullable|numeric|min:0',
                'max_guests'  => 'nullable|integer|min:1|max:500',
                'daily_limit' => 'nullable|integer|min:1|max:5000',
                'icon'        => 'nullable|string|max:40',
                'sort_order'  => 'nullable|integer|min:0',
                'is_active'   => 'nullable|boolean',
                'is_bookable' => 'nullable|boolean',
                'image'       => 'nullable|image|mimes:jpg,jpeg,png,webp|max:8192',
            ]);
            unset($data['image']);
            $data['max_guests'] = isset($data['max_guests']) ? (int) $data['max_guests'] : null;
            $data['daily_limit'] = isset($data['daily_limit']) ? (int) $data['daily_limit'] : null;
            $data['icon'] = ($data['icon'] ?? null) ?: 'bi-water';
            $data['is_active'] = $request->boolean('is_active', true);
            $data['is_bookable'] = $request->boolean('is_bookable');
            $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

            return $data;
        }

        if ($section === 'variants') {
            $request->merge([
                'label' => trim((string) $request->input('label')),
            ]);
            $slugRule = Rule::unique('unit_variants', 'slug');
            if ($row) {
                $slugRule->ignore($row->id);
            }
            $data = $request->validate([
                'label'      => [
                    'required',
                    'string',
                    'max:80',
                    function (string $attribute, mixed $value, \Closure $fail) use ($row) {
                        $normalized = mb_strtolower(trim((string) $value));
                        $exists = UnitVariant::query()
                            ->whereRaw('LOWER(TRIM(label)) = ?', [$normalized])
                            ->when($row, fn ($q) => $q->whereKeyNot($row->id))
                            ->exists();
                        if ($exists) {
                            $fail('This variant already exists. Duplicate entries are not allowed.');
                        }
                    },
                ],
                'slug'       => ['nullable', 'string', 'max:40', 'alpha_dash', $slugRule],
                'applies_to' => 'required|in:room,cottage,both',
                'price_per_night' => 'nullable|numeric|min:0|max:1000000',
                'is_deluxe'  => 'nullable|boolean',
                'sort_order' => 'nullable|integer|min:0',
                'is_active'  => 'nullable|boolean',
            ]);
            if ($row?->is_system || ($row && ! $request->filled('slug'))) {
                $data['slug'] = $row->slug;
            } else {
                $base = Str::slug((string) (($data['slug'] ?? null) ?: $data['label'])) ?: 'variant';
                $slug = $base;
                $n = 2;
                while (UnitVariant::query()->where('slug', $slug)->when($row, fn ($q) => $q->whereKeyNot($row->id))->exists()) {
                    $slug = $base.'-'.$n;
                    $n++;
                }
                $data['slug'] = $slug;
            }
            $data['price_per_night'] = ($data['price_per_night'] ?? '') === '' ? null : $data['price_per_night'];
            $data['is_deluxe'] = $request->exists('is_deluxe')
                ? $request->boolean('is_deluxe')
                : (bool) ($row->is_deluxe ?? false);
            $data['is_active'] = $request->boolean('is_active', true);
            $data['sort_order'] = $request->exists('sort_order')
                ? (int) $request->input('sort_order')
                : (int) ($row->sort_order ?? ((int) UnitVariant::query()->max('sort_order') + 1));

            return $data;
        }

        if ($section === 'payments') {
            $codeRule = Rule::unique('payment_methods', 'code');
            if ($row) {
                $codeRule->ignore($row->id);
            }
            $data = $request->validate([
                'name'            => 'required|string|max:80',
                'code'            => ['nullable', 'string', 'max:40', 'alpha_dash', $codeRule],
                'kind'            => $row?->is_system ? 'nullable' : 'required|in:cash,ewallet,bank,card,online',
                'instructions'    => 'nullable|string|max:400',
                'account_name'    => 'nullable|string|max:80',
                'account_number'  => 'nullable|string|max:40',
                'icon'            => 'nullable|string|max:40',
                'sort_order'      => 'nullable|integer|min:0',
                'is_active'       => 'nullable|boolean',
                'qr_image'        => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
                'remove_qr'       => 'nullable|boolean',
            ]);
            unset($data['qr_image'], $data['remove_qr']);
            if ($row?->is_system) {
                $data['code'] = $row->code;
                $data['kind'] = $row->kind;
            } elseif ($row && ! $request->filled('code')) {
                $data['code'] = $row->code;
            } else {
                $base = Str::slug(($data['code'] ?? null) ?: $data['name'], '_') ?: 'method';
                $code = $base;
                $n = 2;
                while (PaymentMethod::query()->where('code', $code)->when($row, fn ($q) => $q->whereKeyNot($row->id))->exists()) {
                    $code = $base.'_'.$n;
                    $n++;
                }
                $data['code'] = $code;
            }
            $data['is_active'] = $request->boolean('is_active', true);
            $data['sort_order'] = $request->exists('sort_order')
                ? (int) $request->input('sort_order')
                : (int) ($row->sort_order ?? 0);
            $data['icon'] = ($data['icon'] ?? null) ?: match ($data['kind']) {
                'cash' => 'bi-cash-stack',
                'card' => 'bi-credit-card-fill',
                'bank' => 'bi-bank',
                'online' => 'bi-globe2',
                default => 'bi-phone-fill',
            };

            return $data;
        }

        if ($section === 'discounts') {
            $codeInput = strtoupper(trim((string) $request->input('code', '')));
            $rawName = trim((string) $request->input('name', ''));
            if ($rawName === '__custom__') {
                $rawName = trim((string) $request->input('custom_name', ''));
            }
            $request->merge([
                'name' => $rawName,
                'code' => $codeInput !== '' ? $codeInput : null,
            ]);
            $codeRule = Rule::unique('discounts', 'code');
            if ($row) {
                $codeRule->ignore($row->id);
            }
            $data = $request->validate([
                'name'        => ['required', 'string', 'min:2', 'max:120'],
                'code'        => ['nullable', 'string', 'max:40', 'alpha_dash', $codeRule],
                'type'        => 'required|in:percent,fixed',
                'value'       => ['required', 'numeric', 'min:0.01', $request->input('type') === 'percent' ? 'max:100' : 'max:1000000'],
                'applies_to'   => 'required|in:all,room,cottage,activity',
                'min_amount'   => 'nullable|numeric|min:0|max:10000000',
                'max_bookings' => 'nullable|integer|min:0|max:100000',
                'valid_from'   => 'nullable|date',
                'valid_until'  => 'nullable|date|after_or_equal:valid_from',
                'requires_id'  => 'nullable|boolean',
                'description'  => 'nullable|string|max:500',
                'is_active'    => 'nullable|boolean',
            ]);
            $data['min_amount'] = (float) ($data['min_amount'] ?? 0);
            $maxBookingsRaw = $data['max_bookings'] ?? null;
            $data['max_bookings'] = ($maxBookingsRaw !== null && (int) $maxBookingsRaw > 0) ? (int) $maxBookingsRaw : null;
            $data['requires_id'] = $request->boolean('requires_id');
            $data['is_active'] = $request->boolean('is_active', true);

            return $data;
        }

        if ($section === 'roles') {
            $data = $request->validate([
                'name'           => 'required|string|min:2|max:100',
                'position'       => 'required|string|min:2|max:100',
                'department'     => 'required|string|min:2|max:100',
                'description'    => 'nullable|string|max:500',
                'allow_multiple' => 'nullable|boolean',
                'is_active'      => 'nullable|boolean',
                'modules'        => 'required|array|min:1',
            ], [
                'modules.required' => 'Choose at least one module permission for this job role.',
                'modules.min'      => 'Choose at least one module permission for this job role.',
            ]);

            $cleanModules = [];
            $allowedModules = StaffPermission::visibleModules();
            foreach ((array) $request->input('modules', []) as $modKey => $modCfg) {
                if (! isset($allowedModules[$modKey])) {
                    continue;
                }
                $enabled = is_array($modCfg) && ! empty($modCfg['enabled']);
                if (! $enabled) {
                    continue;
                }
                $allowedActions = $allowedModules[$modKey]['actions'];
                $picked = array_values(array_intersect(
                    array_map('strval', (array) ($modCfg['actions'] ?? [])),
                    $allowedActions
                ));
                if ($picked === []) {
                    $picked = ['view'];
                }
                $cleanModules[$modKey] = $picked;
            }

            if ($cleanModules === []) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'modules' => 'Enable at least one module permission for this job role.',
                ]);
            }

            $data['name'] = trim($data['name']);
            $data['position'] = trim($data['position']);
            $data['department'] = trim($data['department']);
            $data['description'] = filled($data['description'] ?? null) ? trim((string) $data['description']) : null;
            $data['modules'] = $cleanModules;
            $data['allow_multiple'] = $request->boolean('allow_multiple');
            $data['is_active'] = $request->boolean('is_active', true);

            if (! $row) {
                $data['slug'] = StaffRole::uniqueSlug($data['name']);
                $data['is_system'] = false;
                $data['sort_order'] = (int) StaffRole::query()->max('sort_order') + 1;
            }

            return $data;
        }

        if ($section === 'replies') {
            $data = $request->validate([
                'keyword'   => 'required|string|max:255',
                'category'  => 'required|in:'.implode(',', ChatbotIntent::CATEGORIES),
                'response'  => 'required|string|max:2000',
                'is_active' => 'nullable|boolean',
            ]);
            $data['keyword'] = trim($data['keyword']);
            $data['response'] = trim($data['response']);
            $data['is_active'] = $request->boolean('is_active', true);

            return $data;
        }

        $request->merge([
            'name' => \App\Support\AmenityDictionary::normalizeName((string) $request->input('name')),
        ]);
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:80',
                function (string $attribute, mixed $value, \Closure $fail) use ($row) {
                    $duplicate = AmenityItem::findDuplicate((string) $value, $row?->id);
                    if ($duplicate) {
                        $fail('This amenity already exists ("'.$duplicate->name.'"). Duplicate entries are not allowed.');

                        return;
                    }
                    $badWord = \App\Support\AmenityDictionary::firstInvalidWord((string) $value);
                    if ($badWord !== null) {
                        $fail('"'.$badWord.'" is not a valid English dictionary word.');
                    }
                },
            ],
            'applies_to' => 'nullable|in:room,cottage,both',
            'icon'       => 'nullable|string|max:40',
            'sort_order' => 'nullable|integer|min:0',
            'is_active'  => 'nullable|boolean',
        ]);
        $data['name'] = \App\Support\AmenityDictionary::normalizeName($data['name']);
        $data['applies_to'] = $request->filled('applies_to')
            ? (string) $request->input('applies_to')
            : ($row?->applies_to ?? 'both');
        $data['is_active'] = $request->boolean('is_active', true);
        $data['icon'] = $request->filled('icon')
            ? $data['icon']
            : ($row?->icon ?? 'bi-check2-square');
        $data['sort_order'] = $request->exists('sort_order')
            ? (int) $request->input('sort_order')
            : (int) ($row?->sort_order ?? ((int) AmenityItem::query()->max('sort_order') + 1));

        return $data;
    }

    private function uploads(Request $request, string $section, $row = null): array
    {
        if ($section === 'payments') {
            if ($request->hasFile('qr_image')) {
                if ($row?->qr_path) {
                    Storage::disk('public')->delete($row->qr_path);
                }

                return ['qr_path' => $request->file('qr_image')->store('payment-qr', 'public')];
            }
            if ($row?->qr_path && $request->boolean('remove_qr')) {
                Storage::disk('public')->delete($row->qr_path);

                return ['qr_path' => null];
            }

            return [];
        }
        if ($section !== 'activities' || ! $request->hasFile('image')) {
            return [];
        }
        if ($row?->image_path) {
            Storage::disk('public')->delete($row->image_path);
        }

        return ['image_path' => $request->file('image')->store('activities', 'public')];
    }

    private function syncGcashAccount(string $section, $row): void
    {
        if ($section !== 'payments') {
            return;
        }

        $code = (string) ($row->code ?? '');
        if ($code === 'gcash') {
            if (filled($row->account_name ?? null)) {
                SystemSetting::set('gcash_name', (string) $row->account_name);
            }
            if (filled($row->account_number ?? null)) {
                SystemSetting::set('gcash_number', (string) $row->account_number);
            }
        } elseif ($code === 'gotyme') {
            if (filled($row->account_name ?? null)) {
                SystemSetting::set('gotyme_name', (string) $row->account_name);
            }
            if (filled($row->account_number ?? null)) {
                SystemSetting::set('gotyme_number', (string) $row->account_number);
            }
        } elseif ($code === 'card') {
            if (filled($row->account_name ?? null)) {
                SystemSetting::set('card_name', (string) $row->account_name);
            }
            if (filled($row->account_number ?? null)) {
                SystemSetting::set('card_number', (string) $row->account_number);
            }
        }
    }

    /**
     * Sync updated position, department, and module permissions to existing staff holding this role.
     */
    private function syncStaffForRole(StaffRole $role, string $previousPosition): int
    {
        $matchPositions = array_values(array_unique(array_filter([
            mb_strtolower(trim($previousPosition)),
            mb_strtolower(trim($role->position)),
        ])));
        if ($matchPositions === []) {
            return 0;
        }

        $staffUsers = User::query()
            ->where('role', 'staff')
            ->whereIn(\Illuminate\Support\Facades\DB::raw('lower(trim(position))'), $matchPositions)
            ->get();

        $modules = is_array($role->modules) ? $role->modules : [];
        foreach ($staffUsers as $staff) {
            $staff->update([
                'position'   => $role->position,
                'department' => $role->department,
            ]);
            $staff->permissions()->delete();
            foreach ($modules as $moduleKey => $actions) {
                $cleanActions = array_values(array_filter(array_map('strval', (array) $actions)));
                if ($cleanActions !== []) {
                    $staff->permissions()->create([
                        'module'  => $moduleKey,
                        'actions' => $cleanActions,
                    ]);
                }
            }
        }

        return $staffUsers->count();
    }
}
