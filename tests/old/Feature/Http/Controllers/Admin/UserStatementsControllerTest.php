<?php

namespace Tests\Feature\Http\Controllers\Admin;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/UserStatementsController.php
 */
class UserStatementsControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * @return void
     */
    public function testStore()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('charge')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 100,
                'credit' => 0,
            ]);
        });
        $bodyList = array(
            0 =>
                array(
                    'remark' => '2023-04-03 美国公款到账 $20,000.00',
                    'user_id' => '80000',
                    'amount' => 20000,
                    'currency' => 'USD'
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/user-statements
             * method = POST
             * body = [{"remark":"2023-04-03 \u7f8e\u56fd\u516c\u6b3e\u5230\u8d26 $20,000.00","user_id":"82670","amount":20000}]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/user-statements', $body);
            $response->assertStatus(200);
        }
    }
}
