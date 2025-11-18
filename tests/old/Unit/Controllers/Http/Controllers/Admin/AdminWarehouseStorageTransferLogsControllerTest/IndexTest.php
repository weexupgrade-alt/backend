<?php

namespace AdminWarehouseStorageTransferLogsControllerTest;

use App\Commodity;
use App\Models\WarehouseStorageTask;
use App\Models\WarehouseStorageTransferLogs;
use Tests\old\Unit\UnitTestCase;

class IndexTest extends UnitTestCase
{
    public function testIndex()
    {
        // 创建一些数据
        $commodity = factory(Commodity::class)->create();
        $log1 = factory(WarehouseStorageTransferLogs::class)->create([
            'from_container_id' => 1,
            'to_container_id' => 2,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'user_id' => 80000,
            'created_at' => '2020-01-02 00:00:00',
            'source' => WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
        ]);
        $commodity2 = factory(Commodity::class)->create();
        $log2 = factory(WarehouseStorageTransferLogs::class)->create([
            'from_container_id' => 3,
            'to_container_id' => 4,
            'commodity_id' => $commodity2->id,
            'warehouse_id' => 1,
            'user_id' => 80001,
            'created_at' => '2020-02-02 00:00:00'
        ]);

        $url = 'admin.warehouse-storage-transfer-logs.index';

        $response = $this->adminSignIn()->get(route($url));
        $response->assertOk();
        $this->assertCount(2, $response->json()['data']['data']);

        // 根据创建时间来查询
        $response = $this->adminSignIn()->get(route($url, ['queryDateRange' => '2020-01-01 - 2020-01-31']));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        $this->assertEquals($log1->from_container_id, $response->json()['data']['data'][0]['from_container_id']);

        // 查询对应用户
        $response = $this->adminSignIn()->get(route($url, ['userId' => 80000]));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        $this->assertEquals(80000, $response->json()['data']['data'][0]['user_id']);

        // 查询对应储位
        $response = $this->adminSignIn()->get(route($url, ['fromContainerId' => $log1->from_container_id]));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        $this->assertEquals($log1->from_container_id, $response->json()['data']['data'][0]['from_container_id']);

        // 查询目标储位
        $response = $this->adminSignIn()->get(route($url, ['toContainerId' => $log2->to_container_id]));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        $this->assertEquals($log2->to_container_id, $response->json()['data']['data'][0]['to_container_id']);

        // 根据barcode 查询
        $response = $this->adminSignIn()->get(route($url, ['barcodeOrSku' => $commodity->barCode]));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        $this->assertEquals($commodity->barCode, $response->json()['data']['data'][0]['commodity']['barCode']);

        // 根据SKU 查询
        $response = $this->adminSignIn()->get(route($url, ['barcodeOrSku' => $commodity2->SKU]));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        $this->assertEquals($commodity2->SKU, $response->json()['data']['data'][0]['commodity']['SKU']);

        // 根据不同source 来进行查询
        $response = $this->adminSignIn()->get(route($url, ['source' => 'transfer']));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        // @codingStandardsIgnoreLine
        $this->assertEquals('库内转移', $response->json()['data']['data'][0]['source_name']);

        $response = $this->adminSignIn()->get(route($url, ['source' => 'replenish']));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        // @codingStandardsIgnoreLine
        $this->assertEquals('储位补货', $response->json()['data']['data'][0]['source_name']);
    }
}
