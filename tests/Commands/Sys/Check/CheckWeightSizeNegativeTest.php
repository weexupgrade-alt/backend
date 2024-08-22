<?php

namespace Tests\Commands\Sys\Check;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\Commodity;
use App\OutboundOrder;
use App\PackingMaterial;
use App\Services\Notify\Feishu;
use App\User;
use App\WarehouseEntryBox;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class CheckWeightSizeNegativeTest extends FeatureTestCase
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

    private function checkTest($order)
    {
        $logPath = storage_path('logs/check-weight-size-negative.log');
        if (file_exists($logPath)) {
            file_put_contents($logPath, '');
        }
        $this->artisan("sys:check-weight-size-negative --symbol=2024-07-03 --sendType=feishu");
        $this->assertFileExists($logPath);
        $logContents = file_get_contents($logPath);
        $this->assertStringContainsString('重量尺寸字段数据有异常', $logContents);
    }

    /**
     * @group CheckWeightSizeNegativeTest1
     * @return void
     */
    public function testCheckOutboundOrder()
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $order->updated_at = '2024-07-02 01:00:00';
        $order->created_at = Carbon::now()->subDays(10);
        $fields = ['weight', 'actual_weight', 'actual_length', 'actual_width', 'actual_height'];
        $queryFieldKey = array_rand($fields);
        $checkField = $fields[$queryFieldKey];
        $order->$checkField = -10;
        $order->save();
        $this->checkTest($order);
    }

    /**
     * @group CheckWeightSizeNegativeTest1
     * @return void
     */
    public function testCheckBulkOutboundOrderDeliveryBox()
    {
        $order = factory(BulkOutboundOrder::class)->create();
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        $box->weight = -10;
        $box->save();
        $this->checkTest($box);
    }

    /**
     * @group CheckWeightSizeNegativeTest1
     * @return void
     */
    public function testCheckCommodity()
    {
        $query = factory(Commodity::class)->create();
        $fields = ['weight', 'weight', 'length', 'width', 'height'];
        $queryFieldKey = array_rand($fields);
        $checkField = $fields[$queryFieldKey];
        $query->$checkField = -10;
        $query->save();
        $this->checkTest($query);
    }

    /**
     * @group CheckWeightSizeNegativeTest1
     * @return void
     */
    public function testCheckPackingMaterials()
    {
        $query = factory(PackingMaterial::class)->create();
        $fields = ['weight', 'weight', 'length', 'width', 'height'];
        $queryFieldKey = array_rand($fields);
        $checkField = $fields[$queryFieldKey];
        $query->$checkField = -10;
        $query->save();
        $this->checkTest($query);
    }

    /**
     * @group CheckWeightSizeNegativeTest1
     * @return void
     */
    public function testCheckWarehouseEntryBoxes()
    {
        $query = factory(WarehouseEntryBox::class)->create();
        $fields = ['weight', 'weight', 'length', 'width', 'height'];
        $queryFieldKey = array_rand($fields);
        $checkField = $fields[$queryFieldKey];
        $query->$checkField = -10;
        $query->save();
        $this->checkTest($query);
    }
}
