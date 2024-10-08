<?php

namespace Tests\Commands\Sys;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkStorageHistory;
use App\BulkWarehouseEntry;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\ChargeDetail;
use App\Commodity;
use App\OrderAddress;
use App\OutboundOrder;
use App\PackingMaterial;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\StorageBox;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Traits\SignIn;

class CheckCurrencyConsistenceTest extends \Tests\TestCase
{
    // 回滚测试数据
    use DatabaseTransactions;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->setUserPanelMock([]);
    }

    /**
     * 大宗 批次储位
     * @test
     * @group test-check-currency-consistence-ok
     * @return void
     */
    public function testBulkWarehousesPutCommodityBatch(): void
    {
        $date = Carbon::now()->setTime(23, 50, 0)->format('Y-m-d H:i:s');

        $warehouse = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $commodity = factory(Commodity::class)->create();

        $storage = factory(BulkWarehousesPutStorageBatch::class)->create([
            'warehouse_id' => $warehouse->id,
            'user_id' => 80000,
        ]);

        $bulkWarehousePutCommodityBatch = factory(BulkWarehousesPutCommodityBatch::class)->create([
            'parent_batch_id' => $storage->id,
            'commodity_id' => $commodity->id,
        ]);

        $chargeDetail = factory(ChargeDetail::class)->create([
            'plan_paid_at' => Carbon::now()->addHours(-3),
            'currency' => $warehouse->currency,
            'chargeable_type' => BulkWarehousesPutCommodityBatch::class,
        ]);

        $this->setUserPanelMock([
            'data' => []
        ]);
        // 先尝试检测回查不到原始订单的
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/回查不到原始订单/');

        $chargeDetail->chargeable_id = $bulkWarehousePutCommodityBatch->id;
        $chargeDetail->save();
        // 检测用户面板没有扣费数据
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/扣费了但是用户面板没有记录/');

        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $chargeDetail->chargeable_id,
                    'currency' => Warehouse::CURRENCY_USD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和用户面板记录币种不一致/');

        $bulkWarehousePutCommodityBatch->currency = Warehouse::CURRENCY_USD;
        $bulkWarehousePutCommodityBatch->save();
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和仓库币种不一致/');

        $bulkWarehousePutCommodityBatch->currency = Warehouse::CURRENCY_CAD;
        $bulkWarehousePutCommodityBatch->save();
        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $chargeDetail->chargeable_id,
                    'currency' => Warehouse::CURRENCY_CAD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/今日无事/');
    }

    /**
     * 大宗储位
     * @test
     * @group test-check-currency-consistence-ok
     * @return void
     */
    public function testBulkStorageHistory(): void
    {
        $date = Carbon::now()->setTime(23, 50, 0)->format('Y-m-d H:i:s');

        $warehouse = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $storage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouse->id,
            'user_id' => 80000,
        ]);

        $bulkStorageHistory = factory(BulkStorageHistory::class)->create([
            'container_id' => $storage->id,
            'user_id' => 80000,
        ]);

        $chargeDetail = factory(ChargeDetail::class)->create([
            'plan_paid_at' => Carbon::now()->addHours(-3),
            'currency' => $warehouse->currency,
            'chargeable_type' => BulkStorageHistory::class,
        ]);

        $this->setUserPanelMock([
            'data' => []
        ]);
        // 先尝试检测回查不到原始订单的
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/回查不到原始订单/');

        $chargeDetail->chargeable_id = $bulkStorageHistory->id;
        $chargeDetail->save();
        // 检测用户面板没有扣费数据
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/扣费了但是用户面板没有记录/');

        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $chargeDetail->chargeable_id,
                    'currency' => Warehouse::CURRENCY_USD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和用户面板记录币种不一致/');

        $bulkStorageHistory->currency = Warehouse::CURRENCY_USD;
        $bulkStorageHistory->save();
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和仓库币种不一致/');

        $bulkStorageHistory->currency = Warehouse::CURRENCY_CAD;
        $bulkStorageHistory->save();
        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $chargeDetail->chargeable_id,
                    'currency' => Warehouse::CURRENCY_CAD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/今日无事/');
    }

    /**
     * 退件计划
     * @test
     * @group test-check-currency-consistence-ok
     * @return void
     */
    public function testReturnPlayEntry(): void
    {
        /**
         * 1. 构建退件计划数据
         * 2. 构建chargedetail 数据
         * 3. 构建用户面板数据，
         * 4. 开始检测
         */
        $date = Carbon::now()->setTime(23, 50, 0)->format('Y-m-d H:i:s');

        $warehouse = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $returnPlanEntry = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => $warehouse->id,
        ]);

        $chargeDetail = factory(ChargeDetail::class)->create([
            'plan_paid_at' => Carbon::now()->addHours(-3),
            'currency' => $warehouse->currency,
            'chargeable_type' => ReturnPlanEntry::class,
        ]);
        $this->setUserPanelMock([
            'data' => []
        ]);
        // 先尝试检测回查不到原始订单的
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/回查不到原始订单/');

        $chargeDetail->chargeable_id = $returnPlanEntry->id;
        $chargeDetail->save();
        // 检测用户面板没有扣费数据
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/扣费了但是用户面板没有记录/');

        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $chargeDetail->chargeable_id,
                    'currency' => Warehouse::CURRENCY_USD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和用户面板记录币种不一致/');

        $returnPlanEntry->currency = Warehouse::CURRENCY_USD;
        $returnPlanEntry->save();
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和仓库币种不一致/');

        $returnPlanEntry->currency = Warehouse::CURRENCY_CAD;
        $returnPlanEntry->save();
        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $chargeDetail->chargeable_id,
                    'currency' => Warehouse::CURRENCY_CAD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/今日无事/');
    }

    /**
     * 退件订单
     * @test
     * @group test-check-currency-consistence-ok
     * @return void
     */
    public function testReturnOrder(): void
    {
        /**
         * 1. 构建退件订单数据
         * 2. 构建chargedetail 数据
         * 3. 构建用户面板数据，
         * 4. 开始检测
         */
        $date = Carbon::now()->setTime(23, 50, 0)->format('Y-m-d H:i:s');

        $warehouse = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $returnOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => $warehouse->id,
        ]);

        $chargeDetail = factory(ChargeDetail::class)->create([
            'plan_paid_at' => Carbon::now()->addHours(-3),
            'currency' => $warehouse->currency,
            'chargeable_type' => ReturnOrder::class,
        ]);
        $this->setUserPanelMock([
            'data' => []
        ]);
        // 先尝试检测回查不到原始订单的
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/回查不到原始订单/');

        $chargeDetail->chargeable_id = $returnOrder->id;
        $chargeDetail->save();
        // 检测用户面板没有扣费数据
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/扣费了但是用户面板没有记录/');

        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $chargeDetail->chargeable_id,
                    'currency' => Warehouse::CURRENCY_USD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和用户面板记录币种不一致/');

        $returnOrder->currency = Warehouse::CURRENCY_USD;
        $returnOrder->save();
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和仓库币种不一致/');

        $returnOrder->currency = Warehouse::CURRENCY_CAD;
        $returnOrder->save();
        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $chargeDetail->chargeable_id,
                    'currency' => Warehouse::CURRENCY_CAD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/今日无事/');
    }

    /**
     * WarehousesStorageCommodity 小宗储位
     * @test
     * @group test-check-currency-consistence-ok
     * @return void
     */
    public function testWarehouseStorageCommodity(): void
    {
        $date = Carbon::now()->setTime(23, 50, 0)->format('Y-m-d H:i:s');

        $warehouse = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        $storage = factory(WarehousesStorage::class)->create([
            'warehouse_id' => $warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);

        $box = factory(StorageBox::class)->create([
            'container_id' => $storage->id,
        ]);

        $warehouseStorageCommodity = factory(WarehousesStorageCommodity::class)->create([
            'container_id' => $storage->container_id,
            'warehouse_id' => $warehouse->id,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);

        $chargeDetail = factory(ChargeDetail::class)->create([
            'plan_paid_at' => Carbon::now()->addHours(-3),
            'currency' => $warehouse->currency,
            'chargeable_type' => WarehousesStorageCommodity::class,
        ]);

        $this->setUserPanelMock([
            'data' => []
        ]);
        // 先尝试检测回查不到原始订单的
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/回查不到原始订单/');

        $chargeDetail->chargeable_id = $warehouseStorageCommodity->id;
        $chargeDetail->save();
        // 检测用户面板没有扣费数据
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/扣费了但是用户面板没有记录/');

        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $chargeDetail->chargeable_id,
                    'currency' => Warehouse::CURRENCY_USD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和用户面板记录币种不一致/');

        $warehouseStorageCommodity->currency = Warehouse::CURRENCY_USD;
        $warehouseStorageCommodity->save();
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和仓库币种不一致/');

        $warehouseStorageCommodity->currency = Warehouse::CURRENCY_CAD;
        $warehouseStorageCommodity->save();
        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $chargeDetail->chargeable_id,
                    'currency' => Warehouse::CURRENCY_CAD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/今日无事/');
    }

    /**
     * 大宗头程入库单
     * @test
     * @group test-check-currency-consistence-ok
     * @return void
     */
    public function testBulkWarehouseEntries(): void
    {
        /**
         * 1. 构建大宗头程数据
         * 2. 构建chargedetail 数据
         * 3. 构建用户面板数据，
         * 4. 开始检测
         */
        $date = Carbon::now()->setTime(23, 50, 0)->format('Y-m-d H:i:s');

        $warehouse = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD,
        ]);
        $bulkWarehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'warehouse_id' => $warehouse->id,
        ]);

        $chargeDetail = factory(ChargeDetail::class)->create([
            'plan_paid_at' => Carbon::now()->addHours(-3),
            'currency' => $warehouse->currency,
            'chargeable_type' => BulkWarehouseEntry::class,
        ]);
        $this->setUserPanelMock([
            'data' => []
        ]);
        // 先尝试检测回查不到原始订单的
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/回查不到原始订单/');

        $chargeDetail->chargeable_id = $bulkWarehouseEntry->id;
        $chargeDetail->save();
        // 检测用户面板没有扣费数据
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/扣费了但是用户面板没有记录/');

        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $chargeDetail->chargeable_id,
                    'currency' => Warehouse::CURRENCY_USD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和用户面板记录币种不一致/');

        $bulkWarehouseEntry->currency = Warehouse::CURRENCY_USD;
        $bulkWarehouseEntry->save();
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和仓库币种不一致/');

        $bulkWarehouseEntry->currency = Warehouse::CURRENCY_CAD;
        $bulkWarehouseEntry->save();
        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $chargeDetail->chargeable_id,
                    'currency' => Warehouse::CURRENCY_CAD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/今日无事/');
    }

    /**
     * 小包头程入库单
     * @test
     * @group test-check-currency-consistence-ok
     * @return void
     */
    public function testWarehouseEntries(): void
    {
        /**
         * 1. 构建头程数据
         * 2. 构建chargedetail 数据
         * 3. 构建用户面板数据，
         * 4. 开始检测
         */
        $date = Carbon::now()->setTime(23, 50, 0)->format('Y-m-d H:i:s');

        $warehouse = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD,
        ]);
        $warehouseEntry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => $warehouse->id,
        ]);

        $chargeDetail = factory(ChargeDetail::class)->create([
            'plan_paid_at' => Carbon::now()->addHours(-3),
            'currency' => $warehouse->currency,
            'chargeable_type' => WarehouseEntry::class,
        ]);
        $this->setUserPanelMock([
            'data' => []
        ]);
        // 先尝试检测回查不到原始订单的
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/回查不到原始订单/');

        $chargeDetail->chargeable_id = $warehouseEntry->id;
        $chargeDetail->save();
        // 检测用户面板没有扣费数据
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/扣费了但是用户面板没有记录/');

        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $chargeDetail->chargeable_id,
                    'currency' => Warehouse::CURRENCY_USD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和用户面板记录币种不一致/');

        $warehouseEntry->currency = Warehouse::CURRENCY_USD;
        $warehouseEntry->save();
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和仓库币种不一致/');

        $warehouseEntry->currency = Warehouse::CURRENCY_CAD;
        $warehouseEntry->save();
        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $chargeDetail->chargeable_id,
                    'currency' => Warehouse::CURRENCY_CAD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/今日无事/');
    }

    /**
     * @test
     * @group test-check-currency-consistence-ok
     * @return void
     */
    public function testBulkOutboundOrder(): void
    {
        /**
         * 分为3步，
         * 1. 构建仓库, 币种随便设置一个
         * 2. 构建小包出库单， 状态设置为finished，修改时间设为最近3小时
         * 3. 模拟用户面板数据
         * 4. 进行检测
         */
        $date = Carbon::now()->setTime(23, 50, 0)->format('Y-m-d H:i:s');

        $warehosue = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $outboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => 'vc',
            'state' => BulkOutboundOrder::STATE_FINISHED,
            'updated_at' => Carbon::now()->addHours(-3),
            'warehouse_id' => $warehosue->id,
        ]);
        // 修改状态
        $outboundOrder->state = BulkOutboundOrder::STATE_FINISHED;
        $outboundOrder->save();

        // 进行个检测
        $this->setUserPanelMock([
            'data' => []
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/扣费了但是用户面板没有记录/');
        // 在用户面板返回中，拼接一个返回，拼接一个错误的币种，尝试看能否检测出来
        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $outboundOrder->id,
                    'currency' => Warehouse::CURRENCY_USD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和用户面板记录币种不一致/');

        // 接下来修改订单币种类型，检测和仓库的错误问题
        $outboundOrder->currency = Warehouse::CURRENCY_USD;
        $outboundOrder->save();
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和仓库币种不一致/');

        //包材币种检测
        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $outboundOrder->id,
                    'currency' => Warehouse::CURRENCY_USD,
                ]
            ]
        ]);
        $outboundOrder->currency = Warehouse::CURRENCY_CAD;
        $outboundOrder->save();
        $packingMaterials = factory(PackingMaterial::class)->create([
            'currency' => Warehouse::CURRENCY_USD
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $outboundOrder->id,
        ]);
        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $bulkOutboundOrderDelivery->id,
            'packing_material_id' => $packingMaterials->id,
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和仓库币种不一致/');

        $newOutboundOrder = factory(BulkOutboundOrder::class)->create();
        $bulkOutboundOrderDelivery->order_id = $newOutboundOrder->id;
        $bulkOutboundOrderDelivery->save();

        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $outboundOrder->id,
                    'currency' => Warehouse::CURRENCY_CAD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/今日无事/');
    }

    /**
     * @group test-check-currency-consistence-ok
     * @test
     * @return void
     */
    public function testOutboundOrder(): void
    {
        /**
         * 分为3步，
         * 1. 构建仓库, 币种随便设置一个
         * 2. 构建小包出库单， 状态设置为finished，修改时间设为最近3小时
         * 3. 模拟用户面板数据
         * 4. 进行检测
         */
        $date = Carbon::now()->setTime(23, 50, 0)->format('Y-m-d H:i:s');

        $warehouse = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $outboundOrder = factory(OutboundOrder::class)->create([
            'state' => OutboundOrder::STATE_FINISHED,
            'updated_at' => Carbon::now()->addHours(-3),
            'warehouse_id' => $warehouse->id,
        ]);
        // 修改状态
        $outboundOrder->state = OutboundOrder::STATE_FINISHED;
        $outboundOrder->price_table = [
            'items' => [],
            'sum' => 100,
        ];
        $outboundOrder->save();

        $outboundOrderAddress = factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
            'postal_code' => '60632',
        ]);

        // 进行个检测
        $this->setUserPanelMock([
            'data' => []
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        // 此种形式下，应该是报错  “扣费了但是用户面板没有记录”
        $this->expectOutputRegex('/扣费了但是用户面板没有记录/');

        // 在用户面板返回中，拼接一个返回，拼接一个错误的币种，尝试看能否检测出来
        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $outboundOrder->id,
                    'currency' => Warehouse::CURRENCY_USD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和用户面板记录币种不一致/');

        // 接下来修改订单币种类型，检测和仓库的错误问题
        $outboundOrder->currency = Warehouse::CURRENCY_USD;
        $outboundOrder->save();
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和仓库币种不一致/');

        //包材币种检测
        $packingMaterials = factory(PackingMaterial::class)->create([
            'currency' => Warehouse::CURRENCY_USD
        ]);
        $outboundOrder->currency = Warehouse::CURRENCY_CAD;
        $outboundOrder->package_id = $packingMaterials->id;
        $outboundOrder->save();
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/订单币种和包材币种不一致/');

        $outboundOrder->currency = Warehouse::CURRENCY_CAD;
        $outboundOrder->package_id = 0;
        $outboundOrder->save();
        $this->setUserPanelMock([
            'data' => [
                [
                    'identifier' => $outboundOrder->id,
                    'currency' => Warehouse::CURRENCY_CAD,
                ]
            ]
        ]);
        $this->artisan("sys:check-currency-consistence --symbol='{$date}'");
        $this->expectOutputRegex('/今日无事/');
    }

    private function setUserPanelMock($arrData)
    {
        $arrData['code'] = 200;

        $this->mock('user_panel', function ($mock) use ($arrData) {
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getInvoicesForTransfer')->withAnyArgs()->andReturn($arrData);
            $mock->shouldReceive('postInvoicesListsForTransfer')->withAnyArgs()->andReturn($arrData);
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'chinese_name' => '换标费',
                ],
                [
                    'key' => 'CHARGE_NAME_CATEGORY',
                    'chinese_name' => '品类费',
                ],
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试渠道费用',
                ],
                [
                    'key' => 'CHARGE_NAME_SIGCON',
                    'chinese_name' => '测试SIGCON费用',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => '测试处理费用',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => '测试包材费用',
                ],
                [
                    'key' => 'CHARGE_NAME_SERVICE',
                    'chinese_name' => '测试服务费用',
                ],
                [
                    'key' => 'CHARGE_NAME_FUEL',
                    'chinese_name' => '测试燃油费用',
                ],
                [
                    'key' => 'CHARGE_NAME_ADDRESS_REMOTE',
                    'chinese_name' => '测试便宜地区附加费用',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => '超长附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => '超重附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => '超大件附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => '旺季附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_CALSUR',
                    'chinese_name' => '加州地区附加费',
                ]
            ]);
        });
    }
}
