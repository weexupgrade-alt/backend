<?php

namespace Tests\Feature\Home;

use App\User;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class UserStatementsControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 查询金额流水成功
     * @group UserStatements
     */
    public function testQueryStatementsSuccess()
    {
        $user = User::query()->first();
        $this->signIn($user)->getJson(
            route('home.user-statements.index', [
                'warehouse_id'      => 7,
                'statement_id'      => 'W800002304110031',
                'order_id'          => 'B800002304020001',
                'direction'         => 'out',
                'page'              => 1,
                'per_page'          => 1,
                'queryDateRange'    => '2022-03-15 - 2023-04-11',
            ])
        )->assertStatus(200);
    }


    /**
     * 导出金额流水成功
     * @group UserStatements
     */
    public function testExportStatementsSuccess()
    {
        $user = User::query()->first();
        $this->signIn($user)->getJson(
            route('home.user-statements.index', [
                'warehouse_id'      => 7,
                'statement_id'      => 'W800002304110031',
                'order_id'          => 'B800002304020001',
                'direction'         => 'out',
                'page'              => 1,
                'per_page'          => 1,
                'exportExcel'       => 1,
                'queryDateRange'    => '2022-03-15 - 2023-04-11',
            ])
        )->assertStatus(200);
    }
}
