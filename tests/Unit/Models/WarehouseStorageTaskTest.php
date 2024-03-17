<?php

namespace Tests\Unit\Models;

use App\BulkCommodity;
use App\Commodity;
use App\Models\WarehouseStorageTask;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class WarehouseStorageTaskTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * @group cancel_task
     * @return void
     */
    public function testCanCancel()
    {
        // 大小转换/转移/补货/零星下架，都能取消
        $task = factory(WarehouseStorageTask::class)->create([
            'status' => WarehouseStorageTask::STATUS_STARTING,
            'source_type' => WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER,
        ]);
        $this->assertTrue($task->can_cancel);

        $task = factory(WarehouseStorageTask::class)->create([
            'status' => WarehouseStorageTask::STATUS_STARTING,
            'source_type' => WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
        ]);
        $this->assertTrue($task->can_cancel);

        $task = factory(WarehouseStorageTask::class)->create([
            'status' => WarehouseStorageTask::STATUS_STARTING,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
        ]);
        $this->assertTrue($task->can_cancel);

        $task = factory(WarehouseStorageTask::class)->create([
            'status' => WarehouseStorageTask::STATUS_STARTING,
            'source_type' => WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER,
        ]);
        $this->assertTrue($task->can_cancel);

        // 不是草稿、开始不能取消
        $task = factory(WarehouseStorageTask::class)->create([
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
        ]);
        $task->status = WarehouseStorageTask::STATUS_REJECTED;
        $this->assertFalse($task->can_cancel);

        // 草稿能取消
        $task = factory(WarehouseStorageTask::class)->create([
            'source_type' => WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
        ]);
        $this->assertTrue($task->can_cancel);

        // 进行中，能取消
        $task = factory(WarehouseStorageTask::class)->create([
            'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
        ]);
        $task->status = WarehouseStorageTask::STATUS_STARTING;
        $this->assertTrue($task->can_cancel);
    }

    public function testGetTargetBarcodeAttribute()
    {
        // 不是大小转换的，拿不到目标条码
        $task = factory(WarehouseStorageTask::class)->create([
            'status' => WarehouseStorageTask::STATUS_STARTING,
            'source_type' => $this->faker->randomElement([
                WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
                WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
                WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER,
                WarehouseStorageTask::SOURCE_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER,
            ]),
        ]);
        $this->assertEquals('-', $task->getTargetBarcodeAttribute());

        $task = factory(WarehouseStorageTask::class)->create([
            'status' => WarehouseStorageTask::STATUS_STARTING,
            'source_type' => $this->faker->randomElement([
                WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
                WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
                WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
            ]),
        ]);
        $newBarcode = $this->faker->word;
        $task->log()->create([
            'meta' => ['new_barCode' => $newBarcode]
        ]);
        $this->assertEquals($task->getTargetBarcodeAttribute(), $newBarcode);

        // 大转小，应该能找到对应的小包产品，返回目标条码
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => $bulkCommodity->SKU,
        ]);
        $task = factory(WarehouseStorageTask::class)->create([
            'status' => WarehouseStorageTask::STATUS_STARTING,
            'commodity_id' => $bulkCommodity->id,
            'source_type' => $this->faker->randomElement([
                WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
                WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
            ]),
        ]);
        $task->log()->create([
            'meta' => ['new_barCode' => 'abc']
        ]);
        $this->assertEquals($task->getTargetBarcodeAttribute(), 'abc');

        $task->log->delete();
        $task->refresh();
        $this->assertEquals($task->getTargetBarcodeAttribute(), $commodity->barCode);

        $commodity->delete();
        $this->assertEquals($task->getTargetBarcodeAttribute(), '-');
    }
}
