<?php

namespace App\Support;

use App\Models\Departure;
use App\Models\Trip;
use Illuminate\Support\Carbon;

/** Makes a trip's upcoming departures of one kind (group, or private trip dates) match the start dates chosen in the calendar. */
class DepartureSync
{
    /**
     * @param  array<int, string>  $starts  "YYYY-MM-DD" start dates
     * @param  array<string, array{capacity?: int, status?: string, note?: ?string, price?: float|int|null}>  $edits  per-date changes made in the list
     * @return array{created: int, removed: int, with_bookings: int, dates: array<int, string>}
     */
    public static function apply(Trip $trip, array $starts, array $edits = [], string $kind = 'group'): array
    {
        $today = Dates::today();
        $days = max(1, (int) $trip->duration_days);
        $wanted = collect($starts)->filter(fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && $d >= $today)->unique()->sort()->values();

        $existing = $trip->departures()->where('kind', $kind)->whereDate('start_date', '>=', $today)->get()->keyBy(fn (Departure $d) => $d->start_date->toDateString());
        $created = $removed = $withBookings = 0;
        $fields = fn (string $start, ?Departure $row = null): array => self::fields($edits[$start] ?? [], $row);

        foreach ($wanted as $start) {
            $end = Carbon::parse($start)->addDays($days - 1)->toDateString();
            if ($row = $existing->get($start)) {
                // end date follows the trip length; list edits are applied. A row that did not change is left alone:
                // saving a trip with hundreds of departures must not rewrite every one of them.
                $row->fill(['end_date' => $end] + $fields($start, $row));
                if ($row->isDirty()) {
                    $row->save();
                }

                continue;
            }
            // a departure that was deleted earlier is brought back instead of duplicated
            $old = $trip->departures()->onlyTrashed()->where('kind', $kind)->whereDate('start_date', $start)->first();
            if ($old) {
                $old->restore();
                $old->update(['end_date' => $end] + $fields($start, $old));
            } else {
                Departure::create([...['trip_id' => $trip->id, 'start_date' => $start, 'end_date' => $end, 'capacity' => 0, 'status' => 'available', 'kind' => $kind], ...$fields($start)]);
            }
            $created++;
        }

        foreach ($existing as $start => $row) {
            if ($wanted->contains($start)) {
                continue;
            }
            // Any date can be removed, bookings or not: a booking keeps its own copy of the trip and dates, and stays in Bookings.
            if ($row->seats_booked > 0 || $row->bookings()->exists()) {
                $withBookings++;
            }
            $row->delete();
            $removed++;
        }

        $dates = $trip->departures()->where('kind', $kind)->whereDate('start_date', '>=', $today)->orderBy('start_date')->get()->map(fn (Departure $d) => $d->start_date->toDateString())->all();

        return ['created' => $created, 'removed' => $removed, 'with_bookings' => $withBookings, 'dates' => $dates];
    }

    /** Only the values that were really edited, checked: seats (not below the seats already booked), status, price override. */
    private static function fields(array $edit, ?Departure $row = null): array
    {
        $out = [];
        if (isset($edit['capacity'])) {
            // 0 = no seat limit; a limit can not go below the seats already booked
            $out['capacity'] = (int) $edit['capacity'] <= 0 ? 0 : max((int) $edit['capacity'], (int) ($row?->seats_booked ?? 0));
        }
        if (isset($edit['status']) && array_key_exists($edit['status'], \App\Support\Options::DEPARTURE_STATUS)) {
            $out['status'] = $edit['status'];
        }
        if (array_key_exists('note', $edit)) {
            $out['status_text'] = filled($edit['note']) ? mb_substr(trim((string) $edit['note']), 0, 120) : null;
        }
        if (array_key_exists('price', $edit)) {
            $out['price_override_cents'] = ($edit['price'] === null || $edit['price'] === '') ? null : max(0, (int) round(((float) $edit['price']) * 100));
        }

        return $out;
    }
}
