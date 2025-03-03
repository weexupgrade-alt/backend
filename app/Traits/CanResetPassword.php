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
            $params = [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ];
            return Helper::frontendUrl() . '/password/confirm?' . http_build_query($params);
        };
        /** @phpstan-ignore-next-line */
        $this->notify(new ResetPasswordNotification($token));
    }
}
