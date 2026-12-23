<?php

namespace App\Livewire\User;

use App\Actions\Student\Card\SendNewCardReportAction;
use App\Actions\Student\PreOrder\SendReportAction;
use App\Actions\User\BranchAction;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\ImpersonationService;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class View extends Component
{
    public $table_id;

    public $branches;

    public $branch_ids;

    public $default_branch_id;

    public $default_branch;

    public $role_names;

    public $user;

    /**
     * Tab rail state. Deliberately NOT reset in mount(): saveBranches() calls
     * mount() again to re-read the record, and resetting here would throw the
     * user back to the first tab after every save.
     */
    public $selected_tab = 'profile';

    /** Tabs opened at least once — the heavy ones only query once opened. */
    public $loaded_tabs = ['profile' => true];

    protected $listeners = [
        'RefreshUserTable' => 'refreshUser',
        'RefreshEmployeeTable' => 'refreshUser',
    ];

    /**
     * Re-read the record after the User / Employee modal saves, so the hero
     * (name, photo, designation) reflects the edit without a page reload.
     */
    public function refreshUser(): void
    {
        $this->user = User::find($this->table_id);
    }

    public function mount($table_id)
    {
        $this->table_id = $table_id;
        $this->user = User::find($this->table_id);
        $this->role_names = $this->user->roles()->pluck('name')->toArray();
        $this->branches = Branch::pluck('name', 'id')->toArray();
        $this->branch_ids = $this->user->branches->pluck('branch_id')->toArray();
        $this->default_branch_id = $this->user->default_branch_id;
        $this->default_branch[$this->default_branch_id] = $this->user?->branch?->name;
    }

    public function selectTab($tab)
    {
        $this->selected_tab = $tab;
        $this->loaded_tabs[$tab] = true;
    }

    public function enabledWhatsapp()
    {
        abort_unless(auth()->user()?->can('user.edit'), 403);
        $this->user->update(['is_whatsapp_enabled' => $this->user->is_whatsapp_enabled ? false : true]);
    }

    public function toggleBrowserNotification()
    {
        abort_unless(auth()->user()?->can('user.edit'), 403);
        $this->user->update(['is_browser_notification_enabled' => ! $this->user->is_browser_notification_enabled]);
    }

    /**
     * Put this employee on (or take them off) the daily canteen pre-order report email.
     * It goes to their email address, so it cannot be switched on without one.
     */
    public function togglePreOrderReportEmail(): void
    {
        abort_unless(auth()->user()?->can('user.edit') || auth()->user()?->can('employee.edit'), 403);
        abort_unless(SendReportAction::manageable(), 403);
        if (! $this->user->pre_order_report_email && blank($this->user->email)) {
            $this->dispatch('error', ['message' => 'Add an email address to this profile first: the report is sent by email.']);

            return;
        }
        $this->user->update(['pre_order_report_email' => ! $this->user->pre_order_report_email]);
    }

    /**
     * Put this employee or user on (or take them off) the daily "New Card - To be Issued"
     * email. It goes to their email address, so it cannot be switched on without one.
     */
    public function toggleNewCardReportEmail(): void
    {
        abort_unless(auth()->user()?->can('user.edit') || auth()->user()?->can('employee.edit'), 403);
        abort_unless(SendNewCardReportAction::manageable(), 403);
        if (! $this->user->new_card_report_email && blank($this->user->email)) {
            $this->dispatch('error', ['message' => 'Add an email address to this profile first: the report is sent by email.']);

            return;
        }
        $this->user->update(['new_card_report_email' => ! $this->user->new_card_report_email]);
    }

    public function activeUser()
    {
        abort_unless(auth()->user()?->can('user.edit'), 403);
        $this->user->update(['is_active' => $this->user->is_active ? false : true]);
    }

    public function saveRoles()
    {
        abort_unless(auth()->user()?->can('user.edit'), 403);
        $this->user->syncRoles($this->role_names);
        $this->dispatch('success', ['message' => 'Successfully Updated Roles']);
    }

    public function saveBranches()
    {
        abort_unless(auth()->user()?->can('user.edit'), 403);
        try {
            DB::beginTransaction();
            $action = new BranchAction();
            $response = $action->execute($this->table_id, $this->branch_ids);
            if (! $response['result']) {
                throw new Exception($response['message'], 1);
            }
            $this->user->update(['default_branch_id' => $this->default_branch_id]);
            DB::commit();
            $this->mount($this->table_id);
            $this->dispatch('success', ['title' => $response['message']]);
        } catch (Exception $e) {
            DB::rollback();
            $this->dispatch('error', ['message' => $e->getMessage()]);
        }
    }

    public function impersonate(ImpersonationService $impersonation)
    {
        // Becoming another user is a full account takeover: it needs its own
        // dedicated permission, not a ride-along on 'user.edit'.
        abort_unless(auth()->user()?->can('user.impersonate'), 403);
        abort_if($this->table_id == Auth::id(), 400, 'You are already signed in as this user.');
        try {
            $targetUser = User::find($this->table_id);

            if (! $targetUser) {
                throw new Exception('User not found', 1);
            }

            if (! $targetUser->is_active) {
                throw new Exception('Cannot impersonate inactive user', 1);
            }

            // Nested impersonation would overwrite the stored impersonator id and
            // strand the original admin in the second account.
            if ($impersonation->isImpersonating()) {
                throw new Exception('You are already impersonating. Return to your own account first.', 1);
            }

            $impersonation->start($targetUser);

            return $this->redirect(route('dashboard'));
        } catch (Exception $e) {
            $this->dispatch('error', ['message' => $e->getMessage()]);
        }
    }

    public function render()
    {
        $roles = Role::forCurrentTenant()->pluck('name', 'name')->toArray();

        return view('livewire.user.view', compact('roles'));
    }
}
