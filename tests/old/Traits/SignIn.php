<?php

namespace Tests\old\Traits;

use App\AdminUser;
use App\User;
use App\UserEmployee;

trait SignIn
{
    /**
     * 模拟host用户登录
     * 如果没有传入用户，创建一个用户
     * @param \App\User|null $user
     * @return \Tests\old\FeatureTestCase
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


    /**
     * 模拟管理员登录
     * @param AdminUser|null $adminUser
     * @return \Tests\old\FeatureTestCase
     */
    public function adminSignIn(AdminUser $adminUser = null)
    {
        if (empty($adminUser)) {
            $adminUser = AdminUser::find(1);
        }
        $token = auth()->login($adminUser);
        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
    }

    public function apiSignIn(User $user = null)
    {
        if (!empty($user)) { //如果有传user，则按照这个 user 登录
            $loginUser = $user;
        } else {
            $loginUser = factory(User::class)->create();
        }
//        $token = auth()->login($loginUser);
        $token = random_int(100000, 999999);
        $loginUser->api_token = $token;
        $loginUser->save();

        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
    }

    /**
     * @param UserEmployee $employee
     * 子账号登录
     */
    public function employeeSign(UserEmployee $employee)
    {
        $employeeToken = auth('user_employee')->login($employee);

        $employee->user->employee_token = $employeeToken;
        $token = auth()->login($employee->user);

        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
    }
}
