<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * When one employee works: the weekly pattern for a weekday, or a change for
 * one date. Read and written by Employee → Duty Roster (App\Services\Employee\DutyRoster).
 *
 * @property int|null $weekday 0 = Sunday, set on a weekly pattern row
 * @property \Carbon\Carbon|null $date set on a one-day change
 */
class EmployeeDuty extends Model
{
    use BelongsToTenant, HasFactory;

    public const BUSINESS = 'business';

    public const OWN = 'own';

    public const OFF = 'off';

    public const MODES = [self::BUSINESS, self::OWN, self::OFF];

    protected $fillable = [
        'tenant_id',
        'employee_id',
        'weekday',
        'date',
        'mode',
        'start_time',
        'end_time',
        'break_start',
        'break_end',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'weekday' => 'integer',
        'date' => 'date',
    ];

    /** @return BelongsTo<User, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    /**
     * The day as the roster page reads it, times as 'H:i' or null.
     *
     * @return array{mode: string, start: ?string, end: ?string, break_start: ?string, break_end: ?string}
     */
    public function toDuty(): array
    {
        return self::duty($this->mode, $this->start_time, $this->end_time, $this->break_start, $this->break_end);
    }

    /**
     * A duty in its tidy form: own hours only on "own", no break on "off".
     *
     * @return array{mode: string, start: ?string, end: ?string, break_start: ?string, break_end: ?string}
     */
    public static function duty(string $mode, ?string $start = null, ?string $end = null, ?string $breakStart = null, ?string $breakEnd = null): array
    {
        $time = fn (?string $value): ?string => $value ? Str::substr($value, 0, 5) : null;
        $working = $mode !== self::OFF;
        $hasBreak = $working && $breakStart && $breakEnd;

        return [
            'mode' => $mode,
            'start' => $mode === self::OWN ? $time($start) : null,
            'end' => $mode === self::OWN ? $time($end) : null,
            'break_start' => $hasBreak ? $time($breakStart) : null,
            'break_end' => $hasBreak ? $time($breakEnd) : null,
        ];
    }

    /**
     * Why a duty cannot be saved, or null when it can.
     *
     * @param  array{mode?: string, start?: ?string, end?: ?string, break_start?: ?string, break_end?: ?string}  $duty
     */
    public static function problem(array $duty): ?string
    {
        $mode = $duty['mode'] ?? null;
        if (! in_array($mode, self::MODES, true)) {
            return 'Choose Salon hours, Own hours or Off.';
        }
        if ($mode === self::OFF) {
            return null;
        }
        $start = $duty['start'] ?? null;
        $end = $duty['end'] ?? null;
        if ($mode === self::OWN && (! $start || ! $end)) {
            return 'Own hours need a start and an end time.';
        }
        if ($mode === self::OWN && $end <= $start) {
            return 'The shift must end after it starts.';
        }
        $breakStart = $duty['break_start'] ?? null;
        $breakEnd = $duty['break_end'] ?? null;
        if (! $breakStart && ! $breakEnd) {
            return null;
        }
        if (! $breakStart || ! $breakEnd || $breakEnd <= $breakStart) {
            return 'The break must end after it starts.';
        }
        if ($mode === self::OWN && ($breakStart < $start || $breakEnd > $end)) {
            return 'The break must sit inside the shift.';
        }

        return null;
    }

    /**
     * What a day is when nothing is set: the salon's hours, no break.
     *
     * @return array{mode: string, start: null, end: null, break_start: null, break_end: null}
     */
    public static function standard(): array
    {
        return self::duty(self::BUSINESS);
    }
}
