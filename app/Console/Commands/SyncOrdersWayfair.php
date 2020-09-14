<?php

namespace App\Console\Commands;

use App\Helper;
use App\User;
use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkOutboundOrderDeliveryBoxItem;
use Illuminate\Console\Command;
use Carbon\Carbon;
use App\Services\Sales\WayfairService;
use LogicException;

class SyncOrdersWayfair extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sync:orders-wayfair';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '从Wayfair同步并创建订单到至美通后台';

    private $orders = [];

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        Helper::WriteLog('zipto_sales', '[Wayfair] Sync Orders Service Start...');

        $users = [
            '81909' => [
                'client_id' => 't4exJvVaWCss1lJyRQF-vQ',
                'client_secret' => 'EHFrCiuIWR4pVk7OQusrVZwfBClCHC2xjtgj343Dr5PFtdttVNr8gZcDPFes8G9Ai8v3OoF2LnBRjxeXz4yQoA',
            ],
        ];

        foreach ($users as $userId => $accessData) {
            $service = new WayfairService($accessData['client_id'], $accessData['client_secret']);

            $res = $service->getOrders();

            if (!$res || !isset($res['data']['getDropshipPurchaseOrders'])) {
                break;
            }

            $orders = $res['data']['getDropshipPurchaseOrders'];

            foreach ($orders as $val) {
                try {
                    $bulkOrder = BulkOutboundOrder::where('sales_name', User::SALES_WAYFAIR)
                        ->where('sales_order_id', $val['poNumber'])
                        ->where('user_id', $userId)
                        ->first();

                    // 是否已经存在order
                    if ($bulkOrder) {
                        if ($bulkOrder->state == BulkOutboundOrder::STATE_DRAFT) {
                            Helper::WriteLog('zipto_sales', $val['poNumber'] . " confirm...");
                            $bulkOrder->runEvent('confirm_order');
                        }
                        continue;
                    }

                    $shippingChannelKey = $val['shippingInfo']['carrierCode'];

                    if ($shippingChannelKey == 'FDEG') {
                        $shippingChannelKey = BulkOutboundOrderDelivery::TYPE_SHIPPING_CHANNEL_FEDEX;
                    } else {
                        throw new LogicException($val['poNumber'] . " unknown shipping carrier code...");
                    }

                    // $accept = $service->acceptOrder($val['poNumber'], $val['shippingInfo']['shipSpeed']);
                    $accept = $service->acceptOrder($val['poNumber'], 'GROUND');
                    if (!isset($accept['data']['purchaseOrders']['accept']['id'])) {
                        throw new LogicException($val['poNumber'] . " accept failed..." . json_encode($accept));
                    }

                    $labelInfo = $service->getLabel($val['poNumber']);
                    if (!isset($labelInfo['labelUrl']) || !isset($labelInfo['data']['labelGenerationEvents'][0]['generatedShippingLabels'][0]['trackingNumber'])) {
                        throw new LogicException($val['poNumber'] . " get label failed..." . json_encode($labelInfo));
                    }

                    $labelUrl = $labelInfo['labelUrl'];
                    $trackingNumber = $labelInfo['data']['labelGenerationEvents'][0]['generatedShippingLabels'][0]['trackingNumber'];

                    // 判断sku是否存在
                    $orderItems = $val['products'];
                    $items = [];
                    $uniqSKUs = [];
                    foreach ($orderItems as $item) {
                        $uniqSKUs[] = $item['partNumber'];

                        $commodity = BulkCommodity::where('SKU', $item['partNumber'])
                            ->where('user_id', $userId)
                            ->first();

                        if (!$commodity) {
                            $commodity = BulkCommodity::where('platformSKU', 'like', '%' . $item['partNumber'] . '%')
                                ->where('user_id', $userId)
                                ->first();
                        }

                        if ($commodity) {
                            if (!isset($items[$commodity->id])) {
                                $items[$commodity->id] = ['count' => 0];
                            }
                            $items[$commodity->id]['commodity_id'] = $commodity->id;
                            $items[$commodity->id]['count'] += $item->quantity;
                        }
                    }

                    // 如果订单不存在并且订单内的sku与系统完全匹配则开始创建订单
                    $uniqSKUCount = count(array_unique($uniqSKUs));
                    $itemsCount = count($items);
                    if ($itemsCount != $uniqSKUCount || $itemsCount == 0 || $uniqSKUCount == 0) {
                        throw new LogicException($val['poNumber'] . "Wayfair items count " . $uniqSKUCount . " Not equal to Zipto items count" . count($items));
                    }

                    $order = new BulkOutboundOrder();
                    $order->user_id = \Auth::user()->id;
                    $order->type = BulkOutboundOrder::TYPE_WAYFAIR;
                    $order->sales_name = User::SALES_WAYFAIR;
                    $order->sales_order_id = $val['poNumber'];
                    $order->save();

                    if (empty($val['shipTo']['postalCode']) || empty($val['shipTo']['country'])) {
                        throw new LogicException($val['poNumber'] . "Wayfair postal_code or country is null.");
                    }

                    // 发货信息
                    $delivery = new BulkOutboundOrderDelivery();
                    $order->deliveries()->save($delivery);

                    // TODO 20200907 假设只有一个箱子
                    // 每个货物的数量都必须大于0
                    $itemsCount = collect($items)->every(function ($value, $key) {
                        return is_numeric($value['count']) && $value['count'] > 0;
                    });

                    if (count($items) == 0 || !$itemsCount) {
                        continue;
                    }

                    // 发货信息中包含的货物
                    foreach ($items as $item) {
                        $deliveryItem = new BulkOutboundOrderDeliveryItem([
                            'commodity_id' => $item['id'],
                            'count' => $item['count']
                        ]);
                        $delivery->items()->save($deliveryItem);
                    }

                    // 发货信息分箱
                    $newBox = new BulkOutboundOrderDeliveryBox();
                    $newBox->type = 'box';
                    $newBox->tracking_no = $trackingNumber;
                    $newBox->label_image_url = $labelUrl;

                    $delivery->boxes()->save($newBox);

                    // 发货信息分箱包含的货物
                    foreach ($items as $item) {
                        $boxItem = new BulkOutboundOrderDeliveryBoxItem();
                        $boxItem->commodity_id = $item['id'];
                        $boxItem->count = $item['count'];
                        $newBox->items()->save($boxItem);
                    }
                } catch (\Exception $e) {
                    Helper::WriteLog('zipto_sales', "message:" . $val['poNumber'] . " " . $e->getMessage() . " " . json_encode($val));
                }
            }
        }

        Helper::WriteLog('zipto_sales', '[Wayfair] Sync Orders Service End...');
    }
}
