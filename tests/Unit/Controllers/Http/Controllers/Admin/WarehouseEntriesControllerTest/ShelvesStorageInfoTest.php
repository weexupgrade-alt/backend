<?php

namespace Http\Controllers\Admin\WarehouseEntriesControllerTest;

use App\AdminUser;
use App\Commodity;
use App\Helper;
use App\RecommendWarehouseStorage;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use LogicException;
use Tests\TestCase;
use Tests\Traits\SignIn;

class ShelvesStorageInfoTest extends TestCase
{
    use DatabaseTransactions;
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * @test
     * @group warehouse-entries-shelves-storage-info-params-validate-test
     * @return void
     */
    public function testShelvesStorageInfoParamsValidate()
    {
        $url = route('admin.warehouse-entries.recommend');
        // 设置错误的参数
        $requestData = [
            'warehouseId' => 'asdasw',
            'count' => 10,
            'barCode' => 'sdas1123qqqqq',
            'sourceType' => ShelvesManager::WAREHOUSE_ENTRIES,
            'sourceId' => '123123',
        ];
        $this->adminSignIn()->get($url . '?' . http_build_query($requestData))->assertStatus(400);
    }

    /**
     * @test
     * @group warehouse-entries-shelves-storage-info-test
     * @return void
     */
    public function testShelvesStorageInfo()
    {
        $commodity1 = factory(Commodity::class)->create();
        $url = route('admin.warehouse-entries.recommend');

        /**
         * 首次上架相关测试
         */
        $requestData = [
            'warehouseId' => 1,
            'barCode' => $commodity1->barCode,
            'count' => 2,
            'sourceType' => ShelvesManager::WAREHOUSE_ENTRIES,
            'sourceId' => '123123',
        ];
        $httpBuildQuery = http_build_query($requestData);
        // 首次上架，返回一个流通区储位，和一个密集区储位
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $content = json_decode($response->content(), true);
        // 查看是否返回了2个储位
        $this->assertCount(2, $content['data'][$commodity1->id]['initStorageAreas']);
        $recommendCount = RecommendWarehouseStorage::query()->get();
        $this->assertCount(2, $recommendCount);

        // 非首次上架
        $warehouseStorage = WarehousesStorage::query()
            ->whereNull('commodity_id')
            ->first();
        $warehouseStorage->commodity_id = $commodity1->id;
        $warehouseStorage->maxcount = 10;
        $warehouseStorage->save();

        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $content = json_decode($response->content(), true);
        $this->assertCount(1, $content['data'][$commodity1->id]);
    }
}
