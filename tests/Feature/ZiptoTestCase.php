<?php


namespace Tests\Feature;


use App\AdminUser;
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


    /**
     * 模拟管理员登录
     */
    public function requestWithAdmin(AdminUser $adminUser = null)
    {
        if (empty($adminUser)) { //如果有传user，则按照这个 user 登录
            $adminUser = AdminUser::find(1); //默认用 deepdevelop 这个管理员
        }
        $token = auth()->login($adminUser);
        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
    }
}
