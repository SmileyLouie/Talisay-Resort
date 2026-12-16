<?php

namespace App\Services;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\BookingGuest;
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
                    'id' => $guest->id, 'booking_id' => $booking->id, 'unit_id' => $booking->accommodation_unit_id,
                    'name' => $guest->fullName(), 'age' => $guest->age,
                    'adult' => $guest->age === null ? $guest->guest_category === BookingGuest::CATEGORY_ADULT : $guest->age >= 18,
                    'claim_id' => $guest->booking_discount_claim_id, 'primary' => $guest->is_primary,
                    'discount_name' => $claim?->discount_name,
                    'discount_status' => $claim?->status,
                ];
            }

            $missing = max(0, (int) $booking->guests_count - $guests->count());
            $missingChildren = min($missing, max(0, $booking->partyBreakdown()['children'] - $guests->filter(
                fn (BookingGuest $guest) => $guest->age === null ? $guest->guest_category !== BookingGuest::CATEGORY_ADULT : $guest->age < 18
            )->count()));
            for ($index = 0; $index < $missing; $index++) {
                $roster["place:{$booking->id}:$index"] = [
                    'id' => null, 'booking_id' => $booking->id, 'unit_id' => $booking->accommodation_unit_id,
                    'name' => 'Guest '.($guests->count() + $index + 1), 'age' => null,
                    'adult' => $index < $missing - $missingChildren, 'claim_id' => null, 'primary' => false,
                ];
            }
        }

        return $roster;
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
            $error = $adults === 0
                ? "Assign at least one adult to {$unit->unit_number}."
                : $unit->partyProblem($adults, $children, array_column($guests, 'age'));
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
