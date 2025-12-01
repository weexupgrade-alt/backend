<?php

namespace Tests\old\Traits;

use App\Models\User\User;
use Laravel\Passport\Passport;

trait ApiSignIn
{
    /**
     * 如果没有传入用户，创建一个用户
     *
     * @param  null  $user
     * @return mixed
     */
    public function signIn(\App\User $user = null)
    {
        if (!empty($user)) { //如果有传user，则按照这个 user 登录
            $loginUser = $user;
        } else {
            $loginUser = factory(User::class)->create();
        }
        $token = auth()->login($loginUser);
        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
    }
}
