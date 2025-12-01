<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\BackendTask;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/BackendTaskController.php
 */
class BackendTaskControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }

    /**
     * @return void
     */
    public function testActiveNum()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/backend-task/active-num
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home/backend-task/active-num', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testDetails()
    {
        $backendTask = factory(BackendTask::class)->create([
            'failed_ids' => [],
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/backend-task/483441333860700160/details
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home/backend-task/' . $backendTask->id . '/details', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'perPage' => '15',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/backend-task
             * method = GET
             * body = [{"perPage":"15","page":"1"}]
             */
            $response = $this->json('GET', 'home/backend-task', $body);
            $response->assertStatus(200);
        }
    }
}
