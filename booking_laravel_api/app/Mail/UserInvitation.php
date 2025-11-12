<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\V1\User\User;
use App\Models\V1\Tenant\Tenant;

class UserInvitation extends Mailable
{
    use Queueable, SerializesModels;

    public $user;
    public $tenant;

    /**
     * Create a new message instance.
     */
    public function __construct(User $user, Tenant $tenant)
    {
        $this->user = $user;
        $this->tenant = $tenant;
    }

    /**
     * Build the message.
     */
    public function build()
    {
        return $this->subject("Invitation to join {$this->tenant->name}")
                    ->markdown('emails.user-invitation');
    }
}
