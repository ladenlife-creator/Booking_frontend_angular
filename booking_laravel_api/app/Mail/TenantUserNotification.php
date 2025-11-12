<?php
namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\V1\User\User;
use App\Models\V1\Tenant\Tenant;

class TenantUserNotification extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public $user;
    public $tenant;
    public $emailSubject;
    public $emailMessage;

    public function __construct(User $user, Tenant $tenant, $subject, $message)
    {
        $this->user = $user;
        $this->tenant = $tenant;
        $this->emailSubject = $subject;
        $this->emailMessage = $message;
    }

    public function build()
    {
        return $this->subject($this->emailSubject)
                    ->view('emails.tenant-user-notification')
                    ->with([
                        'user' => $this->user,
                        'tenant' => $this->tenant,
                        'message' => $this->emailMessage,
                        'loginUrl' => config('app.frontend_url') . '/login'
                    ]);
    }
}