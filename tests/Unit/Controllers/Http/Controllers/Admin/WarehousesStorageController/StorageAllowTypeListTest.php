<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\WarehousesStorageController;

use App\WarehouseStorage;
use Tests\Unit\UnitTestCase;

class StorageAllowTypeListTest extends UnitTestCase
{
    public function testBaseStorageAAllowTypeList()
    {
        $url = 'admin.warehouse-storage.storage-allow-type-list';

        $storage = factory(WarehouseStorage::class)->create([
            'allow_type' => WarehouseStorage::ALLOW_TYPE_OUTBOUND,
            'warehouse_id' => 1,
        ]);

        $response = $this->adminSignIn()->get(route($url));
        $response->assertOk();
        $content = $response->json();
        // 这里应该只查出来了一个
        $this->assertEquals(1, count($content['data']['data']));

        // 查看下数据
        $this->assertEquals($storage->id, $content['data']['data'][0]['id']);
    }
}
