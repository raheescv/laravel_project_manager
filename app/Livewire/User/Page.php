<?php

namespace App\Livewire\User;

use App\Actions\Student\Card\SendNewCardReportAction;
use App\Actions\Student\PreOrder\SendReportAction;
use App\Actions\User\CreateAction;
use App\Actions\User\UpdateAction;
use App\Models\Designation;
use App\Models\Role;
use App\Models\User;
use App\Services\TenantService;
use App\Traits\OptimizesUploadedImage;
use Faker\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

class Page extends Component
{
    use OptimizesUploadedImage;
    use WithFileUploads;

    protected $listeners = [
        'User-Page-Create-Component' => 'create',
        'User-Page-Update-Component' => 'edit',
    ];

    public $users;

    public $table_id;

    public $selectedRoles = [];

    // Mirrors users.is_admin. Kept out of $users so it can never reach the
    // action's mass-assignment path; applied by applyAdminFlag() instead.
    public $isAdmin = false;

    // Newly-picked upload (Livewire temporary file) and the path of the avatar
    // already on record, kept so it can be deleted once a replacement is saved.
    public $photo;

    public $originalImage;

    public function create()
    {
        $this->mount();
        $this->dispatch('ToggleUserModal');
    }

    public function edit($id)
    {
        $this->mount($id);
        $this->dispatch('ToggleUserModal');
    }

    public function mount($table_id = null)
    {
        $this->table_id = $table_id;
        $this->photo = null;
        if (! $this->table_id) {
            $faker = Factory::create();
            $name = '';
            $email = '';
            $mobile = '';
            $password = '';
            if (! app()->isProduction()) {
                $name = $faker->text(20);
                $email = $faker->email();
                $mobile = '+91'.rand(9000000000, 9999999999);
                $password = 'asdasd';
            }
            $this->users = [
                'name' => $name,
                'email' => $email,
                'username' => '',
                'mobile' => $mobile,
                'password' => $password,
                'designation_id' => null,
                'pre_order_report_email' => false,
                'new_card_report_email' => false,
            ];
            $this->selectedRoles = [];
            $this->isAdmin = false;
            $this->originalImage = null;
            $designation = null;
        } else {
            $user = User::with('designation:id,name')->find($this->table_id);
            $designation = $user->designation;
            $this->users = $user->withoutRelations()->toArray();
            $this->selectedRoles = $user->roles->pluck('name')->toArray();
            $this->isAdmin = (bool) $user->is_admin;
            $this->originalImage = $this->users['image'] ?? null;
        }
        $this->dispatch('UserDesignationSelected', designation: $designation?->only(['id', 'name']));
    }

    protected function rules()
    {
        $rules = [
            'users.name' => ['required'],
            'users.email' => ['required', 'unique:users,email,'.$this->table_id],
            'users.username' => User::usernameRules($this->table_id),
            'users.mobile' => ['required'],
            'users.pre_order_report_email' => ['boolean'],
            'users.new_card_report_email' => ['boolean'],
            'users.designation_id' => ['nullable', Rule::exists(Designation::class, 'id')->where('tenant_id', app(TenantService::class)->getCurrentTenantId())],
            'photo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
        ];
        if (! $this->table_id) {
            $rules['users.password'] = ['required'];
        }

        return $rules;
    }

    public function removePhoto()
    {
        $this->photo = null;
        $this->users['image'] = null;
    }

    protected $messages = [
        'users.name.required' => 'The name field is required',
        'users.name.unique' => 'The name is already Registered',
        'users.username.unique' => 'The username is already taken',
        'users.username.regex' => 'The username may only contain letters, numbers, dots, dashes and underscores.',
        'users.code.required' => 'The code field is required',
        'users.code.unique' => 'The code is already Registered',
        'users.code.max' => 'The code field must not be greater than 20 characters.',
        'users.password.required' => 'The password field is required.',
        'users.designation_id.exists' => 'The selected designation is not available.',
    ];

    public function save($close = false)
    {
        abort_unless(auth()->user()?->can($this->table_id ? 'user.edit' : 'user.create'), 403);
        $this->users['designation_id'] = filled($this->users['designation_id'] ?? null) ? (int) $this->users['designation_id'] : null;
        $stored = $this->table_id ? User::find($this->table_id) : null;
        if (! SendReportAction::manageable()) {
            $this->users['pre_order_report_email'] = (bool) $stored?->pre_order_report_email;
        }
        if (! SendNewCardReportAction::manageable()) {
            $this->users['new_card_report_email'] = (bool) $stored?->new_card_report_email;
        }
        $this->validate();
        try {
            // A freshly-picked upload replaces the stored avatar path.
            if ($this->photo) {
                $this->users['image'] = $this->storeOptimizedImage($this->photo, 'users');
            }
            if (! $this->table_id) {
                $response = (new CreateAction())->execute($this->users);
                if ($response['success']) {
                    $user = User::find($response['data']['id']);
                    if (! empty($this->selectedRoles)) {
                        $user->syncRoles($this->assignableRoles());
                    }
                    $this->applyAdminFlag($user);
                }
            } else {
                $response = (new UpdateAction())->execute($this->users, $this->table_id);
                if ($response['success']) {
                    $user = User::find($this->table_id);
                    $user->syncRoles($this->assignableRoles());
                    $this->applyAdminFlag($user);
                }
            }
            if (! $response['success']) {
                throw new \Exception($response['message'], 1);
            }
            // Drop the previous file only once the new record is safely saved.
            $newImage = $response['data']['image'] ?? null;
            if ($this->originalImage && $this->originalImage !== $newImage) {
                Storage::disk('public')->delete($this->originalImage);
            }
            $this->dispatch('success', ['message' => $response['message']]);
            $this->mount($this->table_id);
            if (! $close) {
                $this->dispatch('ToggleUserModal');
            } else {
                $this->mount();
            }
            $this->dispatch('RefreshUserTable');
        } catch (\Throwable $e) {
            $this->dispatch('error', ['message' => $e->getMessage()]);
        }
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
     * Only an administrator may hand out administrator access.
     */
    public function canManageAdminFlag(): bool
    {
        return (bool) (auth()->user()?->is_admin || auth()->user()?->is_super_admin);
    }

    public function render()
    {
        $roles = Role::forCurrentTenant()->orderBy('name')->get();

        return view('livewire.user.page', [
            'roles' => $roles,
        ]);
    }
}
