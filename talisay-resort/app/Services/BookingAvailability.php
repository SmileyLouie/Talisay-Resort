<?php

namespace App\Services;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use Carbon\Carbon;
use Illuminate\Http\Request;

class BookingAvailability
{
    public function selection(Request $request): array
    {
        $data = $request->validate([
            'check_in' => 'required|date_format:Y-m-d',
            'check_out' => 'nullable|required_without:hour_start|date_format:Y-m-d|after:check_in',
            'hour_start' => ['nullable', 'date_format:H:i', 'required_with:hours_count'],
            'hours_count' => 'nullable|required_with:hour_start|integer|min:1|max:12',
        ]);

        $data['check_out'] ??= Carbon::parse($data['check_in'].' '.$data['hour_start'])
            ->addHours((int) $data['hours_count'])->ceilDay()->toDateString();

        return $data;
    }

    public function unit(AccommodationUnit $unit, array $selection, array $excluded = []): array
    {
        $hour = $selection['hour_start'] ?? null;
        $available = $unit->is_available && (! $hour || $unit->allowsHourly())
            && ! $unit->isBlockedOnDates($selection['check_in'], $selection['check_out'])
            && ! Booking::getConflictingBooking($unit->id, $selection['check_in'], $selection['check_out'],
                $excluded, $hour, isset($selection['hours_count']) ? (int) $selection['hours_count'] : null);

        return [
            'available' => $available,
            'code' => $available ? null : 'room_unavailable',
            'message' => $available ? null : "{$unit->unit_number} is unavailable for the selected dates.",
        ];
    }
}
