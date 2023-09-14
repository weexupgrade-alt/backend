<?php

namespace Http\Controllers\Admin\WarehouseEntriesControllerTest;

use App\Commodity;
use App\Helper;
use App\RecommendWarehouseStorage;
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

        // 给几个储位设置下区域
        $model = WarehousesStorage::query()->first();
    }

    /**
     * @test
     * @group warehouse-entries-shelves-storage-info-params-validate-test
     * @return void
     */
    public function testShelvesStorageInfoParamsValidate()
    {
        // 创建头程单
        $ware1 = factory(WarehouseEntry::class)->create([
            'user_id' => 80000,
            'trackingNumber' => 'test_kuaidi_0001',
            'warehouse_id' => 1,
            'state' => WarehouseEntry::STATE_DRAFT,
        ]);
        $url = route('admin.warehouse-entries.shelves-storage-info', [
            'id' => $ware1->id
        ]);
        // 无参数验证
        $this->adminSignIn()->get($url)->assertStatus(400);

        // 设置错误的参数
        $requestData = [
            'id_and_count' => 'asdasw',
        ];
        $this->adminSignIn()->get($url . '?' . http_build_query($requestData))->assertStatus(400);
        $requestData = [
            'id_and_count' => [],
        ];
        $this->adminSignIn()->get($url . '?' . http_build_query($requestData))->assertStatus(400);

        // 传入错误的商品id
        $requestData = [
            'id_and_count' => [
                '111111' => 2,
            ]
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $this->assertEquals('需要上架的商品不存在', $content['message']);
    }

    /**
     * @test
     * @group warehouse-entries-shelves-storage-info-test
     * @return void
     */
    public function testShelvesStorageInfo()
    {
        $commodity1 = factory(Commodity::class)->create();
        $commodity2 = factory(Commodity::class)->create();
        // 创建头程单
        $ware1 = factory(WarehouseEntry::class)->create([
            'user_id' => 80000,
            'trackingNumber' => 'test_kuaidi_0001',
            'warehouse_id' => 1,
            'state' => WarehouseEntry::STATE_DRAFT,
        ]);
        $url = route('admin.warehouse-entries.shelves-storage-info', [
            'id' => $ware1->id
        ]);

        /**
         * 首次上架相关测试
         */
        $requestData = [
            'id_and_count' => [
                $commodity1->id => '2',
                $commodity2->id => '2',
            ],
        ];
        // 测试新商品上架 没有填写发货区域的错误
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $this->assertEquals('新商品上架必须填写发货区域', $content['message']);

        // 首次上架，返回一个流通区储位，和一个密集区储位
        $requestData['warehouse_area'] = Warehouse::AREA_RACK;
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        // 查看是否返回了2个储位
        $this->assertCount(2, $content['data'][$commodity1->id]);
        $recommendCount = RecommendWarehouseStorage::query()->get();
        $this->assertCount(4, $recommendCount);

        // 非首次上架
        // 两个商品占用两个储位
        $warehouseStorage = WarehousesStorage::query()
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_STACK)
            ->first();
        $warehouseStorage->commodity_id = $commodity1->id;
        $warehouseStorage->save();

        $warehouseStorage = WarehousesStorage::query()
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_STACK)
            ->first();
        $warehouseStorage->commodity_id = $commodity2->id;
        $warehouseStorage->save();

        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $this->assertCount(2, $content['data'][$commodity1->id]);
    }
}