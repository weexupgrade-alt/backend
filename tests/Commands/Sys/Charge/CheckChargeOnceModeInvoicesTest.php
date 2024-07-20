<?php


namespace Tests\Commands\Sys\Charge;

use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\ChargeDetail;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryError;
use App\Services\Notify\Feishu;
use App\User;
use App\WarehouseEntry;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class CheckChargeOnceModeInvoicesTest extends FeatureTestCase
{
    // 回滚测试数据
    use DatabaseTransactions;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $this->mockUserPanel($user->getAttributes());
        // mock Fei Shu 通知
        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });
    }

    private function checkTestInvoices($order)
    {
        $this->mock("user_panel", function ($mock) use ($order) {
            $chargeNamesMockData = $this->getChargeNamesMockData();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn($chargeNamesMockData);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs()->andReturn([]);
            $mock->shouldReceive('pushUser')->withAnyArgs()->andReturn([]);
            $mock->shouldReceive('postInvoicesListsForTransfer')->withAnyArgs()->andReturn([
                'code' => 200,
                'data' => [
                    ['name' => 'HANDLE', 'mode' => 'once', 'identifier' => $order->id, 'identifier_type' => get_class($order), 'charged_at' => '01:00:00'],
                    ['name' => 'HANDLE', 'mode' => 'once', 'identifier' => $order->id, 'identifier_type' => get_class($order), 'charged_at' => '01:00:00'],
                    ['name' => 'HANDLE', 'mode' => 'muti', 'identifier' => $order->id, 'identifier_type' => get_class($order), 'charged_at' => '01:00:00'],
                ],
            ]);
        });
        $logPath = storage_path('logs/check-charge-once-mode-invoices.log');
        if (file_exists($logPath)) {
            file_put_contents($logPath, '');
        }
        //$this->artisan("sys:check-charge-once-mode-invoices --symbol=2024-07-03 --sendType=feishu --identifier_type=" . addslashes (get_class($order)) . ' --identifier=' . $order->id);
        $this->artisan("sys:check-charge-once-mode-invoices --symbol=2024-07-03 --sendType=feishu ");
        $this->assertFileExists($logPath);
        $logContents = file_get_contents($logPath);
        $this->assertStringContainsString('mode：once 存在多笔流水记录(2)', $logContents);
        $this->assertStringContainsString('订单类型：' . get_class($order), $logContents);
    }

    /**
     * @group CheckChargeOnceModeInvoicesTest-testCheckOutboundOrder
     * @return void
     */
    public function testCheckOutboundOrder()
    {
        //小包
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $order->updated_at = '2024-07-02 01:00:00';
        $order->state = OutboundOrder::STATE_FINISHED;
        $order->price_table = ['sum' => 10];
        $order->save();
        $this->checkTestInvoices($order);

        //小宗
        $order = factory(BulkOutboundOrder::class)->create([
            'id' => 1,
            'warehouse_id' => 1,
        ]);
        $order->updated_at = '2024-07-02 01:00:00';
        $order->state = BulkOutboundOrder::STATE_FINISHED;
        $order->price_table = ['sum' => 10];
        $order->save();

        $this->checkTestInvoices($order);
    }

    /**
     * @group CheckChargeOnceModeInvoicesTest-testWarehouseEntry
     * @return void
     */
    public function testWarehouseEntry()
    {
        $entry = factory(WarehouseEntry::class)->create();
        $detail = factory(ChargeDetail::class)->create([
            'chargeable_type' => WarehouseEntry::class,
            'chargeable_id' => $entry->id
        ]);
        $detail->paid_at = '2024-07-02 01:00:00';
        $detail->save();
        $this->checkTestInvoices($entry);

        $entry = factory(BulkWarehouseEntry::class)->create();
        $detail = factory(ChargeDetail::class)->create([
            'chargeable_type' => BulkWarehouseEntry::class,
            'chargeable_id' => $entry->id
        ]);
        $detail->paid_at = '2024-07-02 01:00:00';
        $detail->save();
        $this->checkTestInvoices($entry);
    }

    public function testReturnOrder()
    {
        $order = factory(ReturnOrder::class)->create();
        $detail = factory(ChargeDetail::class)->create([
            'chargeable_type' => ReturnOrder::class,
            'chargeable_id' => $order->id
        ]);
        $detail->paid_at = '2024-07-02 01:00:00';
        $detail->save();
        $this->checkTestInvoices($order);
    }

    public function testReturnPlanEntryBox()
    {
        $order = factory(ReturnPlanEntryBox::class)->create();
        $detail = factory(ChargeDetail::class)->create([
            'chargeable_type' => ReturnPlanEntryBox::class,
            'chargeable_id' => $order->id
        ]);
        $detail->paid_at = '2024-07-02 01:00:00';
        $detail->save();
        $this->checkTestInvoices($order);
    }

    public function testReturnPlanEntryError()
    {
        $order = factory(ReturnPlanEntryError::class)->create();
        $detail = factory(ChargeDetail::class)->create([
            'chargeable_type' => ReturnPlanEntryError::class,
            'chargeable_id' => $order->id
        ]);
        $detail->paid_at = '2024-07-02 01:00:00';
        $detail->save();
        $this->checkTestInvoices($order);
    }

}
