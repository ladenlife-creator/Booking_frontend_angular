<?php
namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\V1\User\User;
use App\Models\V1\Tenant\Tenant;
use App\Models\V1\Role\Role;

class TenantUserInvitation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public $user;
    public $tenant;
    public $role;
    public $isNewUser;

    public function __construct(User $user, Tenant $tenant, Role $role, $isNewUser = true)
    {
        $this->user = $user;
        $this->tenant = $tenant;
        $this->role = $role;
        $this->isNewUser = $isNewUser;
    }

    public function build()
    {
        $subject = $this->isNewUser
            ? "Welcome to {$this->tenant->name}"
            : "You've been added to {$this->tenant->name}";

        return $this->subject($subject)
                    ->view('emails.tenant-user-invitation')
                    ->with([
                        'user' => $this->user,
                        'tenant' => $this->tenant,
                        'role' => $this->role,
                        'isNewUser' => $this->isNewUser,
                        'loginUrl' => config('app.frontend_url') . '/login',
                        'dashboardUrl' => config('app.frontend_url') . '/dashboard'
                    ]);
    }
}