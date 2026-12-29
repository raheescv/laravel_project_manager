<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContracts;

/**
 * An outside system (e.g. a project's 3D website) allowed to read the units
 * of chosen property groups through the partner API. It is not a user: it has no password,
 * no permissions, and its token opens nothing but routes/api_v1_partner.php.
 */
class ApiClient extends Authenticatable implements AuditableContracts
{
    use Auditable;
    use BelongsToTenant;
    use HasApiTokens;

    /** Token lifetime that never ends; such a token works until it is revoked. */
    public const NO_EXPIRY = 0;

    /** Days a token may live => label. */
    public const TOKEN_LIFETIMES = [
        90 => '3 months',
        180 => '6 months',
        365 => '1 year',
        self::NO_EXPIRY => 'No expiry',
    ];

    public const MESSAGES = [
        'property_group_ids.required' => 'Please select at least one project.',
        'property_group_ids.*.exists' => 'A selected project is no longer available.',
    ];

    protected $fillable = [
        'tenant_id',
        'name',
        'revoked_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'revoked_at' => 'datetime',
    ];

    /** @return array<string, mixed> */
    public static function rules($id = 0, $merge = []): array
    {
        $tenantId = self::getCurrentTenantId();

        return array_merge([
            'name' => ['required', 'string', 'max:100', Rule::unique(self::class)->where('tenant_id', $tenantId)->ignore($id)],
            'property_group_ids' => ['required', 'array'],
            'property_group_ids.*' => [Rule::exists('property_groups', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
        ], $merge);
    }

    /**
     * The only projects this client can read.
     *
     * @return BelongsToMany<PropertyGroup, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(PropertyGroup::class);
    }

    /**
     * A client holds one token at a time: issuing a new one removes the old.
     *
     * @return MorphOne<PersonalAccessToken, $this>
     */
    public function activeToken(): MorphOne
    {
        return $this->morphOne(PersonalAccessToken::class, 'tokenable')->latestOfMany();
    }
}
