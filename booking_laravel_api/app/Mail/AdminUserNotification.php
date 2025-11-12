<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\V1\User\User;

class AdminUserNotification extends Mailable
{
    use Queueable, SerializesModels;

    public $user;
    public $subject;
    public $message;
    public $forcePasswordReset;

    public function __construct(User $user, string $subject, string $message, bool $forcePasswordReset = false)
    {
        $this->user = $user;
        $this->subject = $subject;
        $this->message = $message;
        $this->forcePasswordReset = $forcePasswordReset;
    }

    public function build()
    {
        return $this->subject($this->subject)
                    ->markdown('emails.admin-user-notification');
    }
}