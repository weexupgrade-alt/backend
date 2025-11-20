<?php

namespace Tests\old\Unit\Services\Charge\Manager;

use App\Commodity;
use App\Helper;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\PackingMaterial;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Business\Charge\ChargeItemWithReduce;
use App\Services\Business\Charge\Manager\BulkOutboundOrderManager;
use App\Services\Business\Charge\Manager\ChargeManager;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class BulkOutboundOrderManagerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $this->user = User::find(80000);
    }

    /**
     * 获取测试数据
     */
    public function getChargeTestData($name)
    {
        $filePath = 'tests/old/files/ChargeManager/BulkOutboundOrder.csv';
        $data = Helper::readCsv($filePath);
        return collect($data)->where('name', $name)->toArray();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取包材费
     */
    public function testGetPackingCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_PACKING') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
            $order->shouldReceive('getPackageChargeDiscount')->andReturn($item['discount']); // 获取折扣
            $material->charge = $item['packing_material_charge'];
            $box->packingMaterial = $material;
            // 累加每个 delivery 里每个 boxes 的 packingMaterial 的 charge + tray_count * 单个
            $order->boxes = array_fill(0, $item['boxes_count'], $box);
            $order->meta = ['tray_count' => $item['tray_count']];
            $order->user = $this->user;
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getPackingCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取渠道运费
     */
    public function testGetShippingCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_SHIPPING') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
            $order->shouldReceive('getShippingChargeDiscount')->andReturn($item['discount']); // 获取折扣
            // 累加每个 delivery 里每个 box 的 base_shipping_charge
            $box->base_shipping_charge = $item['base_shipping_charge'];
            $order->boxes = array_fill(0, $item['boxes_count'], $box);
            $order->user = $this->user;
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getShippingCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取换标费
     */
    public function testGetChangeBarcodeCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_CHANGE_BARCODE') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $orderItem = Mockery::mock(OrderItem::class)->makePartial();
            $barcode = Mockery::mock(OutboundOrderDeliveryItemNewBarcode::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
            $order->shouldReceive('getChangeBarcodeChargeDiscount')->andReturn($item['discount']); // 获取折扣
            // 累加每个 delivery 里每个 items 的 new_barcodes 的 count
            $barcode->count = 1;
            $orderItem->newBarcodes = array_fill(0, $item['new_barcodes_count'], $barcode);
            $order->items = array_fill(0, $item['items_count'], $orderItem);
            $order->user = $this->user;
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getChangeBarcodeCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取品类费
     */
    public function testGetCategoryCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_CATEGORY') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $boxItem = Mockery::mock(OutboundOrderDeliveryBoxItem::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
            // 品类数小于gateCount (2) 不计费 ,累加每个 delivery 里每个 box 的 items 的 count
            $box->items = collect(array_fill(0, $item['box_item_count'], $boxItem));
            $order->boxes = array_fill(0, $item['boxes_count'], $box);
            $order->user = $this->user;
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getCategoryCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试附加费 - 超长附加费
     */
    public function testGetOverLongPrice()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_OVER_LONG') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $boxItem = Mockery::mock(OutboundOrderDeliveryBoxItem::class)->makePartial();
            $commodity = Mockery::mock(Commodity::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();

            $order->order_type = OutboundOrder::TYPE_TRANSFER;
            $order->user = $this->user;
            $order->user_id = $this->user->id;
            $order->is_transport = $item['is_transport'];
            $order->currency = $item['currency'];
            $order->shipping_channel_key = $item['shipping_channel_key'];

            $commodity->length = $item['length'];
            $commodity->width = $item['width'];
            $commodity->height = $item['height'];
            $boxItem->commodity = $commodity;

            $address->postal_code = $item['postal_code'];
            $address->country = 'US';

            $order->custom_channel = $item['is_custom'];
            $order->shipping_channel_key = $item['shipping_channel_key'];
            $order->shipTo = $address;
            $orderRelation = Mockery::mock('Illuminate\Database\Eloquent\Relations\BelongsTo');
            $box->shouldReceive('order')->andReturn($orderRelation);
            $orderRelation->shouldReceive('withTrashed')->andReturnSelf();
            $orderRelation->shouldReceive('first')->andReturn($order);

            $order->boxes = array_fill(0, $item['boxes_count'], $box);

            $box->shouldReceive('calculateBoxTotalWeight')->andReturn($item['weight']);
            if ($item['packing_material_charge'] > 0) {
                // 包材的长宽高
                $material->length = $item['length'];
                $material->width = $item['width'];
                $material->height = $item['height'];
                $box->packingMaterial = $material;
            }
            $box->items = collect(array_fill(0, $item['box_item_count'], $boxItem));

            $manager->chargeable = $order;
            $charge = $manager->getOverLongPrice();
            if (is_null($charge)) {
                $this->assertEquals(0, $item['charge_base'], "测试数据:" . json_encode($item));
            } else {
                $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
            }
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试附加费 - 超重附加费
     */
    public function testGetOverWeightPrice()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_OVER_WEIGHT') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $boxItem = Mockery::mock(OutboundOrderDeliveryBoxItem::class)->makePartial();
            $commodity = Mockery::mock(Commodity::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();

            $order->order_type = OutboundOrder::TYPE_TRANSFER;
            $order->user = $this->user;
            $order->user_id = $this->user->id;
            $order->is_transport = $item['is_transport'];
            $order->currency = $item['currency'];
            $order->shipping_channel_key = $item['shipping_channel_key'];

            $commodity->length = $item['length'];
            $commodity->width = $item['width'];
            $commodity->height = $item['height'];
            $boxItem->commodity = $commodity;

            $address->postal_code = $item['postal_code'];
            $address->country = 'US';

            $order->custom_channel = $item['is_custom'];
            $order->shipping_channel_key = $item['shipping_channel_key'];
            $order->shipTo = $address;
            $orderRelation = Mockery::mock('Illuminate\Database\Eloquent\Relations\BelongsTo');
            $box->shouldReceive('order')->andReturn($orderRelation);
            $orderRelation->shouldReceive('withTrashed')->andReturnSelf();
            $orderRelation->shouldReceive('first')->andReturn($order);
            $order->boxes = array_fill(0, $item['boxes_count'], $box);

            $box->shouldReceive('calculateBoxTotalWeight')->andReturn($item['weight']);
            if ($item['packing_material_charge'] > 0) {
                // 包材的长宽高
                $material->length = $item['length'];
                $material->width = $item['width'];
                $material->height = $item['height'];
                $box->packingMaterial = $material;
            }
            $box->items = collect(array_fill(0, $item['box_item_count'], $boxItem));

            $manager->chargeable = $order;
            $charge = $manager->getOverWeightPrice();
            if (is_null($charge)) {
                $this->assertEquals(0, $item['charge_base'], "测试数据:" . json_encode($item));
            } else {
                $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
            }
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试附加费 - 超大附加费
     */
    public function testGetOverLargePrice()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_OVER_LARGE') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $boxItem = Mockery::mock(OutboundOrderDeliveryBoxItem::class)->makePartial();
            $commodity = Mockery::mock(Commodity::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();

            $order->order_type = OutboundOrder::TYPE_TRANSFER;
            $order->user = $this->user;
            $order->user_id = $this->user->id;
            $order->is_transport = $item['is_transport'];
            $order->currency = $item['currency'];
            $order->shipping_channel_key = $item['shipping_channel_key'];

            $commodity->length = $item['length'];
            $commodity->width = $item['width'];
            $commodity->height = $item['height'];
            $boxItem->commodity = $commodity;

            $address->postal_code = $item['postal_code'];
            $address->country = 'US';

            $order->custom_channel = $item['is_custom'];
            $order->shipping_channel_key = $item['shipping_channel_key'];
            $order->shipTo = $address;
            $orderRelation = Mockery::mock('Illuminate\Database\Eloquent\Relations\BelongsTo');
            $box->shouldReceive('order')->andReturn($orderRelation);
            $orderRelation->shouldReceive('withTrashed')->andReturnSelf();
            $orderRelation->shouldReceive('first')->andReturn($order);
            $order->boxes = array_fill(0, $item['boxes_count'], $box);

            $box->shouldReceive('calculateBoxTotalWeight')->andReturn($item['weight']);
            if ($item['packing_material_charge'] > 0) {
                // 包材的长宽高
                $material->length = $item['length'];
                $material->width = $item['width'];
                $material->height = $item['height'];
                $box->packingMaterial = $material;
            }
            $box->items = collect(array_fill(0, $item['box_item_count'], $boxItem));

            $manager->chargeable = $order;
            $charge = $manager->getOverLargePrice();
            if (is_null($charge)) {
                $this->assertEquals(0, $item['charge_base'], "测试数据:" . json_encode($item));
            } else {
                $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
            }
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试附加费 - 偏远地区附加费
     */
    public function testGetRemotePrice()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_ADDRESS_REMOTE') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $address->postal_code = $item['postal_code'];
            $order->order_type = OutboundOrder::TYPE_TRANSFER;
            $order->user = $this->user;
            $order->warehouse_id = 1;
            $order->currency = $item['currency'];
            $order->custom_channel = boolval($item['is_custom']);
            $order->shipping_channel_key = $item['shipping_channel_key'];
            $order->shipTo = $address;
            $orderRelation = Mockery::mock('Illuminate\Database\Eloquent\Relations\BelongsTo');
            $box->shouldReceive('order')->andReturn($orderRelation);
            $orderRelation->shouldReceive('withTrashed')->andReturnSelf();
            $orderRelation->shouldReceive('first')->andReturn($order);
            $order->boxes = array_fill(0, $item['boxes_count'], $box);
            $manager->chargeable = $order;
            $charge = $manager->getRemotePrice();
            if ($item['charge_base'] == 0) {
                $this->assertNull($charge, "测试数据:" . json_encode($item));
            } else {
                $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
            }
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试旺季附加费
     */
    public function testGetBusySeasonCharge()
    {
        $testList = [
            ['charge_base' => 0,'currency' => 'USD','shipping_channel' => 'FedEx_GRD','over_long_count' => 1,'over_weight_count' => 1,'over_large_count' => 0 ,'date_time' => ''],
            ['charge_base' => 0,'currency' => 'USD','shipping_channel' => 'FedEx_GRD','over_long_count' => 0,'over_weight_count' => 0,'over_large_count' => 1,'date_time' => ''],
            ['charge_base' => 12,'currency' => 'USD','shipping_channel' => 'FedEx_GRD_LARGE','over_long_count' => 1,'over_weight_count' => 1,'over_large_count' => 0,'date_time' => '2025-09-29'],
            ['charge_base' => 65,'currency' => 'USD','shipping_channel' => 'FedEx_GRD_LARGE','over_long_count' => 0,'over_weight_count' => 0,'over_large_count' => 1,'date_time' => '2025-09-29'],
            ['charge_base' => 24,'currency' => 'USD','shipping_channel' => 'UPS_GRD','over_long_count' => 1,'over_weight_count' => 1,'over_large_count' => 0,'date_time' => ''],
            ['charge_base' => 130,'currency' => 'USD','shipping_channel' => 'UPS_GRD','over_long_count' => 0,'over_weight_count' => 0,'over_large_count' => 1,'date_time' => ''],
            ['charge_base' => 308,'currency' => 'USD','shipping_channel' => 'UPS_GRD','over_long_count' => 2,'over_weight_count' => 2,'over_large_count' => 2,'date_time' => ''],
        ];

        foreach ($testList as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $order->order_type = 'transfer';
            if(!empty($item['date_time'])){
                Carbon::setTestNow($item['date_time']);
            }
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
            $overLongItem = new ChargeItemWithReduce(ChargeManager::getChargeName('CHARGE_NAME_OVER_LONG'), 0);
            $overWeightItem = new ChargeItemWithReduce(ChargeManager::getChargeName('CHARGE_NAME_OVER_WEIGHT'), 0);
            $overLargeItem = new ChargeItemWithReduce(ChargeManager::getChargeName('CHARGE_NAME_OVER_LARGE'), 0);
            $maxCount = max($item['over_long_count'], $item['over_weight_count'], $item['over_large_count']);
            for ($i = 0; $i < $maxCount; $i++) {
                if ($i < $item['over_long_count']) {
                    // 模拟加入超长附加费
                    $overLongItem->appendSub(new ChargeItem(ChargeManager::getChargeName('CHARGE_NAME_OVER_LONG'), 1));
                }
                if ($i < $item['over_weight_count']) {
                    // 模拟加入超重附加费
                    $overWeightItem->appendSub(new ChargeItem(ChargeManager::getChargeName('CHARGE_NAME_OVER_WEIGHT'), 1));
                }
                if ($i < $item['over_large_count']) {
                    // 模拟加入超大附加费
                    $overLargeItem->appendSub(new ChargeItem(ChargeManager::getChargeName('CHARGE_NAME_OVER_LARGE'), 1));
                }
            }
            $manager->shouldReceive('getOverLongPrice')->andReturn($overLongItem);
            $manager->shouldReceive('getOverWeightPrice')->andReturn($overWeightItem);
            $manager->shouldReceive('getOverLargePrice')->andReturn($overLargeItem);
            $order->shipping_channel_key = $item['shipping_channel'];
            $order->custom_channel = false;
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $busyCharge = $manager->getBusySeasonCharge();
            if($item['charge_base'] == 0){
                $this->assertNull($busyCharge);
            }else{
                $this->assertEquals($item['charge_base'], $busyCharge->price(), "测试数据:" . json_encode($item));
            }
            // 还原当前时间
            Carbon::setTestNow();
        }
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试旺季附加费
     */
    public function testGetBusySeasonChargeWeightStage()
    {
        $testList = [
            ['charge_base' => 0.62,'currency' => 'USD','shipping_channel' => 'DHL_EC_EXP','boxes_count' => 1,'box_items_count'=>1,'postal_code'=> '600','length' => 30,'width'=>20,'height'=>10,'weight'=>10,'date_time' => '2025-10-01'],
            ['charge_base' => 0.77,'currency' => 'USD','shipping_channel' => 'DHL_EC_MAX','boxes_count' => 1,'box_items_count'=>1,'postal_code'=> '600','length' => 30,'width'=>20,'height'=>10,'weight'=>1350,'date_time' => '2025-10-01'],
            ['charge_base' => 1.07,'currency' => 'USD','shipping_channel' => 'DHL_EC_EXP_PLUS','boxes_count' => 1,'box_items_count'=>1,'postal_code'=> '006','length' => 30,'width'=>20,'height'=>10,'weight'=>1350,'date_time' => '2025-10-01'],
            ['charge_base' => 0.45,'currency' => 'USD','shipping_channel' => 'ZIPTO_EXP','boxes_count' => 1,'box_items_count'=>1,'postal_code'=> '600','length' => 30,'width'=>20,'height'=>10,'weight'=>10,'date_time' => '2025-10-05'],
            ['charge_base' => 0.55,'currency' => 'USD','shipping_channel' => 'ZIPTO_EXP_PLUS','boxes_count' => 1,'box_items_count'=>1,'postal_code'=> '600','length' => 30,'width'=>20,'height'=>10,'weight'=>1350,'date_time' => '2025-10-05'],
        ];

        foreach ($testList as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $order->order_type = 'transfer';
            if(!empty($item['date_time'])){
                Carbon::setTestNow($item['date_time']);
            }
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $boxItem = Mockery::mock(OutboundOrderDeliveryBoxItem::class)->makePartial();
            $commodity = Mockery::mock(Commodity::class)->makePartial();

            $address->postal_code = $item['postal_code'];
            $address->country = 'US';

            $order->shipping_channel_key = $item['shipping_channel'];
            $order->custom_channel = false;
            $order->currency = $item['currency'];
            $order->shipTo = $address;

            $commodity->length = $item['length'];
            $commodity->width = $item['width'];
            $commodity->height = $item['height'];
            $boxItem->commodity = $commodity;

            $box->shouldReceive('order->withTrashed->first')->andReturn($order);
            $box->shouldReceive('calculateBoxTotalWeight')->andReturn($item['weight']);
            $box->items = collect(array_fill(0, $item['box_items_count'], $boxItem));

            $order->boxes = array_fill(0, $item['boxes_count'], $box);
            $manager->chargeable = $order;
            $busyCharge = $manager->getBusySeasonCharge();
            $this->assertEquals($item['charge_base'], $busyCharge->price(), "测试数据:" . json_encode($item));
            // 还原当前时间
            Carbon::setTestNow();
        }
    }
}
// @codingStandardsIgnoreEnd
