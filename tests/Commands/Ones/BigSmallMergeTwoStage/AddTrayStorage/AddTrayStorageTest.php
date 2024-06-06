<?php

namespace Ones\BigSmallMergeTwoStage\AddTrayStorage;

use App\Warehouse;
use App\WarehousesStorage;
use Tests\Unit\UnitTestCase;

class AddTrayStorageTest extends UnitTestCase
{
    /**
     * @group test-add-tray-storage-command
     */
    public function testAddTrayStorageCommand()
    {
        // 执行脚本 创建几个储位出来看看效果
        $this->artisan('ones:big-small-merge-two-stage:add-storage-tray')->assertSuccessful();

        // 查看下创建出来的储位
        $storage = WarehousesStorage::query()->orderByDesc('id')->first();
        $this->assertEquals(Warehouse::CONTAINER_AREA_TYPE_TRAY, $storage->container_type);
    }
}
