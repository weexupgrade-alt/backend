<?php

namespace Tests\Feature\Admin;

use App\BulkCommodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class BulkWarehouseEntriesControllerTest extends FeatureTestCase
{
    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->save();

        $this->user = $user;
        factory(BulkCommodity::class)->createMany([
            [
                'user_id' => $user->id,
                'barCode' => 'rem',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'et',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'ea',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'blanditiis',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'aliquam',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'mollitia',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'aut',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'fuga',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'fuga1',
                'state' => 'disabled',
            ]
        ]);
    }

    /**
     * 查询大宗库存 - 成功
     * @test
     * @group feature/admin
     */
    public function testGetBulkWarehouseCommoditiesSuccess()
    {
        $response = $this->adminSignIn()->get(
            route('admin.bulk-warehouse-commodities', [
                'barCode'       => 'fuga',
                'categoryId'    => 1,
                'isEnabled'     => true,
                'warehouseId'   => 1,
                'userId'        => $this->user->id,
            ])
        );

        $response->assertStatus(200);
    }
}
