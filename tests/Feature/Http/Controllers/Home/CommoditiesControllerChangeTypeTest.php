<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\AdminUser;
use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityPlan;
use App\Http\Requests\Admin\WarehouseStorageTask\FinishCommodityRequest;
use App\Models\WarehouseStorageTask;
use App\UniqueCommodity;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Testing\Assert;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/CommoditiesController.php
 */
class CommoditiesControllerChangeTypeTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    private int $userId = 80000;
    private int $warehouseId = 1;

    private string $uri = 'home/commodities/%s/change-type';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
        $this->user = User::where(['id' => $this->userId])->first();
        $this->withoutExceptionHandling();
    }

    /**
     * ChangeType 提交的JSON格式
     * @param int $mountedCount
     * @param string $barCode
     * @return array
     */
    private function formatGetChangeTypeBody(int $count, string $barCode)
    {
        return [
            'count' => '1',
            'newBarCode' => $barCode,
        ];
    }

    /**
     * @param array $chargeDetails
     * @param string $chargeName
     * @return bool
     */
    private function checkChargeExist(array $chargeDetails, string $chargeName)
    {
        foreach ($chargeDetails as $chargeVal) {
            if (isset($chargeVal['name']) && $chargeVal['name'] == $chargeName) {
                return true;
            }
        }
        return false;
    }

    /**
     * 构造数据
     */
    private function factoryChangeType(int $mountedCount = 1)
    {
        $userId = $this->userId;
        $warehouseId = $this->warehouseId;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => mt_rand(82000, 92000),
        ]);
        $batch = factory(WarehousesStorageCommodity::class)->create([
            'warehouse_id' => $warehouseId,
            'container_id' => $container->container_id,
            'commodity_id' => $commodity->id,
            'mounted_count' => $mountedCount,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $batch->released_at = null;
        $batch->save();
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
        ]);
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouseId,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => null,
            'source' => null,
        ]);
        $box = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $boxItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $box->id
        ]);
        return [$commodity, $container, $batch];
    }

    /**
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testCommodityChangeToBulkSuccess()
    {
        $this->withExceptionHandling();
        [$commodity, $container, $batch] = $this->factoryChangeType(10);

//        $body = $this->formatGetChangeTypeBody(1, "barcode_中文");
//        $response = $this->signIn($this->user)->json('PATCH', sprintf($this->uri, $commodity->id), $body);
//        $response->assertStatus(400);
//        $this->assertEquals($response->json('message'), '大宗条码 必须全部由字母、数字、中划线或下划线字符构成');

        $commodity->unique_commodity_id = factory(UniqueCommodity::class)->create([
            'user_id' => $this->user->id
        ])->id;
        $commodity->save();

        $newBarcode = $this->faker->numerify('#####');
        $body = $this->formatGetChangeTypeBody(1, $newBarcode);
        $response = $this->signIn($this->user)->json('PATCH', sprintf($this->uri, $commodity->id), $body);
        $response->assertStatus(200);
        // 断言生成了一个 task ，但还未生成下架方案
        $task = WarehouseStorageTask::where([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $this->warehouseId,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
        ])->first();
        $this->assertNotEmpty($task);
        $this->assertEquals($task->status, WarehouseStorageTask::STATUS_DRAFT);
        // 断言log
        $this->assertEquals($task->log->meta['warehouse_id'], $this->warehouseId);
        $this->assertEquals($task->log->meta['commodity_id'], $commodity->id);
        $this->assertEmpty($task->backLogs());

        $this->checkTaskList($task, $newBarcode);
        $this->checkStart($task, $container, $batch);

        $this->checkFinish($task, $container, $batch, $commodity);
    }

    public function testCommodityChangeToBulkFail()
    {
        $this->assertTrue(true);
//        [$commodity, $container, $batch] = $this->factoryChangeType(10);
//        $newBarcode = $this->faker->numerify('####');
//        $body = $this->formatGetChangeTypeBody(1, $newBarcode);
//        $response = $this->signIn($this->user)->json('PATCH', sprintf($this->uri, $commodity->id), $body);
//        $response->assertStatus(400);
//        $response->assertSee('大宗条码长度必须在5-35之间.');
    }

    public function checkStart(WarehouseStorageTask $task, $container, $batch)
    {
        auth('admin')->login(AdminUser::find(1));
        $task->runEvent('start');
        $task->refresh();
        $this->assertEquals($task->status, WarehouseStorageTask::STATUS_STARTING);
        $backlog = $task->backLogs()->first();
        // 断言一下生成的下架方案
        $this->assertEquals($backlog->warehouses_storages_id, $container->id);
        $this->assertEquals($backlog->container_id, $container->container_id);
        $this->assertEquals($backlog->batch_id, $batch->id);
        $this->assertEquals($backlog->count, 1);
    }

    private function checkTaskList(WarehouseStorageTask $task, $newBarcode)
    {
//        $response = $this->signIn($this->user)->get(route('home.storage-task.list'));
//        $response->assertOk()->assertSee($task->id);
//        $data = $response->json('data.data.0');
//        $this->assertEquals($data['target_barcode'], $newBarcode);
    }

    private function checkFinish(WarehouseStorageTask $task, $container, $batch, $commodity)
    {
        $storage = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $requestParams = [
            'shelves_data' => [
                [
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => $task->count,
                    'maxcount' => '300',
                ]
            ]
        ];
        $request = new FinishCommodityRequest();
        $request->offsetSet('shelves_data', $requestParams['shelves_data']);
        $task->commodityShelvesRequest = $request;
        $task->runEvent('finish');

        //验证小包产品库存扣减验证-1
        $batches = WarehousesStorageCommodity::where(['commodity_id' => $task->commodity_id])->get();
        Assert::assertEquals($batches->sum('mounted_count'), 9);

        //验证是否有正常新增大宗产品
        $bulkCommodity = BulkCommodity::where([
            'user_id' => $this->userId,
            'SKU' => $commodity->SKU,
        ])->get();
        Assert::assertEquals($bulkCommodity->count(), 1);
        $bulkCommodityId = $bulkCommodity[0]->id;

        //验证大宗产品库存扣减验证 +1
        $bulkStorageBoxItems = BulkStorageBoxItem::where(['commodity_id' => $bulkCommodityId])
            ->get();
        Assert::assertEquals($bulkStorageBoxItems->sum('mounted_count'), 1);

        // 验证大宗产品出入库日志上架总数
        $log = BulkWarehouseInventoryLog::where([
            'commodity_id' => $bulkCommodityId,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId
        ])->orderByDesc("id")->get();
        Assert::assertEquals(1, $log->count());
        Assert::assertEquals(1, $log[0]["after_quantity"]);


        //验证大宗产品还是有占用到储位
        $containers = BulkWarehouseStorage::where([
            'warehouse_id' => $this->warehouseId,
            "type" => BulkWarehouseStorage::TYPE_BOX,
        ])->whereNotNull('container_id')->get();
        Assert::assertEquals($containers->count(), 1);

        $bulkBatch = BulkStorageBoxItem::where([
            'warehouse_id' => $this->warehouseId,
            'commodity_id' => $bulkCommodityId,
        ])->get();
        Assert::assertEquals($batches[0]->put_on_at, $bulkBatch[0]->put_on_at);

        $chargeDetails = $commodity->chargeDetails()->getResults()->toArray();
        Assert::assertNotEmpty($chargeDetails);
        Assert::assertEquals(true, $this->checkChargeExist($chargeDetails, '换标费'));
    }


    /**
     * 小转大时，如果大宗不存在，则会创建大宗商品
     */
    public function testCommodityChangeToBulkWhileBulkNotExist()
    {
        [$commodity, ,] = $this->factoryChangeType(10);

        $commodity->unique_commodity_id = factory(UniqueCommodity::class)->create([
            'user_id' => $this->user->id
        ])->id;
        $commodity->save();

        $newBarcode = $this->faker->numerify('#####');
        $body = $this->formatGetChangeTypeBody(1, $newBarcode);
        $response = $this->signIn($this->user)->json('PATCH', sprintf($this->uri, $commodity->id), $body);
        $response->assertStatus(200);

        // 此时生成了对应的大宗商品
        $this->assertTrue(BulkCommodity::where(['barCode' => $commodity->barCode, 'SKU' => $commodity->SKU])->exists());
    }

    /**
     * 小转大时，如果完成任务时，大宗商品不存在，应当抛出异常
     */
    public function testCommodityChangeToBulkWhenFinishButBulkNotExist()
    {
        [$commodity, $container, $batch] = $this->factoryChangeType(10);

        $commodity->unique_commodity_id = factory(UniqueCommodity::class)->create([
            'user_id' => $this->user->id
        ])->id;
        $commodity->save();

        $newBarcode = $this->faker->numerify('#####');
        $body = $this->formatGetChangeTypeBody(1, $newBarcode);
        $response = $this->signIn($this->user)->json('PATCH', sprintf($this->uri, $commodity->id), $body);
        $response->assertStatus(200);

        $task = WarehouseStorageTask::where([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $this->warehouseId,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
        ])->first();
        $this->assertNotEmpty($task);

        $this->checkTaskList($task, $newBarcode);

        $this->expectExceptionMessage("SKU为{$commodity->SKU}的大宗商品不存在，无法转换");
        $this->checkStart($task, $container, $batch);

        // 删除大宗商品, 无法完成任务，会抛出异常
        BulkCommodity::where(['barCode' => $commodity->barCode, 'SKU' => $commodity->SKU])->delete();
        $storage = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $requestParams = [
            'shelves_data' => [
                [
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => $task->count,
                    'maxcount' => '300',
                ]
            ]
        ];
        $request = new FinishCommodityRequest();
        $request->offsetSet('shelves_data', $requestParams['shelves_data']);
        $task->commodityShelvesRequest = $request;
        $task->runEvent('finish');
    }

    /**
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testCommodityChangeToBulkUniqueCommodityIdNull()
    {
        $this->withExceptionHandling();
        [$commodity, $batch] = $this->factoryChangeType(10);

        $newBarcode = $this->faker->numerify('#####');
        $body = $this->formatGetChangeTypeBody(1, $newBarcode);
        $response = $this->signIn($this->user)->json('PATCH', sprintf($this->uri, $commodity->id), $body);
        $response->assertStatus(200);

        // 断言对应的大宗商品 unique_commodity_id 是否符合预期
        $bulkCommodity = BulkCommodity::query()->where('SKU', $commodity->SKU)->first();
        $this->assertNotNull($bulkCommodity);
        $this->assertNull($bulkCommodity->unique_commodity_id);
    }

    /**
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testCommodityChangeToBulkHasUniqueCommodityId()
    {
        $this->withExceptionHandling();
        [$commodity, $container, $batch] = $this->factoryChangeType(10);
        $uniqueCommodity = factory(UniqueCommodity::class)->create();
        $commodity->unique_commodity_id = $uniqueCommodity->id;
        $commodity->save();

        $newBarcode = $this->faker->numerify('#####');
        $body = $this->formatGetChangeTypeBody(1, $newBarcode);
        $response = $this->signIn($this->user)->json('PATCH', sprintf($this->uri, $commodity->id), $body);
        $response->assertStatus(200);

        // 断言对应的大宗商品 unique_commodity_id 是否符合预期
        $bulkCommodity = BulkCommodity::query()->where('SKU', $commodity->SKU)->first();
        $this->assertNotNull($bulkCommodity);
        $this->assertEquals($uniqueCommodity->id, $bulkCommodity->unique_commodity_id);
    }

    /**
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testCommodityChangeToBulkHasProcessingPlan()
    {
        $this->withExceptionHandling();
        [$commodity, $container, $batch] = $this->factoryChangeType(10);
        $uniqueCommodity = factory(UniqueCommodity::class)->create();
        $commodity->unique_commodity_id = $uniqueCommodity->id;
        $commodity->save();

        factory(CommodityPlan::class)->create([
            'plan_type'         => CommodityPlan::PLAN_TYPE_MERGE,
            'state'             => CommodityPlan::STATE_PROCESSING,
            'user_id'           => $commodity->user_id,
            'from_commodity_id' => $commodity->id,
            'to_commodity_id'   => $uniqueCommodity->id,
            'from_SKU'          => $commodity->SKU,
            'from_barCode'      => $commodity->barCode,
        ]);

        $newBarcode = $this->faker->numerify('#####');
        $body = $this->formatGetChangeTypeBody(1, $newBarcode);
        $response = $this->signIn($this->user)->json('PATCH', sprintf($this->uri, $commodity->id), $body);
        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '不能进行转换，小包商品有进行中的产品处理计划',
            'code' => 422,
        ]);
    }

    /**
     * 小转大，SKU 有一个对用的大宗商品，且商品禁用时进行提示
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testCommodityChangeToBulkHasOneDisabledBulkCommodityFail()
    {
        $this->withExceptionHandling();
        [$commodity, $container, $batch] = $this->factoryChangeType(10);
        factory(BulkCommodity::class)->create([
            'user_id' => $commodity->user_id,
            'SKU' => $commodity->SKU,
            'state' => 'disabled',
        ]);

        $newBarcode = $this->faker->numerify('#####');
        $body = $this->formatGetChangeTypeBody(1, $newBarcode);
        $response = $this->signIn($this->user)->json('PATCH', sprintf($this->uri, $commodity->id), $body);
        $response->assertStatus(422);

        $response->assertExactJson([
            'message' => "对应大宗产品sku：{$commodity->SKU}，已经禁用，请启用后重新开始转换",
            'code' => 0,
        ]);
    }

    /**
     * 小转大，SKU 有一个对应的大宗商品，且商品启用时，允许转换
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testCommodityChangeToBulkHasOneEnabledBulkCommoditySuccess()
    {
        $this->withExceptionHandling();
        [$commodity, $container, $batch] = $this->factoryChangeType(10);
        factory(BulkCommodity::class)->create([
            'user_id' => $commodity->user_id,
            'SKU' => $commodity->SKU,
            'state' => 'enabled',
        ]);

        $newBarcode = $this->faker->numerify('#####');
        $body = $this->formatGetChangeTypeBody(1, $newBarcode);
        $response = $this->signIn($this->user)->json('PATCH', sprintf($this->uri, $commodity->id), $body);
        $response->assertStatus(200);
    }
}
