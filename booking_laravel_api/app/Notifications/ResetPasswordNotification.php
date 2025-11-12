<?php

namespace App\Notifications;

use App\Models\V1\Tenant\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public $token;
    public $resetUrl;
    public $tenantDomain;

    public function __construct($token, $resetUrl, $tenantDomain = null)
    {
        $this->token = $token;
        $this->resetUrl = $resetUrl;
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
            ->subject('Reset Password - ' . $appName)
            ->greeting('Hello ' . $notifiable->name . '!')
            ->line('You are receiving this email because we received a password reset request for your account.')
            ->action('Reset Password', $this->resetUrl)
            ->line('This password reset link will expire in ' . config('auth.passwords.users.expire') . ' minutes.')
            ->line('If you did not request a password reset, no further action is required.')
            ->salutation('Regards, ' . $appName . ' Team');
    }
}