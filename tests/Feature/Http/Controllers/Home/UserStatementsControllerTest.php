<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\BackendTask;
use Tests\FeatureTestCase;

class UserStatementsControllerTest extends FeatureTestCase
{
    public function testIndexSuccess(): void
    {
        $this->signIn($this->user)->getJson(
            route('home.user-statements.index', [
                'warehouseId' => 1,
                'statementId' => 'W800002304110031',
                'orderId' => 'B800002304020001',
                'direction' => 'out',
                'page' => 1,
                'perPage' => 1,
                'queryDateRange' => '2024-01-01 - 2024-01-31',
            ])
        )->assertStatus(200);
    }

    /**
     * @return void
     */
    public function testIndexWhenExport(): void
    {
        $response = $this->signIn($this->user)->getJson(
            route('home.user-statements.index', [
                'warehouseId' => 1,
                'statementId' => 'W800002304110031',
                'orderId' => 'B800002304020001',
                'direction' => 'out',
                'page' => 1,
                'perPage' => 1,
                'exportExcel' => 1,
                'queryDateRange' => '2024-01-01 - 2024-01-31',
            ])
        );

        $response->assertStatus(200);
        $responseArray = json_decode($response->getContent(), true);
        $this->assertTrue(
            BackendTask::query()->where('id', $responseArray['data']['id'])->exists()
        );
    }
}
