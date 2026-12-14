<?php

namespace App\Http\Requests\V1\Parent;

use App\Models\Guardian;
use App\Models\StudentDetail;
use App\Services\TenantService;
use App\Support\Student\StudentSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The public registration form. The registration number is checked against
 * existing students so a parent can correct a typing mistake straight away; a QID
 * is not, because that would let anyone test whose QID is on file.
 *
 * A signed-in parent may leave `parent` out (the portal's "Add a child" form):
 * their own record stands in for it.
 *
 * With "password on the form" on (Student Settings), a new parent also sends
 * `parent.password` and `parent.password_confirmation`; otherwise both are dropped.
 */
class StoreRegistrationRequest extends FormRequest
{
    public const MAX_STUDENTS = 10;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $settings = StudentSettings::current();
        $tenantId = app(TenantService::class)->getCurrentTenantId();

        return [
            // The id of a branch shown on the showcase (the form's school tiles).
            'school' => ['required', Rule::in($settings->registrationOpen ? StudentSettings::registrationBranches()->pluck('id')->map(fn ($id) => (string) $id)->all() : [])],
            'parent' => [Rule::requiredIf(! $this->signedInParent()), 'array'],
            'parent.name' => ['required_with:parent', 'string', 'min:2', 'max:100'],
            'parent.qid' => [$settings->registrationParentQidRequired ? 'required_with:parent' : 'nullable', 'digits:11'],
            'parent.phone' => ['required_with:parent', 'digits:8'],
            'parent.email' => ['required_with:parent', 'email', 'max:150'],
            'parent.password' => $settings->registrationPasswordOnForm ? ['required_with:parent', 'string', 'min:8', 'max:100', 'confirmed'] : ['exclude'],
            'students' => ['required', 'array', 'min:1', 'max:'.self::MAX_STUDENTS],
            'students.*.name' => ['required', 'string', 'min:2', 'max:100'],
            'students.*.qid' => [$settings->registrationQidRequired ? 'required' : 'nullable', 'digits:11', 'distinct'],
            'students.*.class' => ['required', 'string', Rule::in($settings->registrationClasses)],
            'students.*.div' => ['required', 'string', Rule::in($settings->registrationDivisions)],
            'students.*.reg' => [
                'required', 'string', 'max:30', 'distinct:ignore_case',
                Rule::unique(StudentDetail::class, 'admission_no')->where('tenant_id', $tenantId),
            ],
        ];
    }

    /**
     * The parent signed in to the portal, when this public route is called with
     * their token. Same test as AuthenticateParent: a real personal access token
     * owned by an active parent, never a staff web session.
     */
    public function signedInParent(): ?Guardian
    {
        $guardian = Auth::guard('parent')->user();

        // @phpstan-ignore instanceof.alwaysTrue (see AuthenticateParent)
        return $guardian instanceof Guardian && $guardian->currentAccessToken() instanceof PersonalAccessToken && $guardian->isActive()
            ? $guardian
            : null;
    }

    /**
     * The validated form, with the signed-in parent's own details when it left `parent` out.
     *
     * @return array{school: string|int, parent: array{name: string, qid: ?string, phone: string, email: string, password?: string}, students: array<int, array{name: string, qid: ?string, class: string, div: string, reg: string}>}
     */
    public function registration(): array
    {
        $data = $this->validated();
        $guardian = $this->signedInParent();
        if (! isset($data['parent']) && $guardian) {
            $data['parent'] = ['name' => $guardian->name, 'qid' => $guardian->id_no, 'phone' => $guardian->mobile, 'email' => (string) $guardian->email];
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'school.*' => 'Please choose a school.',
            'parent.required' => 'Enter your details as the parent.',
            'parent.name.*' => 'Enter your full name.',
            'parent.qid.*' => 'A QID has 11 digits.',
            'parent.phone.*' => 'Enter your 8-digit mobile number.',
            'parent.email.*' => 'Enter a full email, like name@example.com.',
            'parent.password.required_with' => 'Choose a password for the parent portal.',
            'parent.password.min' => 'Use at least 8 characters.',
            'parent.password.confirmed' => 'The two passwords do not match.',
            'parent.password.*' => 'Choose a password of 8 to 100 characters.',
            'students.required' => 'Add at least one student.',
            'students.max' => 'Please send up to '.self::MAX_STUDENTS.' students on one form.',
            'students.*.name.*' => "Enter your child's full name.",
            'students.*.qid.distinct' => 'You already added a child with this QID.',
            'students.*.qid.*' => 'A QID has 11 digits.',
            'students.*.class.*' => 'Choose a class.',
            'students.*.div.*' => 'Choose a division.',
            'students.*.reg.distinct' => 'You already added a child with this number.',
            'students.*.reg.unique' => 'This number is already registered. Please check it, or contact the school office.',
            'students.*.reg.*' => 'Enter the registration number.',
        ];
    }
}
