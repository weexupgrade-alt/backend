<?php

namespace Tests\Unit\Services\ExcelWriter;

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

        // 创建测试数据
        $log = factory(BulkWarehouseInventoryLog::class)->create([
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED,
            'add_quantity' => 1,
            'after_quantity' => 1,
            'commodity_id' => 1,
        ]);

        // 默认导出
        $response = $this->get('/bulk-service/commodities/storage/records?exportExcel=true&token=' . $token . '&language=zh_CN');
        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        // 判断导出的文件内容是否符合预期
        $response->assertSee('ID,商品,条码,类型,数量,变更前数量,变更后数量,订单号,头程号,储位,仓库,时间');

        $seeData = [
            $log->id . "\t",
            $log->commodity_name,
            $log->commodity_barcode . "\t",
            self::getType($log->change_method, $log->add_quantity, $log->order_type),
            $log->add_quantity > 0 ? $log->add_quantity : $log->deduce_quantity,
            $log->before_quantity,
            $log->after_quantity,
            $log->order_no,
            $log->entry_no,
            $log->rawContainer() ?? $log->container,
            $log->warehouse->code,
            $log->created_at . "\t",
        ];

        foreach ($seeData as $see) {
            $response->assertSeeText($see);
        }
    }

    protected function getType(string $change_method, int $add_quantity, $order_type)
    {
        $this->isChinese = \App::getLocale() == 'zh_CN';
        $type = '';

        switch ($change_method) {
            case InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY:
                $name = $add_quantity > 0 ? '零星上架' : '零星下架';
                $type =  $this->isChinese ? $name : 'BULK SCATTER PUTAWAY';
                break;
            case InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY:
                $type =  $this->isChinese ? '小转大' : 'CHANGE TO BULK COMMODITY';
                break;
            case InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY:
                $type =  $this->isChinese ? '大转小' : 'CHANGE TO COMMON COMMODITY';
                break;
            case InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY:
                $type =  $this->isChinese ? '头程入库' : 'BULK WAREHOUSE ENTRY';
                break;
            case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY:
                $type =  $this->isChinese ? '退仓入库' : 'RETURN PLAN ENTRY';
                break;
            case InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE:
                $type =  $this->isChinese ? '退仓计划删除' : 'RETURN PLAN DELETE';
                break;
            case InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD:
                $type =  $this->isChinese ? '弃置' : 'BULK COMMODITY DISCARD';
                break;
            case InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER:
                $type =  $this->isChinese ? '出库' : 'BULK OUTBOUND ORDER' . "({$order_type})";
                $type .=  '(' . $order_type . ')';
                break;
            case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR:
                $type =  $this->isChinese ? '换标' : 'BULK COMMODITY CHANGE BARCODE';
                break;
            default:
                $type = $change_method;
        }

        return $type;
    }
}
