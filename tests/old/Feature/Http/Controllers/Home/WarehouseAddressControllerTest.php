<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\User;
use App\UserEmployee;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/WarehouseAddressController.php
 */
class WarehouseAddressControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }
    /**
     * @return void
     */
    public function testSetDefaultAddress()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/warehouse-address/set-default/3
             * method = PATCH
             * body = [[]]
             */
            $response =  $this->signIn($this->user)->json('PATCH', 'home/warehouse-address/set-default/1', $body);
            $response->assertStatus(200);
        }
    }


    /**
     * 子账号设置了默认仓库， 应该与主账号独立，不会互相影响
     */
    public function testSetDefaultAddressRamAccount()
    {
        $userWarehouse = $this->user->default_warehouse;
        $employee = factory(UserEmployee::class)->create(['user_id' => $this->user->id]);
        $response = $this->employeeSign($employee)->json('PATCH', route('home.warehouse-address.set-default', [
            'id' => 100
        ]));
        $response->assertOk();

        // 主账号的默认仓库不变
        $this->user->refresh();
        $this->assertEquals($userWarehouse, $this->user->getAttributes()['default_warehouse']);

        // 子账号的默认仓库已经变化了
        $employee->refresh();
        $this->assertEquals($employee->default_warehouse, 100);
    }


    /**
     * 主账号设置了默认仓库， 应该与子账号独立，不会互相影响
     */
    public function testSetDefaultAddressMainAccount()
    {
        $employee = factory(UserEmployee::class)->create(['user_id' => $this->user->id]);
        $response = $this->signIn($this->user)->json('PATCH', route('home.warehouse-address.set-default', [
            'id' => 100
        ]));
        $response->assertOk();

        // 子账号的默认仓库不变
        $employee->refresh();
        $this->assertEquals($employee->default_warehouse, 1);

        // 子账号的默认仓库已经变化了
        $this->user->refresh();
        $this->assertEquals($this->user->default_warehouse, 100);
    }
}
