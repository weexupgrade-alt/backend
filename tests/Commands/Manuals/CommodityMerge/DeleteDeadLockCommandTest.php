<?php

namespace Manuals\CommodityMerge;

use App\Services\CommodityMerge\BaseData;
use Illuminate\Support\Facades\Cache;
use Tests\Unit\UnitTestCase;

class DeleteDeadLockCommandTest extends UnitTestCase
{
    public function testDeleteDeadLockCommand()
    {
        // 锁一个产品
        $commodityId = '123123';
        $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$commodityId]);
        Cache::forever($key, '123');

        $this->assertEquals('123', Cache::get($key));

        // 删除锁
        $this->artisan('manuals:commodity-merge:delete-dead-lock --commodityId=123123')
            ->assertSuccessful()
            ->expectsOutput('删除锁成功，Key：' . $key);

        // 查看锁是否成功
        $this->assertNull(Cache::get($key));
    }
}
