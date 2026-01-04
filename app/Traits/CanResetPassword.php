<?php

namespace App\Traits;

use App\Helper;
use App\Services\Internal\Sender\SenderService;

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
        $mailAddress = $this->getEmailForPasswordReset();
        $userName = $this->username ?: $mailAddress;
        $resetUrl = Helper::frontendUrl() . '/password/confirm?' . http_build_query([
            'token' => $token,
            'email' => $mailAddress,
        ]);

        try {
            $sender = app(SenderService::class);
            $sender->email(
                $mailAddress,
                'reset-password',
                $userName,
                // @codingStandardsIgnoreLine
                '重置密码邮件',
                [
                    'username' => $userName,
                    'reset_url' => $resetUrl,
                    'expire_minutes' => (string)config('auth.passwords.' . config('auth.defaults.passwords') . '.expire'),
                ]
            );
        } catch (\Throwable $e) {
            Helper::writeLog(
                'sender-service',
                'Reset password email send failed: ' . $mailAddress . ' | ' . $e->getMessage(),
                'error'
            );
        }
    }
}
