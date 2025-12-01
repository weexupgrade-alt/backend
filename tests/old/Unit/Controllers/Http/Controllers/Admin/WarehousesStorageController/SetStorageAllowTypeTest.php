<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehousesStorageController;

use App\WarehouseStorage;
use Tests\old\Unit\UnitTestCase;

class SetStorageAllowTypeTest extends UnitTestCase
{
    public function testBaseSetStorageAllowType()
    {
        $url = 'admin.warehouse-storage.set-storage-allow-type';

        $storage = factory(WarehouseStorage::class)->create([
            'allow_type' => WarehouseStorage::ALLOW_TYPE_OUTBOUND,
            'warehouse_id' => 1,
        ]);

        $response = $this->adminSignIn()->post(route($url), [
            'id' => $storage->id,
            'allow_type' => WarehouseStorage::ALLOW_TYPE_ALL,
        ]);
        $response->assertOk();
        $storage->refresh();
        $this->assertEquals(WarehouseStorage::ALLOW_TYPE_ALL, $storage->allow_type);
    }
}
