<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    use BelongsToTenant;
    use HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_CLOSED = 'closed';

    public const PRIORITY_LOW = 'low';

    public const PRIORITY_MEDIUM = 'medium';

    public const PRIORITY_HIGH = 'high';

    public const PRIORITY_URGENT = 'urgent';

    /** Filter value for tickets that have no group. */
    public const NO_GROUP = '__none';

    protected $fillable = [
        'tenant_id',
        'title',
        'description',
        'status',
        'priority',
        'group',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'created_by' => 'integer',
        'updated_by' => 'integer',
        'sort_order' => 'integer',
    ];

    /** A new ticket lands at the top of its column. */
    protected static function booted(): void
    {
        static::creating(function (Ticket $ticket): void {
            if (! $ticket->sort_order) {
                $ticket->sort_order = self::nextSortOrder($ticket->tenant_id);
            }
        });
    }

    /** A sort value above every ticket of the tenant: the top of whichever column it goes into. */
    public static function nextSortOrder(?int $tenantId): int
    {
        return (int) self::query()->withTenant($tenantId)->max('sort_order') + 1;
    }

    /**
     * The current tenant's board columns, key => name, in board order.
     *
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return TicketStatus::ordered()->pluck('name', 'key')->all();
    }

    /**
     * Priority levels, lowest first. A ticket may have none.
     *
     * @return array<string, string>
     */
    public static function priorities(): array
    {
        return [
            self::PRIORITY_LOW => 'Low',
            self::PRIORITY_MEDIUM => 'Medium',
            self::PRIORITY_HIGH => 'High',
            self::PRIORITY_URGENT => 'Urgent',
        ];
    }

    public static function rules(int $id = 0): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['required', 'in:'.implode(',', array_keys(self::statuses()))],
            'priority' => ['nullable', 'in:'.implode(',', array_keys(self::priorities()))],
            'group' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Everything a full read-out of one ticket needs: attachments, comments
     * oldest-first with their author, and who created and last edited it.
     */
    public function scopeWithDetails(Builder $query): Builder
    {
        return $query->with([
            'attachments',
            'comments' => fn ($comments) => $comments->with('creator:id,name')->oldest()->oldest('id'),
            'creator:id,name',
            'updater:id,name',
        ]);
    }

    public function scopeFilter(Builder $query, array $filter): Builder
    {
        return $query
            ->when(! empty($filter['search']), function (Builder $q) use ($filter): void {
                $q->where(function (Builder $searchQ) use ($filter): void {
                    $searchQ->where('title', 'like', '%'.$filter['search'].'%')
                        ->orWhere('description', 'like', '%'.$filter['search'].'%');
                });
            })
            ->when(! empty($filter['status']), fn (Builder $q): Builder => $q->where('status', $filter['status']))
            ->when(! empty($filter['priority']), fn (Builder $q): Builder => $q->where('priority', $filter['priority']))
            ->when(($filter['group'] ?? '') === self::NO_GROUP, fn (Builder $q): Builder => $q->whereNull('group'))
            ->when(! in_array($filter['group'] ?? '', ['', self::NO_GROUP], true), fn (Builder $q): Builder => $q->where('group', $filter['group']))
            ->when(self::filterDay($filter['from_date'] ?? null), fn (Builder $q, CarbonImmutable $day): Builder => $q->where('created_at', '>=', $day))
            ->when(self::filterDay($filter['to_date'] ?? null), fn (Builder $q, CarbonImmutable $day): Builder => $q->where('created_at', '<', $day->addDay()));
    }

    /**
     * A `Y-m-d` filter value as the start of that day. Comparing the raw column
     * against a range (instead of `DATE(created_at)`) lets the index be used.
     */
    private static function filterDay(?string $value): ?CarbonImmutable
    {
        if (! $value || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $day = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $day && $day->format('Y-m-d') === $value ? $day : null;
    }

    /**
     * Distinct group names in use, for the filter strip and the field's suggestions.
     *
     * @return list<string>
     */
    public static function groupNames(): array
    {
        return self::query()->whereNotNull('group')->distinct()->orderBy('group')->pluck('group')->all();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return HasMany<TicketAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class);
    }

    /** @return HasMany<TicketComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class);
    }
}
