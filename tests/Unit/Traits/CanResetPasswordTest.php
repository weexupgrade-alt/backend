<?php

namespace Tests\Unit\Traits;

use App\Helper;
use App\Services\Internal\Sender\SenderService;
use Tests\TestCase;

class CanResetPasswordTest extends TestCase
{
    public function testSendPasswordResetNotificationSuccess()
    {
        $user = $this->user;
        $token = 'test-token-123';
        $mailAddress = $user->getEmailForPasswordReset();
        $userName = $user->username ?: $mailAddress;
        $resetUrl = Helper::frontendUrl() . '/password/confirm?' . http_build_query([
            'token' => $token,
            'email' => $mailAddress,
        ]);
        $expireMinutes = config('auth.passwords.' . config('auth.defaults.passwords') . '.expire');

        $sender = $this->getMockBuilder(SenderService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['email'])
            ->getMock();
        $sender->expects($this->once())
            ->method('email')
            ->with(
                $mailAddress,
                'reset-password',
                $userName,
                '重置密码邮件',
                [
                    'username' => $userName,
                    'reset_url' => $resetUrl,
                    'expire_minutes' => $expireMinutes,
                ]
            )
            ->willReturn(null);

        $this->app->instance(SenderService::class, $sender);

        $user->sendPasswordResetNotification($token);
    }
}
