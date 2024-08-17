<?php

namespace Tests\Unit\Services\ExcelWriter;

use App\BackendTask;
use App\BulkCommodity;
use App\BulkWarehouseInventoryLog;
use App\InventoryLog;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class BulkCommodityStorageRecordsWriterTest extends FeatureTestCase
{
    use DatabaseTransactions;

    private $isChinese;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * 测试 client 端大宗商品出入库excel导出功能是否正常
     * @test
     * @group Unit/Services/ExcelWriter
     * @return void
     * @group ExcelExport
     */
    public function testItHostCanWriteExcelForBulkCommodityStorageRecords(): void
    {
        $user = User::query()->first();
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });

        /**
         * @psalm-suppress UndefinedInterfaceMethod
         */
        $token = auth('web')->login($user);

        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $user->id
        ]);

        // 创建测试数据
        $log = factory(BulkWarehouseInventoryLog::class)->create([
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED,
            'add_quantity' => 1,
            'after_quantity' => 1,
            'commodity_id' => $bulkCommodity->id,
        ]);

        // 默认导出
        $response = $this->get('/bulk-service/commodities/storage/records?exportExcel=true&token=' .
            $token . '&language=zh_CN');
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
//        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        // 判断导出的文件内容是否符合预期
//        $response->assertSee('ID,商品,条码,类型,数量,变更前数量,变更后数量,订单号,头程号,储位,仓库,时间');

//        $seeData = [
//            $log->id . "\t",
//            $log->commodity_name,
//            $log->commodity_barcode . "\t",
//            $log->human_change_method,
//            $log->add_quantity > 0 ? $log->add_quantity : $log->deduce_quantity,
//            $log->before_quantity,
//            $log->after_quantity,
//            $log->order_no,
//            $log->entry_no,
//            $log->rawContainer() ?? $log->container,
//            $log->warehouse->code,
//            $log->created_at . "\t",
//        ];
//
//        foreach ($seeData as $see) {
//            $response->assertSeeText($see);
//        }
    }
}
