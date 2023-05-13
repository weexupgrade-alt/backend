<?php

namespace Tests\Unit\Models;

use App\BulkWarehouseStorage;
use Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class BulkWarehouseStorageTest extends TestCase
{
    use DatabaseTransactions;

    public function testCacheChangedStorage()
    {
        $bulkWarehouseStorage = new BulkWarehouseStorage();
        $bulkWarehouseStorage->cacheChangedStorage(123, 'A', 1, '456', 1);
        $changedStorages = $this->getPrivateValue($bulkWarehouseStorage, 'changedStorages');
        $this->assertArrayHasKey("123-A-1-456", $changedStorages);
        $this->assertEquals(1, $changedStorages["123-A-1-456"]['count']);

        $bulkWarehouseStorage->cacheChangedStorage(123, 'A', 1, '456', 2);
        $changedStorages = $this->getPrivateValue($bulkWarehouseStorage, 'changedStorages');
        $this->assertEquals(3, $changedStorages["123-A-1-456"]['count']);

        $bulkWarehouseStorage->cacheChangedStorage(321, 'B', 1, '654', 100);
        $changedStorages = $this->getPrivateValue($bulkWarehouseStorage, 'changedStorages');
        $this->assertEquals(100, $changedStorages["321-B-1-654"]['count']);
    }
}
