<?php

namespace App\Filament\Forms;

use Closure;
use Filament\Forms\Components\Field;

/**
 * A two-month calendar for choosing the start dates of group departures.
 * State: a list of "YYYY-MM-DD" strings. Week numbers, month names and weekday names select whole groups of dates.
 * The end date of every departure is worked out when saving (start date + trip days - 1).
 */
class DepartureCalendar extends Field
{
    protected string $view = 'filament.forms.departure-calendar';

    protected int|Closure|null $tripDays = null;

    public function tripDays(int|Closure|null $days): static
    {
        $this->tripDays = $days;

        return $this;
    }

    protected array|Closure $existing = [];

    protected int|Closure $seats = 0;

    /** Saved upcoming departures: date => ['booked' => int, 'capacity' => int, 'status' => string] */
    public function existing(array|Closure $existing): static
    {
        $this->existing = $existing;

        return $this;
    }

    public function seats(int|Closure $seats): static
    {
        $this->seats = $seats;

        return $this;
    }

    protected bool $hasList = true;

    /** Only the calendar, without the list of the chosen dates underneath (private trip dates have nothing to edit). */
    public function withoutList(): static
    {
        $this->hasList = false;

        return $this;
    }

    public function hasList(): bool
    {
        return $this->hasList;
    }

    protected ?array $existingCache = null;

    public function getExisting(): array
    {
        // the view asks for this more than once; it is a database read of every upcoming departure
        return $this->existingCache ??= (array) $this->evaluate($this->existing);
    }

    public function getSeats(): int
    {
        return (int) $this->evaluate($this->seats);   // 0 = no seat limit on a new date
    }

    public function getTripDays(): ?int
    {
        return $this->evaluate($this->tripDays);
    }
}
