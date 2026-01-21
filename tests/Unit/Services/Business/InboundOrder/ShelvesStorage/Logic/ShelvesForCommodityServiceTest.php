<?php

namespace Services\Business\InboundOrder\ShelvesStorage\Logic;

use App\AdminUser;
use App\Commodity;
use App\Services\Business\InboundOrder\ShelvesStorage\ShelvesStorageService;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use Tests\TestCase;

class ShelvesForCommodityServiceTest extends TestCase
{
    public function testRunSuccess()
    {
        // 模拟登陆， 拿取管理员id
        $adminUser = AdminUser::find(1);
        $token = auth()->login($adminUser);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);

        // 整理测试数据
        $commodity = factory(Commodity::class)->create();
        $requestData = [
            'barCode' => $commodity->barCode,
            'count' => 1,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_COMMODITY,
            'warehouse_id' => 1,
        ];

        $service = ShelvesStorageService::getService('commodity', $requestData);
        $result = $service->handle();

        // 推荐出来了两个储位，
        $this->assertCount(2, $result['data']);
    }
}
