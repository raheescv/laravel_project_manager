<?php

namespace App\Models;

use App\Events\BranchUpdated;
use App\Traits\BelongsToTenant;
use Exception;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\HasApiTokens;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContracts;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements AuditableContracts
{
    use Auditable, HasFactory, HasRoles, Notifiable;
    use BelongsToTenant;
    use HasApiTokens;

    protected $fillable = [
        'tenant_id',
        'type',
        'name',
        'code',
        'email',
        'username',
        'mobile',
        'image',
        'is_admin',
        'is_super_admin',
        'default_branch_id',
        'email_verified_at',
        'password',
        'pin',
        'dob',
        'doj',
        'place',
        'nationality',
        'allowance',
        'salary',
        'hra',
        'max_discount_per_sale',
        'designation_id',
        'order_no',
        'is_locked',
        'is_active',
        'is_whatsapp_enabled',
        'pre_order_report_email',
        'new_card_report_email',
        'second_reference_no',
        'telegram_chat_id',
        'is_telegram_enabled',
        'is_browser_notification_enabled',
    ];

    protected $hidden = [
        'password',
        'pin',
        'remember_token',
    ];

    protected $auditExclude = [
        'remember_token',
        'pin',
    ];

    public static function createRules($id = 0, $merge = [])
    {
        $tenantId = self::getCurrentTenantId();

        return array_merge([
            'name' => ['required'],
            'email' => ['required_unless:type,employee', 'nullable', Rule::unique(self::class, 'email')->where('tenant_id', $tenantId)->ignore($id)],
            'username' => self::usernameRules($id),
            'password' => ['required'],
        ], $merge);
    }

    public static function updateRules($id = 0, $merge = [])
    {
        $tenantId = self::getCurrentTenantId();

        return array_merge([
            'name' => ['required'],
            'email' => ['required_unless:type,employee', 'nullable', Rule::unique(self::class, 'email')->where('tenant_id', $tenantId)->ignore($id)],
            'username' => self::usernameRules($id),
        ], $merge);
    }

    /**
     * A username is optional, but when set it is a sign-in credential — so it
     * must be unique within the tenant and never look like an email address
     * (the login field decides email vs username by the "@").
     *
     * @return array<int, mixed>
     */
    public static function usernameRules($id = 0): array
    {
        return [
            'nullable',
            'string',
            'min:3',
            'max:50',
            'regex:/^[A-Za-z0-9._-]+$/',
            Rule::unique(self::class, 'username')->where('tenant_id', self::getCurrentTenantId())->ignore($id),
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::updating(function ($user): void {
            if ($user->isDirty('default_branch_id')) {
                // event(new BranchUpdated($user, $user->default_branch_id));
            }
        });
    }

    /** @return HasMany<UserHasBranch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(UserHasBranch::class, 'user_id');
    }

    /**
     * The employees on this employee's team — whose leads they see on top of
     * their own when they lack 'property lead.view all'.
     *
     * @return HasMany<EmployeeTeam, $this>
     */
    public function teams(): HasMany
    {
        return $this->hasMany(EmployeeTeam::class, 'employee_id');
    }

    /**
     * Whether this account is limited to its own and its team's leads. Mirrors
     * seesOnlyOwnRecords(): admins and back-office 'user' accounts see every
     * lead, and an employee is opened up by the 'property lead.view all' grant.
     */
    public function seesOnlyTeamLeads(): bool
    {
        return $this->seesOnlyOwnRecords() && ! $this->can('property lead.view all');
    }

    /**
     * The salesmen whose leads this account may see: itself plus its team.
     *
     * @return list<int>
     */
    public function leadVisibleUserIds(): array
    {
        return once(fn () => $this->teams()->pluck('team_member_id')->push($this->id)->map(fn ($id) => (int) $id)->unique()->values()->all());
    }

    /**
     * Stock handed over to this employee and not yet returned or sold.
     *
     * @return HasMany<Inventory, $this>
     */
    public function inventories(): HasMany
    {
        return $this->hasMany(Inventory::class, 'employee_id');
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'default_branch_id');
    }

    /**
     * The branches this user may work as — their assigned branches, the same
     * list the web branch popup offers. An account with none assigned keeps its
     * default branch, which is where it has always posted.
     *
     * @return array<int, int>
     */
    public function operableBranchIds(): array
    {
        $assigned = $this->branches()->pluck('branch_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        if ($assigned !== []) {
            return $assigned;
        }

        return $this->default_branch_id ? [(int) $this->default_branch_id] : [];
    }

    /**
     * The branch a mobile request acts on: the one it asks for when this user may
     * work there, otherwise their default branch. A branch the user has no
     * assignment to is never honoured, so a request cannot post into it.
     */
    public function operatingBranchId(mixed $requested): ?int
    {
        if (is_numeric($requested) && in_array((int) $requested, $this->operableBranchIds(), true)) {
            return (int) $requested;
        }

        return $this->default_branch_id ? (int) $this->default_branch_id : null;
    }

    /** @return HasMany<UserAttendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(UserAttendance::class, 'employee_id');
    }

    /** @return BelongsTo<Designation, $this> */
    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'designation_id');
    }

    /**
     * Resolved avatar URL for web blades — the uploaded photo when set, else the
     * default placeholder. (The mobile API deliberately returns a root-relative
     * path instead; see AuthUserResource.)
     */
    public function getPhotoUrlAttribute(): string
    {
        return $this->image
            ? asset('storage/'.$this->image)
            : secure_asset('assets/img/profile-photos/1.png');
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'pre_order_report_email' => 'boolean',
            'new_card_report_email' => 'boolean',
        ];
    }

    /**
     * Written on the base query so a sign-in neither bumps updated_at nor
     * lands in the audit log.
     */
    public static function stampLogin(int $userId): void
    {
        static::withoutGlobalScopes()->whereKey($userId)->toBase()->update(['last_login_at' => now()]);
    }

    /**
     * Stored trimmed and lower-cased so sign-in is case-insensitive; a blank
     * value is NULL, never '', so the unique index allows many users without one.
     */
    protected function username(): Attribute
    {
        return Attribute::set(fn ($value) => filled($value) ? Str::lower(trim((string) $value)) : null);
    }

    /**
     * `pin` holds the PIN encrypted under the app key, so login can find the user
     * by decrypting (microseconds per row, unlike bcrypt) and the employee form can
     * show it again.
     *
     * Already-hashed input is passed through untouched: legacy bcrypt PINs, and the
     * single-use data-migration commands that copy stored hashes across. Those are
     * converted to the encrypted form the next time the user signs in with them.
     */
    protected function pin(): Attribute
    {
        return Attribute::set(function ($value) {
            if ($value === null || $value === '') {
                return;
            }

            $value = (string) $value;

            return static::isHashedPin($value) ? $value : Crypt::encryptString($value);
        });
    }

    /**
     * Whether a stored PIN is a legacy one-way hash rather than an encrypted PIN.
     */
    public static function isHashedPin(?string $storedPin): bool
    {
        return filled($storedPin) && filled(password_get_info($storedPin)['algo']);
    }

    /**
     * The plaintext PIN, or null when none is stored, it is still a legacy hash,
     * or APP_KEY was rotated since it was written.
     */
    public function revealPin(): ?string
    {
        $storedPin = $this->attributes['pin'] ?? null;
        if (blank($storedPin) || static::isHashedPin($storedPin)) {
            return null;
        }

        try {
            return Crypt::decryptString($storedPin);
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * Whether the given PIN is this user's, for both encrypted and legacy hashed PINs.
     */
    public function checkPin(string $pin): bool
    {
        $storedPin = $this->attributes['pin'] ?? null;
        if (static::isHashedPin($storedPin)) {
            return Hash::check($pin, $storedPin);
        }

        $currentPin = $this->revealPin();

        return $currentPin !== null && hash_equals($currentPin, $pin);
    }

    /**
     * Users on this tenant whose encrypted PIN is the given one. Legacy hashed
     * PINs are skipped — comparing them costs a bcrypt check each.
     *
     * @return Collection<int, static>
     */
    public static function withEncryptedPin(string $pin, bool $activeOnly = false): Collection
    {
        return static::query()
            ->whereNotNull('pin')
            ->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->get(['id', 'pin'])
            ->reject(fn (User $user) => static::isHashedPin($user->getAttributes()['pin']))
            ->filter(fn (User $user) => $user->checkPin($pin))
            ->values();
    }

    /**
     * Whether another user on this tenant already signs in with this PIN.
     */
    public static function pinTaken(string $pin, $ignoreId = null): bool
    {
        return static::withEncryptedPin($pin)->contains(fn (User $user) => $user->id != $ignoreId);
    }

    /**
     * Whether this account may only ever see its own work in the mobile app.
     *
     * True for a rank-and-file employee: their Sales list, Sales Returns,
     * Dashboard and Reports are all hard-scoped to what they created / are
     * attributed with, whatever filters the client sends. Admins — and
     * back-office 'user'-type accounts — get the full branch-scoped view.
     *
     * Deliberately not permission-driven: a cashier is granted
     * `report.sales overview` so the dashboard loads at all; what that
     * permission opens is *their* overview, not the shop's.
     */
    public function seesOnlyOwnRecords(): bool
    {
        return $this->type === 'employee' && ! $this->is_admin;
    }

    /**
     * The tenant's "System" account (seeded as the first user) that unattended
     * work - the scheduled day-session open/close - is stamped with. Null when a
     * tenant never got one; callers store null then, which still reads "System".
     */
    public static function systemUserId(int $tenantId): ?int
    {
        return static::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('name', 'System')
            ->orderBy('id')
            ->value('id');
    }

    public function scopeEmployee($query)
    {
        return $query->where('type', 'employee');
    }

    public function scopeUser($query)
    {
        return $query->where('type', 'user');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    /**
     * Shared filter builder for both roster screens.
     *
     * The account type is driven by the 'type' filter — 'employee' when it is
     * omitted, so existing employee callers keep their behaviour — which lets
     * the Users list (type 'user') reuse the same role / designation / branch
     * filtering instead of duplicating it.
     */
    public static function getFilteredQuery(array $filters = [])
    {
        return static::query()
            ->where('users.type', $filters['type'] ?? 'employee')
            ->when($filters['search'] ?? '', function ($query, $value) {
                return $query->where(function ($q) use ($value) {
                    $value = trim($value);

                    return $q->where('users.name', 'like', "%{$value}%")
                        ->orWhere('code', 'like', "%{$value}%")
                        ->orWhere('email', 'like', "%{$value}%")
                        ->orWhere('mobile', 'like', "%{$value}%")
                        ->orWhere('place', 'like', "%{$value}%")
                        ->orWhere('nationality', 'like', "%{$value}%");
                });
            })
            ->when($filters['role_id'] ?? null, function ($query) use ($filters): void {
                $query->whereHas('roles', function ($q) use ($filters): void {
                    $q->where('id', $filters['role_id']);
                });
            })
            // The condition passed to when() is a boolean, so the closure's second
            // argument would be `true` rather than the requested flag — read the
            // value off $filters instead, or "Inactive" silently lists active users.
            ->when(isset($filters['is_active']) && $filters['is_active'] !== '', function ($query) use ($filters): void {
                $query->where('users.is_active', (int) $filters['is_active']);
            })
            ->when($filters['designation_id'] ?? null, function ($query, $value): void {
                $query->where('designation_id', $value);
            })
            ->when($filters['branch_id'] ?? null, function ($query) use ($filters): void {
                $query->whereHas('branches', function ($q) use ($filters): void {
                    $q->where('user_has_branches.branch_id', $filters['branch_id']);
                });
            });
    }

    public function getDropDownList(array $request)
    {
        $self = self::orderBy('name', 'ASC')
            ->when($request['query'] ?? '', function ($query, $value) {
                return $query->where(function ($q) use ($value): void {
                    $value = trim($value);
                    $q->where('name', 'like', "%{$value}%")
                        ->orWhere('code', 'like', "%{$value}%")
                        ->orWhere('mobile', 'like', "%{$value}%")
                        ->orWhere('email', 'like', "%{$value}%");
                });
            })
            ->whereHas('branches', function ($query) {
                return $query->where('user_has_branches.branch_id', session('branch_id'));
            })
            ->when($request['type'] ?? '', function ($query, $value) {
                return $query->where('type', $value);
            })
            ->when(array_filter(array_map('intval', explode(',', (string) ($request['designation_ids'] ?? '')))), function ($query, $designationIds) {
                return $query->whereIn('designation_id', $designationIds);
            })
            ->active()
            // ->limit(10)
            ->get(['name', 'email', 'mobile', 'id'])->toArray();
        $return['items'] = $self;

        return $return;
    }

    public static function validateMaxDiscount(float $max_discount_per_sale, float $grossAmount, float $totalDiscount)
    {
        if (! $max_discount_per_sale) {
            return; // No limit set, allow any discount
        }

        if ($grossAmount <= 0) {
            return; // No gross amount, nothing to validate
        }

        $discountPercentage = round(($totalDiscount / $grossAmount) * 100, 2);
        if ($max_discount_per_sale == 0) {
            throw new Exception("You don't have the permission to give discount");
        }
        if ($discountPercentage > $max_discount_per_sale) {
            throw new Exception("Total discount percentage ({$discountPercentage}%) exceeds your maximum allowed discount per sale ({$max_discount_per_sale}%).");
        }
    }
}
