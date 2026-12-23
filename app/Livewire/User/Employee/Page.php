<?php

namespace App\Livewire\User\Employee;

use App\Actions\Student\Card\SendNewCardReportAction;
use App\Actions\Student\PreOrder\SendReportAction;
use App\Actions\User\BranchAction;
use App\Actions\User\CreateAction;
use App\Actions\User\UpdateAction;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\TenantService;
use App\Traits\OptimizesUploadedImage;
use Faker\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

class Page extends Component
{
    use OptimizesUploadedImage;
    use WithFileUploads;

    protected $listeners = [
        'Employee-Page-Create-Component' => 'create',
        'Employee-Page-Update-Component' => 'edit',
    ];

    public $users;

    public $table_id;

    public $selectedRoles = [];

    // Mirrors users.is_admin. Kept out of $users so it can never reach the
    // action's mass-assignment path; applied by applyAdminFlag() instead.
    public $isAdmin = false;

    // Form-only "Login access" switch: reveals the Authentication and Role
    // Assignment panels. Not persisted; seeded from existing credentials.
    public $allowLogin = false;

    // Newly-picked upload (Livewire temporary file) and the path of the avatar
    // already on record, kept so it can be deleted once a replacement is saved.
    public $photo;

    public $originalImage;

    // True when the employee has a PIN that predates the encrypted copy, so it
    // can't be prefilled; it shows once they sign in with it or it is reset.
    public $hasHiddenPin = false;

    // Branch a new employee is assigned to. Prefilled with the tenant's only
    // branch, otherwise with the branch the session is working in.
    public $branch_id = '';

    /** @var array<int, string> */
    public array $branches = [];

    public function create()
    {
        $this->mount();
        $this->dispatch('ToggleEmployeeModal');
    }

    public function edit($id)
    {
        $this->mount($id);
        $this->dispatch('ToggleEmployeeModal');
    }

    public function mount($table_id = null)
    {
        $this->table_id = $table_id;
        $this->photo = null;
        if (! $this->table_id) {
            $faker = Factory::create();
            $name = '';
            $code = '';
            $email = '';
            if (! app()->isProduction()) {
                $name = $faker->name;
                $code = $faker->hexColor;
                $email = $faker->email;
            }
            $this->users = [
                'type' => 'employee',
                'code' => $code,
                'name' => $name,
                'email' => $email,
                'username' => '',
                'password' => '',
                'pin' => '',
                'designation_id' => '',
                'order_no' => '',
                'pre_order_report_email' => false,
                'new_card_report_email' => false,
            ];
            $this->isAdmin = false;
            $this->allowLogin = false;
            $this->originalImage = null;
            $this->hasHiddenPin = false;
            $this->branches = Branch::orderBy('name')->pluck('name', 'id')->toArray();
            $this->branch_id = $this->defaultBranchId();
        } else {
            /** @var User $user */
            $user = User::with('designation')->find($this->table_id);
            $this->users = $user->toArray();
            $this->selectedRoles = $user->roles->pluck('name')->toArray();
            $this->isAdmin = (bool) $user->is_admin;
            $this->allowLogin = $this->hasLoginAccess($user);
            $this->originalImage = $this->users['image'] ?? null;
            $this->users['pin'] = $user->revealPin() ?? '';
            $this->hasHiddenPin = User::isHashedPin($user->getAttributes()['pin'] ?? null);
        }
        $this->dispatch('SelectDropDownValues', $this->users);
    }

    protected function rules()
    {
        $rules = [
            'users.name' => ['required'],
            'users.designation_id' => ['required'],
            'users.email' => [$this->allowLogin || ! empty($this->users['pre_order_report_email']) || ! empty($this->users['new_card_report_email']) ? 'required' : 'nullable', 'unique:users,email,'.$this->table_id],
            'users.pre_order_report_email' => ['boolean'],
            'users.new_card_report_email' => ['boolean'],
            'users.username' => User::usernameRules($this->table_id),
            'users.max_discount_per_sale' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'users.order_no' => ['nullable', 'integer'],
            'users.pin' => ['nullable', 'digits:4', function (string $attribute, mixed $value, \Closure $fail): void {
                if (User::pinTaken((string) $value, $this->table_id)) {
                    $fail('This PIN is already used by another user.');
                }
            }],
            'photo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
        ];
        if (! $this->table_id) {
            $rules['branch_id'] = ['required', Rule::exists('branches', 'id')->where('tenant_id', app(TenantService::class)->getCurrentTenantId())];
        }
        // if (! $this->table_id) {
        //     $rules['users.password'] = ['required'];
        // }

        return $rules;
    }

    public function removePhoto()
    {
        $this->photo = null;
        $this->users['image'] = null;
    }

    protected $messages = [
        'users.name.required' => 'The name field is required',
        'users.designation_id.required' => 'The designation field is required',
        'users.email.required' => 'The email field is required when login access or a report email is on',
        'users.name.unique' => 'The name is already Registered',
        'users.email.unique' => 'The email is already Registered',
        'users.username.unique' => 'The username is already taken',
        'users.username.regex' => 'The username may only contain letters, numbers, dots, dashes and underscores.',
        'users.code.required' => 'The code field is required',
        'users.code.unique' => 'The code is already Registered',
        'users.code.max' => 'The code field must not be greater than 20 characters.',
        'users.password.max' => 'The code field must not be greater than 20 characters.',
        'users.pin.digits' => 'The PIN must be exactly 4 digits.',
        'branch_id.required' => 'Please select a branch for the employee',
        'branch_id.exists' => 'The selected branch does not exist',
    ];

    public function save($close = false)
    {
        abort_unless(auth()->user()?->can($this->table_id ? 'employee.edit' : 'employee.create'), 403);
        if (blank($this->users['email'] ?? null)) {
            $this->users['email'] = null;
        }
        $this->keepReportSwitchesUnlessManageable();
        $this->validate();
        DB::beginTransaction();
        try {
            // A freshly-picked upload replaces the stored avatar path.
            if ($this->photo) {
                $this->users['image'] = $this->storeOptimizedImage($this->photo, 'users');
            }
            $data = $this->users;
            if ($this->table_id && (string) ($data['pin'] ?? '') === (string) User::find($this->table_id)?->revealPin()) {
                unset($data['pin']);
            }
            if (! $this->table_id) {
                $response = (new CreateAction())->execute($data);
                if ($response['success']) {
                    $user = User::find($response['data']['id']);
                    $branchResponse = (new BranchAction())->execute($user->id, [$this->branch_id], BranchAction::MODE_REPLACE, $this->branch_id);
                    if (! $branchResponse['result']) {
                        throw new \Exception($branchResponse['message'], 1);
                    }
                    if (! empty($this->selectedRoles)) {
                        $user->syncRoles($this->assignableRoles());
                    }
                    $this->applyAdminFlag($user);
                }
            } else {
                $response = (new UpdateAction())->execute($data, $this->table_id);
                if ($response['success']) {
                    $user = User::find($this->table_id);
                    $user->syncRoles($this->assignableRoles());
                    $this->applyAdminFlag($user);
                }
            }
            if (! $response['success']) {
                throw new \Exception($response['message'], 1);
            }
            DB::commit();
            // Drop the previous file only once the new record is safely saved.
            $newImage = $response['data']['image'] ?? null;
            if ($this->originalImage && $this->originalImage !== $newImage) {
                Storage::disk('public')->delete($this->originalImage);
            }
            $this->dispatch('success', ['message' => $response['message']]);
            $this->mount($this->table_id);
            if (! $close) {
                $this->dispatch('ToggleEmployeeModal');
            } else {
                $this->mount();
            }
            $this->dispatch('RefreshEmployeeTable');
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->dispatch('error', ['message' => $e->getMessage()]);
        }
    }

    /**
     * A tenant with a single branch gets it assigned automatically; otherwise
     * the branch the session is working in is offered first.
     */
    private function defaultBranchId(): int|string
    {
        if (count($this->branches) === 1) {
            return (int) array_key_first($this->branches);
        }
        $sessionBranchId = (int) session('branch_id');

        return array_key_exists($sessionBranchId, $this->branches) ? $sessionBranchId : '';
    }

    /**
     * Only return roles the current user is permitted to assign.
     * The Super Admin role can be granted only by a super admin —
     * this blocks privilege escalation via the role selector.
     */
    private function assignableRoles(): array
    {
        $roles = array_filter((array) $this->selectedRoles);
        if (! auth()->user()?->is_super_admin) {
            $roles = array_filter($roles, fn ($role) => $role !== 'Super Admin');
        }

        return array_values($roles);
    }

    /**
     * Grant or revoke the administrator flag.
     *
     * Create/UpdateAction strip `is_admin` so it can never ride in on
     * mass-assigned form input; it is written here instead, as its own
     * deliberate step. Only an existing admin may change it.
     */
    private function applyAdminFlag(User $user): void
    {
        if (! $this->canManageAdminFlag()) {
            return;
        }
        $isAdmin = (bool) $this->isAdmin;
        if ((bool) $user->is_admin !== $isAdmin) {
            $user->update(['is_admin' => $isAdmin]);
        }
    }

    /**
     * An employee already set up to sign in opens with the login panels shown.
     */
    private function hasLoginAccess(User $user): bool
    {
        return filled($user->pin)
            || $user->roles->isNotEmpty()
            || (bool) $user->is_admin
            || $user->last_login_at !== null;
    }

    /**
     * Only an administrator may hand out administrator access.
     */
    public function canManageAdminFlag(): bool
    {
        return (bool) (auth()->user()?->is_admin || auth()->user()?->is_super_admin);
    }

    /**
     * A report switch is shown only to staff with its permission; for anyone else the
     * stored value is kept as it is rather than taken from the form.
     */
    private function keepReportSwitchesUnlessManageable(): void
    {
        $stored = $this->table_id ? User::find($this->table_id) : null;
        if (! SendReportAction::manageable()) {
            $this->users['pre_order_report_email'] = (bool) $stored?->pre_order_report_email;
        }
        if (! SendNewCardReportAction::manageable()) {
            $this->users['new_card_report_email'] = (bool) $stored?->new_card_report_email;
        }
    }

    public function render()
    {
        $roles = Role::forCurrentTenant()->orderBy('name')->get();

        return view('livewire.user.employee.page', [
            'roles' => $roles,
            'preOrderReport' => SendReportAction::manageable(),
            'newCardReport' => SendNewCardReportAction::manageable(),
        ]);
    }
}
