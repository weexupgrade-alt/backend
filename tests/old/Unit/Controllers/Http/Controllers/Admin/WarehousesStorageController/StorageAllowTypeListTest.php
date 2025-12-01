<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehousesStorageController;

use App\WarehouseStorage;
use Tests\old\Unit\UnitTestCase;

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
    }
}
