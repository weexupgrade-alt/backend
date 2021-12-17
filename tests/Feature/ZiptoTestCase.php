<?php


namespace Tests\Feature;


use App\Commodity;
use App\User;
use Tests\TestCase;

class ZiptoTestCase extends TestCase
{
    public $user;

    /**
     * 携带用户的信息去请求
     * 如果没有传入用户，创建一个用户
     */
    public function requestWithUser(User $user = null)
    {
        if (empty($user)) {
            $user = factory(Commodity::class)->create();
        }
        $this->user = $user;
        $token = auth()->login($this->user);
        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
    }
}
