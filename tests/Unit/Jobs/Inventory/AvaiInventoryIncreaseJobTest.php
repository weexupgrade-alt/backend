<?php

namespace Tests\Unit\Jobs\Inventory;

use App\BulkOutboundOrder;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class AvaiInventoryIncreaseJobTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * 当大宗商品不存在（当事务回滚时可能发生），应当不会触发异常
     */
    public function testHandleWhenBulkCommodityNotExist()
    {
        $job = new AvaiInventoryIncreaseJob(1, 1, BulkOutboundOrder::class);
        $job->handle();
        $this->expectOutputString('');
    }

    /**
     * 当小包商品不存在（当事务回滚时可能发生），应当不会触发异常
     */
    public function testHandleWhenCommodityNotExist()
    {
        $job = new AvaiInventoryIncreaseJob(1, 1, OutboundOrder::class);
        $job->handle();
        $this->expectOutputString('');
    }
}
