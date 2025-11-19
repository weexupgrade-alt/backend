<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/AdminUsersController.php
 * 重复，可以废弃
 */
class AdminUsersControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testUserManager()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1682327573405',
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/admin-users/user-manager
             * method = GET
             * body = [{"g":"1682327573405","perPage":"50","page":"1"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/admin-users/user-manager', $body);
            $response->assertStatus(200);
        }
    }

    public function testAssignUser()
    {
        $bodyList = array(
            0 =>
                array(),
            1 =>
                array(
                    'batchAssign' => 'true',
                    'checkedIds' => '80000,80001',
                ),
            2 =>
                array(
                    'batchAssign' => 'true',
                    'checkedIds' => '80000',
                ),
        );

        $u81001 = factory(User::class)->create([
            'id' => 80001,
        ]);

        foreach ($bodyList as $body) {
            /**
             * url = /admin/admin-users/assign-user/29
             * method = GET
             * body = [[],{"batchAssign":"true","checkedIds":"81862,82643,81608,81776,82421,82619,81715,81644,82736,82590,82621,82532,81750,82647,82570,82550,81753,82534,82785,81941,81694,81656,82572,82307,82057,81825,82346,82508,82762,81778,81701,82309,81639,82295,82596,81898,81805,82215,82077,82408,81728,81956,81617,82430,82086,81707,82220,82727,82678,81627,81774,81593,81722,81714,82329,81665,81959,81888,81700,81620,81880,82300,81998,81972,82388,81901,81873,81790,81803,81669,82755,81711,81982,82100,81878,81723,82207,81967,81731,82657,82056,81990,82072,81675,81926,82418,82250,81691,81607,82431,81743,81703,81973,82005,82136,82241,82285,82224,82096,82150,82277,82786,81904,82405,82283,81619,82158,82383,82375,82243,82082,82363,81900,82795,82818,82807,82842,82879,82870"}]
             */
            $response = $this->adminSignIn()->json('PUT', 'admin/admin-users/assign-user/1', $body);
            $response->assertStatus(200);

            if (isset($body['checkedIds']) && $body['checkedIds'] == '80000,80001') {
                $this->assertDatabaseHas('users', [
                    'id' => 80000,
                    'admin_user_id' => 1,
                ]);
                $this->assertDatabaseHas('users', [
                    'id' => 80001,
                    'admin_user_id' => 1,
                ]);
            }
            if (isset($body['checkedIds']) && $body['checkedIds'] == '80000') {
                $this->assertDatabaseHas('users', [
                    'id' => 80000,
                    'admin_user_id' => 1,
                ]);
                $this->assertDatabaseHas('users', [
                    'id' => 80001,
                    'admin_user_id' => null,
                ]);
            }
        }
    }

    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680443641810',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680756638971',
                    'perPage' => '20',
                    'page' => '1',
                    'search-multiEquals-orderId' => 'B824852304050001',
                    'warehouseId' => '11',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/admin-users
             * method = GET
             * body = [{"g":"1680443641810","perPage":"50","page":"1"},{"g":"1680756638971","perPage":"20","page":"1","search-multiEquals-orderId":"B824852304050001","warehouseId":"11"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/admin-users', $body);
            $response->assertStatus(200);
        }
    }

    public function testEdit()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/admin-users/31/edit
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/admin-users/1/edit', $body);
            $response->assertStatus(200);
        }
    }

    public function testUpdate()
    {
        $bodyList = array(
            0 =>
                array(
                    'username' => 'wiss.wu',
                    'name' => 'Yujuan Wu',
                    'default_warehouse' => 2,
                    'role_id' => 10,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/admin-users/31
             * method = PATCH
             * body = [{"username":"wiss.wu","name":"Yujuan Wu","default_warehouse":2,"role_id":10}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/admin-users/1', $body);
            $response->assertStatus(200);
        }
    }
}
