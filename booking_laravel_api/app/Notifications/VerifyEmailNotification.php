<?php

namespace App\Notifications;

use App\Models\V1\Tenant\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public $verificationUrl;
    public $tenantDomain;

    public function __construct($verificationUrl, $tenantDomain = null)
    {
        $this->verificationUrl = $verificationUrl;
        $this->tenantDomain = $tenantDomain;
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        $appName = $this->tenantDomain ?
           Tenant::where('domain', $this->tenantDomain)->first()?->name ?? config('app.name') :
            config('app.name');

        return (new MailMessage)
            ->subject('Verify Email Address - ' . $appName)
            ->greeting('Hello ' . $notifiable->name . '!')
            ->line('Please click the button below to verify your email address.')
            ->action('Verify Email Address', $this->verificationUrl)
            ->line('This verification link will expire in 1 hour.')
            ->line('If you did not create an account, no further action is required.')
            ->salutation('Regards, ' . $appName . ' Team');
    }
}