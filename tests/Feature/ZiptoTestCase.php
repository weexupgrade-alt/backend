<?php


namespace Tests\Feature;


use App\User;
use Tests\TestCase;

class ZiptoTestCase extends TestCase
{
    /**
     * 携带用户的信息去请求
     * 如果没有传入用户，创建一个用户
     */
    public function requestWithUser(User $user = null)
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
