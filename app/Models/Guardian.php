<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\HasApiTokens;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContracts;

/**
 * A parent's login to the portal. Authenticates on the `parent` guard only, with
 * a Sanctum token the parent_portal app sends as a bearer token.
 *
 * Owns no ledger: everything a parent sees is read through the student accounts
 * linked in guardian_student, and every portal query must go through
 * students() so one family can never reach another family's child.
 */
class Guardian extends Authenticatable implements AuditableContracts
{
    use Auditable;
    use BelongsToTenant;
    use HasApiTokens;
    use SoftDeletes;

    public const ACTIVE = 'active';

    /** Switched off by the school: cannot sign in, and is signed out everywhere. */
    public const DISABLED = 'disabled';

    /** Came from the public registration page; cannot sign in until staff approve. */
    public const PENDING = 'pending';

    public const RELATIONS = [
        'father' => 'Father',
        'mother' => 'Mother',
        'guardian' => 'Guardian',
    ];

    protected $fillable = [
        'tenant_id',
        'name',
        'mobile',
        'email',
        'id_no',
        'password',
        'status',
        'invite_token_hash',
        'invite_expires_at',
        'invited_at',
        'last_login_at',
        'created_by',
        'updated_by',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'invite_token_hash',
    ];

    protected $casts = [
        'password' => 'hashed',
        'invite_expires_at' => 'datetime',
        'invited_at' => 'datetime',
        'last_login_at' => 'datetime',
    ];

    protected $auditExclude = ['password', 'remember_token', 'invite_token_hash', 'last_login_at'];

    public static function rules($id = 0, $merge = []): array
    {
        $tenantId = self::getCurrentTenantId();

        return array_merge([
            'name' => ['required', 'max:100'],
            'mobile' => ['required', 'max:20', Rule::unique(self::class)->where('tenant_id', $tenantId)->whereNull('deleted_at')->ignore($id)],
            'email' => ['nullable', 'email', 'max:150'],
            'status' => ['required', Rule::in([self::ACTIVE, self::DISABLED, self::PENDING])],
        ], $merge);
    }

    /**
     * The student accounts this parent may see: never one still waiting for
     * approval, since anyone can type this parent's number on the public form.
     *
     * @return BelongsToMany<Account, $this>
     */
    public function students(): BelongsToMany
    {
        return $this->linkedAccounts()->whereDoesntHave('studentDetail', fn ($detail) => $detail->where('status', StudentDetail::PENDING));
    }

    /**
     * Children from the public registration form waiting for the school office.
     *
     * @return BelongsToMany<Account, $this>
     */
    public function pendingStudents(): BelongsToMany
    {
        return $this->linkedAccounts()->whereHas('studentDetail', fn ($detail) => $detail->where('status', StudentDetail::PENDING));
    }

    /** @return BelongsToMany<Account, $this> */
    private function linkedAccounts(): BelongsToMany
    {
        return $this->belongsToMany(Account::class, 'guardian_student', 'guardian_id', 'account_id')
            ->withPivot(['relation', 'is_primary'])
            ->withTimestamps();
    }

    public function isPendingApproval(): bool
    {
        return $this->status === self::PENDING;
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function isDisabled(): bool
    {
        return $this->status === self::DISABLED;
    }

    /** Invited but has not chosen a password yet. */
    public function isPendingInvite(): bool
    {
        return ! $this->password;
    }
}
