<?php

namespace Tests\Feature\Home;

use App\BackendTask;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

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
                'warehouseId'      => 7,
                'statementId'      => 'W800002304110031',
                'orderId'          => 'B800002304020001',
                'direction'        => 'out',
                'page'             => 1,
                'perPage'          => 1,
                'queryDateRange'   => '1704038400 - 1706630400',
            ])
        )->assertStatus(200);
    }

    /**
     * 导出金额流水成功
     * @group UserStatements
     * @group ExcelExport
     */
    public function testExportStatementsSuccess()
    {
        $user = User::query()->first();
        $response = $this->signIn($user)->getJson(
            route('home.user-statements.index', [
                'warehouseId'      => 7,
                'statementId'      => 'W800002304110031',
                'orderId'          => 'B800002304020001',
                'direction'        => 'out',
                'page'             => 1,
                'perPage'          => 1,
                'exportExcel'      => 1,
                'queryDateRange'   => '1704038400 - 1706630400',
            ])
        )->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 查询 bills 成功
     * @group UserStatements
     */
    public function testGetBillsSuccess()
    {
        $user = User::query()->first();
        $this->signIn($user)->getJson(
            route('home.user-statements.bill', [
                'has_paid'          => true,
                'period_started_at' => '2022-03-15',
                'period_ended_at'   => '2023-04-11',
                'billed_started_at' => '2022-03-15',
                'billed_ended_at'   => '2023-04-11',
                'currency'          => Warehouse::CURRENCY_USD
            ])
        )->assertStatus(200);
    }
}
