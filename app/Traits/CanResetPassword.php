<?php

namespace App\Traits;

use App\Helper;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;

trait CanResetPassword
{
    /**
     * Get the e-mail address where password reset links are sent.
     *
     * @return string
     */
    public function getEmailForPasswordReset()
    {
        return $this->email;
    }

    /**
     * Send the password reset notification.
     *
     * @param  string  $token
     * @return void
     */
    public function sendPasswordResetNotification($token)
    {
        ResetPasswordNotification::$createUrlCallback = function ($notifiable, $token) {
            $url = Helper::frontendUrl();
            \Log::info('sendPasswordResetNotification: ' . $url);
            return $url . route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false);
        };
        $this->notify(new ResetPasswordNotification($token));
    }
}
