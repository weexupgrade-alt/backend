<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Helper;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\OrderAddress;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\OutboundOrderDeliveryItem;
use App\PackingMaterial;
use App\Services\Charge\ChargeItem;
use App\Services\Charge\ChargeItemWithReduce;
use App\Services\Charge\Manager\BulkOutboundOrderManager;
use App\Services\Charge\Manager\ChargeManager;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery;
use Tests\FeatureTestCase;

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
        $filePath = 'tests/files/ChargeManager/BulkOutboundOrder.csv';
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
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $delivery = Mockery::mock(OutboundOrderDelivery::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
            $order->shouldReceive('getPackageChargeDiscount')->andReturn($item['discount']); // 获取折扣
            $material->charge = $item['packing_material_charge'];
            $box->packingMaterial = $material;
            // 累加每个 delivery 里每个 boxes 的 packingMaterial 的 charge + tray_count * 单个
            $delivery->boxes = array_fill(0, $item['boxes_count'], $box);
            $order->deliveries = array_fill(0, $item['deliveries_count'], $delivery);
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
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $delivery = Mockery::mock(OutboundOrderDelivery::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
            $order->shouldReceive('getShippingChargeDiscount')->andReturn($item['discount']); // 获取折扣
            // 累加每个 delivery 里每个 box 的 base_shipping_charge
            $box->base_shipping_charge = $item['base_shipping_charge'];
            $delivery->boxes = array_fill(0, $item['boxes_count'], $box);
            $order->deliveries = array_fill(0, $item['deliveries_count'], $delivery);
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
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $delivery = Mockery::mock(OutboundOrderDelivery::class)->makePartial();
            $deliveryItem = Mockery::mock(OutboundOrderDeliveryItem::class)->makePartial();
            $barcode = Mockery::mock(OutboundOrderDeliveryItemNewBarcode::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
            $order->shouldReceive('getChangeBarcodeChargeDiscount')->andReturn($item['discount']); // 获取折扣
            // 累加每个 delivery 里每个 items 的 new_barcodes 的 count
            $barcode->count = 1;
            $deliveryItem->newBarcodes = array_fill(0, $item['new_barcodes_count'], $barcode);
            $delivery->items = array_fill(0, $item['items_count'], $deliveryItem);
            $order->deliveries = array_fill(0, $item['deliveries_count'], $delivery);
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
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $delivery = Mockery::mock(OutboundOrderDelivery::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $boxItem = Mockery::mock(OutboundOrderDeliveryBoxItem::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
            // 品类数小于gateCount (2) 不计费 ,累加每个 delivery 里每个 box 的 items 的 count
            $box->items = collect(array_fill(0, $item['box_item_count'], $boxItem));
            $delivery->boxes = array_fill(0, $item['boxes_count'], $box);
            $order->deliveries = array_fill(0, $item['deliveries_count'], $delivery);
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
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $delivery = Mockery::mock(OutboundOrderDelivery::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $boxItem = Mockery::mock(OutboundOrderDeliveryBoxItem::class)->makePartial();
            $commodity = Mockery::mock(Commodity::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();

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

            $delivery->current_order = $order;
            $delivery->custom_channel = $item['is_custom'];
            $delivery->shipping_channel_key = $item['shipping_channel_key'];
            $delivery->shipTo = $address;
            $delivery->boxes = array_fill(0, $item['boxes_count'], $box);
            $order->deliveries = array_fill(0, $item['deliveries_count'], $delivery);

            $box->shouldReceive('calculateBoxTotalWeight')->andReturn($item['weight']);
            if ($item['packing_material_charge'] > 0) {
                // 包材的长宽高
                $material->length = $item['length'];
                $material->width = $item['width'];
                $material->height = $item['height'];
                $box->packingMaterial = $material;
            }
            $box->current_order = $order;
            $box->current_delivery = $delivery;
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
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $delivery = Mockery::mock(OutboundOrderDelivery::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $boxItem = Mockery::mock(OutboundOrderDeliveryBoxItem::class)->makePartial();
            $commodity = Mockery::mock(Commodity::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();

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

            $delivery->current_order = $order;
            $delivery->custom_channel = $item['is_custom'];
            $delivery->shipping_channel_key = $item['shipping_channel_key'];
            $delivery->shipTo = $address;
            $delivery->boxes = array_fill(0, $item['boxes_count'], $box);
            $order->deliveries = array_fill(0, $item['deliveries_count'], $delivery);

            $box->shouldReceive('calculateBoxTotalWeight')->andReturn($item['weight']);
            if ($item['packing_material_charge'] > 0) {
                // 包材的长宽高
                $material->length = $item['length'];
                $material->width = $item['width'];
                $material->height = $item['height'];
                $box->packingMaterial = $material;
            }
            $box->current_order = $order;
            $box->current_delivery = $delivery;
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
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $delivery = Mockery::mock(OutboundOrderDelivery::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $boxItem = Mockery::mock(OutboundOrderDeliveryBoxItem::class)->makePartial();
            $commodity = Mockery::mock(Commodity::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();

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

            $delivery->current_order = $order;
            $delivery->custom_channel = $item['is_custom'];
            $delivery->shipping_channel_key = $item['shipping_channel_key'];
            $delivery->shipTo = $address;
            $delivery->boxes = array_fill(0, $item['boxes_count'], $box);
            $order->deliveries = array_fill(0, $item['deliveries_count'], $delivery);

            $box->shouldReceive('calculateBoxTotalWeight')->andReturn($item['weight']);
            if ($item['packing_material_charge'] > 0) {
                // 包材的长宽高
                $material->length = $item['length'];
                $material->width = $item['width'];
                $material->height = $item['height'];
                $box->packingMaterial = $material;
            }
            $box->current_delivery = $delivery;
            $box->current_order = $order;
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
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
            $delivery = Mockery::mock(OutboundOrderDelivery::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $address->postal_code = $item['postal_code'];
            $order->user = $this->user;
            $order->warehouse_id = 1;
            $order->currency = $item['currency'];
            $delivery->custom_channel = boolval($item['is_custom']);
            $delivery->shipping_channel_key = $item['shipping_channel_key'];
            $delivery->current_order = $order;
            $delivery->shipTo = $address;
            $box->current_delivery = $delivery;
            $box->current_order = $order;
            $delivery->boxes = array_fill(0, $item['boxes_count'], $box);
            $order->deliveries = array_fill(0, $item['deliveries_count'], $delivery);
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
        // 旺季用这个
        // $testList = [
        //     ['charge_base' => 23.6,'currency' => 'USD','shipping_channel' => 'FedEx_GRD','over_long_count' => 1,'over_weight_count' => 1,'over_large_count' => 0],
        //     ['charge_base' => 118,'currency' => 'USD','shipping_channel' => 'FedEx_GRD','over_long_count' => 0,'over_weight_count' => 0,'over_large_count' => 1],
        //     ['charge_base' => 11.8,'currency' => 'USD','shipping_channel' => 'FedEx_GRD_LARGE','over_long_count' => 1,'over_weight_count' => 1,'over_large_count' => 0],
        //     ['charge_base' => 59,'currency' => 'USD','shipping_channel' => 'FedEx_GRD_LARGE','over_long_count' => 0,'over_weight_count' => 0,'over_large_count' => 1],
        //     ['charge_base' => 23.48,'currency' => 'USD','shipping_channel' => 'UPS_GRD','over_long_count' => 1,'over_weight_count' => 1,'over_large_count' => 0],
        //     ['charge_base' => 117,'currency' => 'USD','shipping_channel' => 'UPS_GRD','over_long_count' => 0,'over_weight_count' => 0,'over_large_count' => 1],
        //     ['charge_base' => 280.96,'currency' => 'USD','shipping_channel' => 'UPS_GRD','over_long_count' => 2,'over_weight_count' => 2,'over_large_count' => 2],
        // ];

        // 非旺季用这个
        $testList = [
            ['charge_base' => 18.3,'currency' => 'USD','shipping_channel' => 'FedEx_GRD','over_long_count' => 1,'over_weight_count' => 1,'over_large_count' => 0],
            ['charge_base' => 99.71,'currency' => 'USD','shipping_channel' => 'FedEx_GRD','over_long_count' => 0,'over_weight_count' => 0,'over_large_count' => 1],
            ['charge_base' => 9.2,'currency' => 'USD','shipping_channel' => 'FedEx_GRD_LARGE','over_long_count' => 1,'over_weight_count' => 1,'over_large_count' => 0],
            ['charge_base' => 50.0,'currency' => 'USD','shipping_channel' => 'FedEx_GRD_LARGE','over_long_count' => 0,'over_weight_count' => 0,'over_large_count' => 1],
            ['charge_base' => 18.3,'currency' => 'USD','shipping_channel' => 'UPS_GRD','over_long_count' => 1,'over_weight_count' => 1,'over_large_count' => 0],
            ['charge_base' => 100.0,'currency' => 'USD','shipping_channel' => 'UPS_GRD','over_long_count' => 0,'over_weight_count' => 0,'over_large_count' => 1],
            ['charge_base' => 236.6,'currency' => 'USD','shipping_channel' => 'UPS_GRD','over_long_count' => 2,'over_weight_count' => 2,'over_large_count' => 2],
        ];


        foreach ($testList as $item) {
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $order->order_type = 'transfer';

            $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
            $delivery = Mockery::mock(OutboundOrderDelivery::class)->makePartial();
            $manager->shouldReceive('isBusySeason')->andReturn(true);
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
            $delivery->shipping_channel_key = $item['shipping_channel'];
            $delivery->current_order = $order;
            $order->deliveries = [$delivery];
            $order->custom_channel = false;
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $busyCharge = $manager->getBusySeasonCharge();
            $this->assertEquals($item['charge_base'], $busyCharge->price(), "测试数据:" . json_encode($item));
        }
    }
}
