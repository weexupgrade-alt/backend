<?php

namespace Tests\Feature\Home;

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
