<?php

namespace App\Services;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\BookingGuest;
use App\Models\Discount;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class BookingChangeParty
{
    public function roster(Collection $bookings): array
    {
        $roster = [];
        $bookings = (new Booking)->newCollection($bookings->all())->loadMissing(['guests.discountClaim', 'discountClaims']);
        foreach ($bookings as $booking) {
            $guests = $booking->guests;
            foreach ($guests as $guest) {
                $claim = $guest->discountClaim
                    ?? ($guest->booking_discount_claim_id ? $booking->discountClaims->firstWhere('id', $guest->booking_discount_claim_id) : null);
                $roster['guest:'.$guest->id] = [
                    'id' => $guest->id,
                    'booking_id' => $booking->id,
                    'unit_id' => $booking->accommodation_unit_id,
                    'first_name' => (string) $guest->first_name,
                    'middle_name' => $guest->middle_name !== null ? (string) $guest->middle_name : null,
                    'last_name' => (string) $guest->last_name,
                    'name' => $guest->fullName(),
                    'age' => $guest->age !== null ? (int) $guest->age : null,
                    'guest_category' => $guest->guest_category ?: ($guest->age !== null ? BookingGuest::categoryForAge((int) $guest->age) : BookingGuest::CATEGORY_ADULT),
                    'adult' => $guest->age === null ? $guest->guest_category === BookingGuest::CATEGORY_ADULT : $guest->age >= 18,
                    'claim_id' => $guest->booking_discount_claim_id,
                    'primary' => (bool) $guest->is_primary,
                    'discount_id' => $claim?->discount_id ?? $guest->discount_id,
                    'discount_name' => $claim?->discount_name,
                    'discount_status' => $claim?->status,
                    'discount_id_number' => $claim?->id_number,
                    'is_new' => false,
                ];
            }

            $missing = max(0, (int) $booking->guests_count - $guests->count());
            $missingChildren = min($missing, max(0, $booking->partyBreakdown()['children'] - $guests->filter(
                fn (BookingGuest $guest) => $guest->age === null ? $guest->guest_category !== BookingGuest::CATEGORY_ADULT : $guest->age < 18
            )->count()));
            for ($index = 0; $index < $missing; $index++) {
                $isAdult = $index < $missing - $missingChildren;
                $roster["place:{$booking->id}:$index"] = [
                    'id' => null,
                    'booking_id' => $booking->id,
                    'unit_id' => $booking->accommodation_unit_id,
                    'first_name' => '',
                    'middle_name' => null,
                    'last_name' => '',
                    'name' => 'Guest '.($guests->count() + $index + 1),
                    'age' => null,
                    'guest_category' => $isAdult ? BookingGuest::CATEGORY_ADULT : BookingGuest::CATEGORY_CHILD,
                    'adult' => $isAdult,
                    'claim_id' => null,
                    'primary' => false,
                    'discount_id' => null,
                    'discount_name' => null,
                    'discount_status' => null,
                    'discount_id_number' => null,
                    'is_new' => false,
                ];
            }
        }

        return $roster;
    }

    /**
     * Merge added/edited guest details and validate newly declared per-guest discounts
     * using the same rules as the original booking workflow.
     *
     * @param  array<string, array<string, mixed>>  $roster
     * @param  array<string, array<string, mixed>>  $details
     * @param  array<string, string>  $proofPaths
     * @return array{roster: array<string, array<string, mixed>>, new_claims: array<string, array<string, mixed>>, edited_keys: array<int, string>, added_keys: array<int, string>}
     */
    public function mergeDetails(
        array $roster,
        array $details,
        Collection $existingBookings,
        array $proofPaths = [],
        bool $requireProofFiles = false,
        array $assignments = []
    ): array {
        $merged = $roster;
        $newClaims = [];
        $editedKeys = [];
        $addedKeys = [];

        // Collect existing non-rejected ID numbers on the reservation for duplicate checks
        $seenIdNumbers = [];
        foreach ($existingBookings as $b) {
            foreach ($b->discountClaims as $existingClaim) {
                if ($existingClaim->status !== BookingDiscountClaim::STATUS_REJECTED && ! empty($existingClaim->id_number)) {
                    $norm = mb_strtolower(trim((string) $existingClaim->id_number));
                    if ($norm !== '') {
                        $seenIdNumbers[$norm] = 'existing:'.$existingClaim->id;
                    }
                }
            }
        }

        // Validate that every newly assigned guest key (new:*) has details provided
        foreach ($assignments as $key => $unitId) {
            if (str_starts_with((string) $key, 'new:') && $unitId !== null && ! isset($details[$key])) {
                throw ValidationException::withMessages([
                    'guest_details' => 'Enter First Name, Last Name, and Age for every newly added guest.',
                ]);
            }
        }

        $discountIds = collect($details)->pluck('discount_id')->filter()->map(fn ($id) => (int) $id)->unique()->all();
        $discounts = $discountIds ? Discount::whereIn('id', $discountIds)->where('is_active', true)->get()->keyBy('id') : collect();

        foreach ($details as $key => $entry) {
            $key = (string) $key;
            $isNew = str_starts_with($key, 'new:');
            $assignedUnit = array_key_exists($key, $assignments) ? $assignments[$key] : ($merged[$key]['unit_id'] ?? null);

            // If a guest was removed (unit_id === null), ignore any stale edit/discount payload for them
            if ($assignedUnit === null && array_key_exists($key, $assignments)) {
                continue;
            }

            if (! $isNew && ! isset($merged[$key])) {
                throw ValidationException::withMessages(['guest_details' => 'Unknown guest selected for editing.']);
            }

            $first = trim((string) ($entry['first_name'] ?? ''));
            $middle = trim((string) ($entry['middle_name'] ?? ''));
            $last = trim((string) ($entry['last_name'] ?? ''));
            $ageRaw = $entry['age'] ?? null;

            if ($first === '' || $last === '' || $ageRaw === null || $ageRaw === '') {
                throw ValidationException::withMessages([
                    'guest_details' => 'First Name, Last Name, and Age are required for every added or edited guest.',
                ]);
            }
            $age = (int) $ageRaw;
            if ($age < 0 || $age > 120) {
                throw ValidationException::withMessages([
                    'guest_details' => 'Guest age must be between 0 and 120.',
                ]);
            }

            $fullName = trim(implode(' ', array_filter([$first, $middle !== '' ? $middle : null, $last])));
            $category = BookingGuest::categoryForAge($age);
            $isAdult = $age >= 18;

            if ($isNew) {
                $merged[$key] = [
                    'id' => null,
                    'booking_id' => null,
                    'unit_id' => null,
                    'first_name' => $first,
                    'middle_name' => $middle !== '' ? $middle : null,
                    'last_name' => $last,
                    'name' => $fullName,
                    'age' => $age,
                    'guest_category' => $category,
                    'adult' => $isAdult,
                    'claim_id' => null,
                    'primary' => false,
                    'discount_id' => null,
                    'discount_name' => null,
                    'discount_status' => null,
                    'discount_id_number' => null,
                    'is_new' => true,
                ];
                $addedKeys[] = $key;
            } else {
                $prev = $merged[$key];
                // Preserve verified/pending discount eligibility on existing guests; only block Senior age contradiction
                if (! empty($prev['claim_id']) && ($prev['discount_status'] ?? null) !== BookingDiscountClaim::STATUS_REJECTED) {
                    $prevDiscName = mb_strtolower((string) ($prev['discount_name'] ?? ''));
                    if (str_contains($prevDiscName, 'senior') && $age < 60) {
                        throw ValidationException::withMessages([
                            'guest_details' => "Senior Citizen discount for {$fullName} requires age 60 or above.",
                        ]);
                    }
                }
                $changed = ($prev['first_name'] ?? '') !== $first
                    || ($prev['middle_name'] ?? null) !== ($middle !== '' ? $middle : null)
                    || ($prev['last_name'] ?? '') !== $last
                    || ($prev['age'] ?? null) !== $age;
                $merged[$key] = array_replace($prev, [
                    'first_name' => $first,
                    'middle_name' => $middle !== '' ? $middle : null,
                    'last_name' => $last,
                    'name' => $fullName,
                    'age' => $age,
                    'guest_category' => $category,
                    'adult' => $isAdult,
                    'edited' => $changed,
                ]);
                if ($changed) {
                    $editedKeys[] = $key;
                }
            }

            // Handle newly declared guest discount (for new guests or existing guests without an active claim)
            $reqDiscountId = ! empty($entry['discount_id']) ? (int) $entry['discount_id'] : null;
            $hasActiveExistingClaim = ! $isNew
                && ! empty($merged[$key]['claim_id'])
                && ($merged[$key]['discount_status'] ?? null) !== BookingDiscountClaim::STATUS_REJECTED;

            if ($reqDiscountId !== null && ! $hasActiveExistingClaim) {
                $discount = $discounts->get($reqDiscountId);
                if (! $discount) {
                    throw ValidationException::withMessages([
                        'guest_details' => "Selected discount for {$fullName} is no longer active.",
                    ]);
                }
                if ($age <= 2) {
                    throw ValidationException::withMessages([
                        'guest_details' => "Free infants (age 0–2) like {$fullName} already have free admission and cannot stack a discount.",
                    ]);
                }
                if ($discount->isSeniorCitizen() && $age < 60) {
                    throw ValidationException::withMessages([
                        'guest_details' => "Senior Citizen discount for {$fullName} requires age 60 or above.",
                    ]);
                }

                $idNumber = trim((string) ($entry['id_number'] ?? ''));
                $proofPath = $proofPaths[$key] ?? (isset($entry['proof_path']) ? trim((string) $entry['proof_path']) : '');
                $reqIdLabel = $discount->requiredIdSummary() ?: Discount::inferRequiredIdLabel($discount->name);

                if ($discount->requires_id) {
                    if (mb_strlen($idNumber) < 3) {
                        throw ValidationException::withMessages([
                            'guest_details' => "Enter the {$reqIdLabel} number for {$fullName}.",
                        ]);
                    }
                    $normId = mb_strtolower($idNumber);
                    if (isset($seenIdNumbers[$normId])) {
                        throw ValidationException::withMessages([
                            'guest_details' => "Duplicate ID number ({$idNumber}) detected across guests in this reservation.",
                        ]);
                    }
                    $seenIdNumbers[$normId] = $key;

                    if ($requireProofFiles && $proofPath === '') {
                        throw ValidationException::withMessages([
                            'guest_proofs' => "Upload a supporting {$reqIdLabel} photo for {$fullName}.",
                        ]);
                    }
                }

                $newClaims[$key] = [
                    'guest_key' => $key,
                    'discount_id' => $discount->id,
                    'discount_name' => $discount->name,
                    'discount_value' => (float) $discount->value,
                    'discount_applies_to' => $discount->applies_to,
                    'holder_name' => $fullName,
                    'id_number' => $idNumber !== '' ? $idNumber : null,
                    'proof_path' => $proofPath !== '' ? $proofPath : null,
                    'requires_id' => (bool) $discount->requires_id,
                ];
                $merged[$key]['discount_id'] = $discount->id;
                $merged[$key]['discount_name'] = $discount->name;
                $merged[$key]['discount_status'] = BookingDiscountClaim::STATUS_PENDING;
                $merged[$key]['discount_id_number'] = $idNumber !== '' ? $idNumber : null;
            }
        }

        return [
            'roster' => $merged,
            'new_claims' => $newClaims,
            'edited_keys' => array_values(array_unique($editedKeys)),
            'added_keys' => array_values(array_unique($addedKeys)),
        ];
    }

    public function assign(array $roster, array $assignments, Collection $units): array
    {
        if (array_diff_key($roster, $assignments) || array_diff_key($assignments, $roster)) {
            throw ValidationException::withMessages(['guest_assignments' => 'Assign or remove every guest on this reservation.']);
        }

        $parties = array_fill_keys($units->modelKeys(), []);
        foreach ($assignments as $key => $unitId) {
            if ($unitId === null) {
                continue;
            }
            if (! array_key_exists($unitId, $parties)) {
                throw ValidationException::withMessages(['guest_assignments' => 'Assign every remaining guest to a selected accommodation.']);
            }
            $parties[$unitId][$key] = $roster[$key];
        }

        return $units->mapWithKeys(function (AccommodationUnit $unit) use ($parties) {
            $guests = $parties[$unit->id];
            $adults = count(array_filter($guests, fn (array $guest) => $guest['adult']));
            $children = count($guests) - $adults;
            $ages = array_values(array_filter(array_column($guests, 'age'), fn ($a) => $a !== null));
            $error = $adults === 0
                ? "Assign at least one adult to {$unit->unit_number}."
                : $unit->partyProblem($adults, $children, $ages);
            if ($error || count($guests) > $unit->totalCapacityWithExtras()) {
                throw ValidationException::withMessages(['guest_assignments' => $error ?: "{$unit->unit_number} is full."]);
            }

            return [$unit->id => ['guests' => $guests, 'adults' => $adults, 'children' => $children]];
        })->all();
    }

    public function claims(Collection $bookings, array $roster, array $assignments, array &$withdrawn): Collection
    {
        $byUnit = collect();
        foreach ($bookings as $booking) {
            $sourceRoster = array_filter($roster, fn (array $guest) => $guest['booking_id'] === $booking->id);
            foreach ($booking->discountClaims as $claim) {
                $linked = array_filter($sourceRoster, fn (array $guest) => $guest['claim_id'] === $claim->id);
                if (! $linked) {
                    $holder = mb_strtolower(trim($claim->holder_name));
                    $linked = array_filter($sourceRoster, fn (array $guest) =>
                        $guest['id'] !== null && mb_strtolower(trim($guest['name'])) === $holder
                    );
                }
                $key = count($linked) === 1 ? array_key_first($linked) : null;
                if ($key === null) {
                    if ($claim->status === BookingDiscountClaim::STATUS_REJECTED) {
                        continue;
                    }
                    if (count($sourceRoster) === 1) {
                        $key = array_key_first($sourceRoster);
                    } else {
                        $unchanged = count(array_filter($assignments, fn (?int $unit) => $unit === $booking->accommodation_unit_id)) === count($sourceRoster)
                            && collect(array_keys($sourceRoster))->every(fn (string $key) => $assignments[$key] === $booking->accommodation_unit_id);
                        if (! $unchanged) {
                            throw ValidationException::withMessages(['guest_assignments' => 'A discount on this older reservation is missing its guest link. Contact the resort before changing that party.']);
                        }
                    }
                }
                $destination = $key === null ? $booking->accommodation_unit_id : $assignments[$key];
                if ($destination !== null) {
                    $byUnit->put($destination, $byUnit->get($destination, collect())->push(['claim' => $claim, 'guest_key' => $key]));
                } else {
                    $withdrawn[] = $claim->id;
                }
            }
        }

        return $byUnit;
    }
}
