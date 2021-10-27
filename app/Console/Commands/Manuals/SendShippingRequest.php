<?php

namespace App\Console\Commands\Manuals;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\InventoryLog;
use App\OutboundOrder;
use App\Services\Sales\WalmartService;
use App\Services\Sales\WayfairService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use League\Csv\Reader;
use LogicException;

class SendShippingRequest extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'send:shipping-request {--p=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '手动发送请求到渠道';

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
        $warehouses = \App\Warehouse::all();
        $res = [];
        foreach ($warehouses as $warehouse) {
            $warehouseId = $warehouse->id;
            $orderIds = \App\OutboundOrder::select('outbound_orders.orderId', 'outbound_orders.id', 'outbound_orders.user_id', 'outbound_orders.shipping_channel_key')
                ->leftJoin('order_items', function ($join) {
                    $join->on('order_items.orderable_id', '=', 'outbound_orders.id')
                        ->where('orderable_type', '=', "App\OutboundOrder");
                })
                ->leftJoin('commodity_warehouses', function ($join) use ($warehouseId) {
                    $join->on('commodity_warehouses.commodity_id', '=', 'order_items.commodity_id')
                        ->where('commodity_warehouses.warehouse_id', $warehouseId);
                })
                ->leftJoin('warehouse_storage_rakes', function ($join) use ($warehouseId) {
                    $join->on('warehouse_storage_rakes.commodity_id', '=', 'order_items.commodity_id')
                        ->where('warehouse_storage_rakes.warehouse_id', $warehouseId);
                })
                ->leftJoin('warehouse_storage_stacks', function ($join) use ($warehouseId) {
                    $join->on('warehouse_storage_stacks.commodity_id', '=', 'order_items.commodity_id')
                        ->where('warehouse_storage_stacks.warehouse_id', $warehouseId);
                })
                ->whereIn('outbound_orders.state', [
                    OutboundOrder::STATE_WAITING_FOR_SORT,
                ])
                ->where('outbound_orders.created_at', '<', '2021-09-01 00:00:00')
                ->where('order_items.count', '>', \DB::raw('COALESCE(warehouse_storage_stacks.count, 0) + COALESCE(warehouse_storage_rakes.count, 0) - COALESCE(commodity_warehouses.sorting_count, 0)'))
                ->groupBy(['outbound_orders.id'])->pluck('id');
            $res[$warehouseId] = $orderIds;
        }
        foreach ($res as $warehouseId => $ids) {
            foreach ($ids as $id) {
                $order = \App\OutboundOrder::where('id', $id)->where('state', OutboundOrder::STATE_WAITING_FOR_SORT)->first();
                if (!$order) {
                    $this->line($warehouseId . ',' . $id . ',notfound');
                    continue;
                }
                try {
                    $order->delete();
                    $this->line($warehouseId . ',' . $order->id . ',' . $order->orderId . ',' . $order->created_at . ',deleted');
                } catch (\Exception $ex) {
                    $this->line($warehouseId . ',' . $order->id . ',' . $order->orderId . ',' . $order->created_at . ',' . $ex->getMessage());
                }
            }
        }
        exit();

        $commodities = \App\Commodity::orderBy('id', 'asc')->get();
        foreach ($commodities as $commodity) {
            $barcode = $commodity->barCode;
            $sku = $commodity->SKU;
            $userId = $commodity->user_id;
            $declareChineseName = $commodity->declareChineseName;
            $declareEnglishName = $commodity->declareEnglishName;

            $rack = $commodity->rackByWarehouse(1);
            $rackCount = $rack ? $rack->count : 0;
            $rackContainer = $rack->container_id ?? '无';
            $stack = $commodity->stackByWarehouse(1);
            $stackCount = $stack ? $stack->count : 0;
            $stackContainer = $stack->container_id ?? '无';

            $sortingCount = $commodity->sortingCountByWarehouse(1);

            $inStockCount = $rackCount + $stackCount;
            $needCount = \App\OrderItem::where('commodity_id', $commodity->id)
                ->whereHasMorph('orderable', [\App\OutboundOrder::class], function ($q) {
                    return $q->where('state', 'waiting_for_sort')->where('warehouse_id', 1);
                })
                ->sum('count');
            $outOfStockCount = $inStockCount - $needCount;
            if ($outOfStockCount < 0) {
                $outOfStockCount = -$outOfStockCount;
            }
            $outOfStockCount = 0;

            $res = [];
            $list = [$barcode, $sku, $userId, $declareChineseName, $declareEnglishName, $inStockCount, $sortingCount, $outOfStockCount, $rackCount, $rackContainer, $stackCount, $stackContainer];
            foreach ($list as $v) {
                $res[] = str_replace([" ", "　", "\t", "\n", "\r", ","], [" ", " ", " ", " ", " ", " "], $v);
            }
            $this->line(implode(",", $res));
        }

        exit();
        $orders = \App\BulkOutboundOrder::where('state', 'charging')->get();
        foreach ($orders as $order) {
            $this->line($order->orderId);
            $order->state = 'uncharged';
            $order->save();
        }
        exit();
        $order = \App\BulkOutboundOrder::find(429636);
        foreach ($order->deliveries as $deliveryIndex => $delivery) {
            try {
                $channel = $delivery->getShippingChannel();

                foreach ($delivery->boxes as $boxIndex => $box) {
                    if ($box->label_image_url) continue;

                    $channel = $channel ?: $delivery->getShippingChannel();
                    $boxIndex = $boxIndex ?: $box->id;

                    $adapter = new \App\BulkOutboundOrderDeliveryBoxShippingAdapter($box, $channel);
                    $api = $delivery->getChannelApi($channel, $adapter);

                    // 三方支付
                    if ($delivery->isBillThirdParty()) {
                        $api->setBillThirdPartyInApi($delivery->order->type);
                    }

                    try {
                        $result = $api->getLabel();
                    } catch (LogicException $exception) {
                        throw new LogicException(
                            '箱子' . ($boxIndex + 1) . '：' . $exception->getMessage()
                        );
                    }

                    $box->tracking_no = $result['trackingNumber'];
                    $box->label_image_url = $result['labelUrl'];

                    $box->meta = array_merge($box->meta ?? [], ['ups_label' => true]);

                    $box->save();
                }
            } catch (LogicException $exception) {
                throw new LogicException(__("exceptions.delivery-error", [
                    'deliveryIndex' => ($deliveryIndex + 1),
                    'message' => $exception->getMessage()
                ]));
            }
        }
        exit();
        $commodityIds = \App\Commodity::whereIn("id", \App\Commodity::all()->pluck("id"))->where(function ($query) {
            $query->whereHas("stacks", function ($q) {
                $q->where("count", ">", 0);
            })->orWhereHas("racks", function ($q) {
                $q->where("count", ">", 0);
            });
        })->get()->pluck("id");
        $commodities = \App\Commodity::whereNotIn("id", $commodityIds)->get()->pluck("id");
        $this->line(json_encode($commodities));

        exit();
        $users = \App\User::whereNotNull('discounts')->get();
        foreach ($users as $user) {
            $discounts = $user->discounts;
            if (isset($discounts["USPS_FC_PACKAGE"])) continue;
            foreach ($discounts as $key => $discount) {
                if (!$discount) continue;
                if (is_array($discount)) $discount = json_encode($discount);
                $this->line("{$user->id},{$key},{$discount}");
            }
        }
        exit();
        $storages = [
            ['8100500003', '2851', 1],
        ];
        foreach ($storages as $storage) {
            $barcode = $storage[0];
            $userId = substr($barcode, 0, 5);
            $warehouseId = $storage[2];

            $query = \App\Commodity::where('user_id', $userId);
            if ($barcode) {
                $query = $query->where('barCode', $barcode);
            }
            $commodity = $query->first();

            if (is_null($commodity)) {
                $this->error("{$userId},{$barcode},{$warehouseId} not found");
                continue;
            }

            try {
                $quantity = $commodity->totalCountByWarehouse($warehouseId);
                if ($quantity <= 0) continue;
                $this->line("Clear {$userId},{$barcode},{$warehouseId}...{$quantity}");
                $commodity->deduceCount($quantity, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $warehouseId, "MANUAL");
            } catch (\Exception $e) {
                $this->error("{$userId},{$barcode},{$warehouseId} not found");
                $this->error($e->getMessage());
            }
        }
        exit();

        \DB::transaction(function () {
            $order = \App\BulkOutboundOrder::where('orderId', 'B822962107200001')->first();

            if (!isset($order->priceTable['sum'])) {
                throw new LogicException('订单无法计算价格');
            }

            $order->saveStateTable();
            $order->savePriceTable();
            $order->state = \App\BulkOutboundOrder::STATE_FINISHED;
            $order->save();

            // 保存价目明细
            $chargeManager = $order->getChargeManager();
            $chargeManager->doCharge();

            \App\MessageHelper::createBulkOutboundOrderShippedMessage($order->user_id, $order->getOrderId());
        });

        exit();


        $orders = \App\BulkOutboundOrder::where('user_id', 82161)
            // ->where('type', 'wayfair')
            // ->where('warehouse_id', 2)
            ->where('created_at', '>=', '2021-08-16 00:00:00')
            ->where('created_at', '<', '2021-09-22 00:00:00')
            ->where('state', \App\BulkOutboundOrder::STATE_FINISHED)
            ->get();
        foreach ($orders as $key => $order) {
            if ($key == 0) {
                $this->line("ID,OrderID,UserID,Type,SKU,Tracking,State,CreatedAt,WarehouseID");
            }
            $this->line($order->id . ',' .
                $order->orderId . ',' .
                $order->user_id . ',' .
                $order->type . ',' .
                $order->skus() . ',' .
                $order->trackings() . ',' .
                $order->state . ',' .
                $order->created_at . ',' .
                $order->warehouse_id);
        }
        exit();

        $histories = \App\BulkStorageHistory::where('user_id', 81365)->whereNull('released_at')->get();
        foreach ($histories as $history) {
            $container = \App\BulkWarehouseStorage::find($history->container_id);
            if (!$container->user_id) {
                $history->update([
                    'released_at' => Carbon::now(),
                ]);
            }
        }
        exit();

        $statements = \App\UserStatement::where('created_at', '>=', '2021-06-28 11:30:34')
            ->where(function ($query) {
                return $query->where('remark', 'like', '%大宗订单B%')
                    ->orWhere('remark', 'like', '%仓库TX1 大宗储位仓租扣费%');
            })
            ->get();
        $this->line($statements->count());
        foreach ($statements as $statement) {
            if ($statement->order_id) {
                $first = \App\BulkOutboundOrder::withTrashed()->where('orderId', $statement->order_id)->first();
                if ($first->warehouse_id != 11) {
                    continue;
                }
            }
            $this->line($statement->statementId . ',' . $statement->user_id . ',' . $statement->remark . ',' . $statement->in . ',' . $statement->out . ',' . $statement->beforeAmount . ',' . $statement->afterAmount . ',' . $statement->created_at);
        }
        exit();

        $boxes = \App\BulkOutboundOrderDeliveryBox::where('label_image_url', 'like', 'http://cdn-assets.zipto.cn/')->get();
        foreach ($boxes as $box) {
            $list = explode('/label-of-pdfs/', $box->getAttributes()['label_image_url']);
            $url = 'label-of-pdfs/' . $list[1];
            $this->line($url);
            $box->label_image_url = $url;
            $box->save();
        }

        exit();
        $client = new \GuzzleHttp\Client([
            'verify' => false,
        ]);
        $url = 'https://cdn-assets.iannil.net/label-of-images/2021/08/label-image-of-6035-O818082108190004?x-oss-process=image/rotate,90/resize,w_1200,limit_0/crop,w_1200,h_1800/watermark,image_d2F0ZXJtYXJrL2E4ZWFlMDhlMzI5MGE2N2M2ZDk5YzYzNTRkNzc1MTQzLTQwLnBuZw==,g_sw';
        $response = $client->get($url);

        file_put_contents(storage_path('test202108190001.png'), $response->getBody()->getContents());

        exit();

        $orders = \App\OutboundOrder::query()
            // ->where('created_at', '>=', '2021-05-10 00:00:00')
            // ->where('created_at', '<', '2021-05-25 00:00:00')
            ->where('user_id', 82275)
            ->where('warehouse_id', 2)
            // ->where('shipping_channel_key', 'FedEx')
            ->orderBy('id', 'desc')
            ->get();
        foreach ($orders as $order) {
            $this->line(
                $order->id . ',' . ''
                // $order->orderId . ',' .
                // $order->ref_no . ',' .
                // $order->shipping_channel_key . ',' .
                // $order->tracking_no . ',' .
                // $order->user_id . ',' .
                // // $order->actual_weight . ',' .
                // // $order->actual_length . ',' .
                // // $order->actual_width . ',' .
                // // $order->actual_height . ',' .
                // $order->weight . ',' .
                // $order->length . ',' .
                // $order->width . ',' .
                // $order->height . ',' .
                // $order->shipTo->country . ',' .
                // $order->shipTo->state . ',' .
                // $order->shipTo->city . ',' .
                // ($order->shipTo->street1 . " " . $order->shipTo->street2) . ',' .
                // $order->shipTo->postal_code . ',' .
                // $order->shipTo->contact_name . ',' .
                // $order->shipTo->phone . ',' .
                // // $order->getShippingPrice() . ',' .
                // $order->humanState() . ',' .
                // $order->created_at . ',' .
                // $order->scan_order_at . ',' .
                // $this->getArrivedShippingTime($order) . ',' .
                // $this->getDeliveredTime($order) . ',' .
                // $this->getCommodityNames($order) . ',' .
                // $order->warehouse_id
            );
        }
        exit();

        $orders = \App\BulkOutboundOrder::whereIn('type', [\App\BulkOutboundOrder::TYPE_WAYFAIR, \App\BulkOutboundOrder::TYPE_HOMEDEPOT, \App\BulkOutboundOrder::TYPE_OVERSTOCK,])
            ->where('state', 'waiting_for_ship')
            ->get();
        foreach ($orders as $order) {
            $order->markBarcodesToPDF();
        }
        exit();

        $orders = \App\OutboundOrder::query()
            ->where('state', 'uncharged')
            ->orderBy('charged_failed_at', 'desc')
            ->orderBy('id', 'desc')
            ->get();
        foreach ($orders as $order) {
            try {
                $order->charge();
            } catch (\Exception $ex) {
                $order->charged_error = $ex->getMessage();
            }
            if (!$order->charged_failed_at) {
                try {
                    $order->getShippingPrice();
                } catch (\Exception $ex) {
                    $order->charged_error = $ex->getMessage();
                }
            }
            $this->line($order->id . ',' . $order->orderId . ',' . $order->shipping_channel_key . ',' . $order->user_id . ',' . $order->charged_error . ',' . $order->state . ',' . $order->created_at . ',' . $order->warehouse_id);
        }
        exit();

        $commodities = \App\BulkCommodity::where('user_id', '82360')->get();
        foreach ($commodities as $commodity) {
            $storage = \App\BulkStorageBoxItem::where('commodity_id', $commodity->id)->first();
            if ($storage) {
                $this->line($commodity->id . ' has storage...');
                continue;
            }
            $commodity->delete();
        }
        exit();

        $ids = [];

        foreach ($ids as $id) {
            try {
                $this->line($id);
                $order = \App\OutboundOrder::find($id);
                if (!$order || $order->state == 'finished') continue;
                if ($order->shipping_channel_key == 'ZIPTO_EXP') {
                    $order->shipping_channel_key = 'ZIPTO_EXP_PLUS';
                } else if ($order->shipping_channel_key == 'ZIPTO_EXP_PLUS') {
                    $order->shipping_channel_key = 'ZIPTO_EXP';
                }
                $order->save();
                $order->charge();
            } catch (\Exception $ex) {
                $this->line($ex->getMessage());
            }
        }
        exit();

        $logs = \App\ModelLog::where('event', InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE)
            ->where('warehouse_id', 2)
            ->orderBy('id', 'desc')
            ->get();

        $collect = $logs->transform(function ($log) {
            $isChinese = true;
            $commodity = BulkCommodity::withTrashed()->find($log->meta['commodity_id']);

            if (isset($commodity)) {
                $log['user_id'] = $commodity->user_id;
                $log['name'] = $commodity->declareName;
                $log['bar_code'] = $commodity->barCode;

                if (isset($log->meta['entry_id'])) {
                    $log['type'] = $isChinese ? '头程入库' : 'Inbound Shipment Increase';
                    $log['count'] = $log->meta['after_count'] - $log->meta['before_count'];
                } elseif (isset($log->meta['order_id'])) {
                    $order = BulkOutboundOrder::where('orderId', $log->meta['order_id'])->first();
                    $log['type'] = empty($order) ? "" : $order->type;
                    $log['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                } elseif (isset($log->meta['change-type']) && $log->meta['change-type'] == 'discard') {
                    $log['type'] = $isChinese ? '弃置' : 'Dispose';
                    $log['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                } elseif ($log->meta['before_count'] > $log->meta['after_count']) {
                    $log['type'] = $isChinese ? '大转小' : 'Bulk to Dropshipping';
                    $log['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                } else {
                    $log['type'] = $isChinese ? '退仓入库' : 'Transfer Shipment Increase';
                    $log['count'] = $log->meta['after_count'] - $log->meta['before_count'];
                }

                if (isset($log->meta['change-type']) && $log->meta['change-type'] == 'delete-plan') {
                    $log['type'] = $isChinese ? '储位清空' : 'Storage Unit Clear';
                    $log['count'] = $log->meta['count'];
                }
            }

            return $log;
        });

        $logs = $collect->values();
        foreach ($logs as $log) {
            $this->line(json_encode($log));
            exit();
        }
        exit();

        $orders = \App\BulkOutboundOrder::where('user_id', 81909)
            ->where('warehouse_id', 2)
            ->where('created_at', '>=', '2021-02-01 00:00:00')
            ->get();
        foreach ($orders as $order) {
            $this->line($order->id . ',' . $order->orderId . ',' . $order->user_id . ',' . $order->type . ',' . $order->skus() . ',' . $order->trackings() . ',' . $order->state . ',' . $order->created_at . ',' . $order->warehouse_id);
        }
        exit();

        $user = [
            'user_id' => 81197,
            'started_at' => '2021-03-03 00:00:00',
            'freeTrays' => 42, // 42个卡板以内不收费
            'volumePerTray' => 2, // 每个卡板放2立方米货物
        ];

        $commodities = \App\Commodity::query()->withoutDisabled()->where('user_id', $user['user_id'])->get();
        $warehouses = \App\Warehouse::all();
        $containerIdMap = [];

        foreach ($commodities as $commodity) {
            foreach ($warehouses as $warehouse) {
                if (!isset($containerIdMap[$warehouse->id])) {
                    $containerIdMap[$warehouse->id] = 0;
                }
                $count = $commodity->totalCountByWarehouse($warehouse->id);
                $containerIdMap[$warehouse->id] += $commodity->volume('m') * $count;
                if ($count > 0) {
                    $this->line(json_encode([
                        'commodity_id' => $commodity->id,
                        'volumes' => round($commodity->volume('m'), 2),
                        'count' => $count,
                        'warehouse_id' => $warehouse->id,
                        'calc' => round(($commodity->volume('m') * $count), 2),
                    ]));
                }
            }
        }

        foreach ($containerIdMap as $warehouseId => $volumes) {
            $calcTrays = floor($volumes / $user['volumePerTray']) - $user['freeTrays'];

            if ($calcTrays <= 0) {
                continue;
            }

            $this->line(json_encode([
                'warehouse_id' => $warehouseId,
                'volumes' => $volumes,
                'calc_trays' => $calcTrays,
            ]));
        }
        exit();
        // TRK1370 CA1
        $storage = \App\BulkWarehouseStorage::where('user_id', 81971)->where('id', 6268)->first();
        foreach ($storage->storageBoxes as $box) {
            foreach ($box->items as $item) {
                $item->mounted_count = 0;
                $item->save();
                $item->delete();
            }
            $box->tryRelease();
        }
        $storage->tryRelease();
        exit();

        $storages = \App\BulkStorageHistory::whereNull('released_at')->whereNull('last_paid_at')->get();
        foreach ($storages as $storage) {
            if ($storage->created_at != $storage->held_at) {
                // $this->line($storage->id . ', ' . $storage->created_at . ', ' . $storage->held_at);
                $storage->held_at = $storage->created_at->startOfHour();
                $storage->next_paid_at = $storage->held_at->addDays(\App\BulkStorageHistory::FREE_DAYS);
                $storage->save();
            }
        }

        exit();
        $data = file_get_contents(storage_path('label-image-of-40871-O800502103110173.jpg'));
        $key = 'label-image-of-' . rand(1000, 9999) . '-O800502103110173';
        $res = \App\Helper::uploadBase64Image(base64_encode($data), $key);
        $this->line(json_encode($res));
        exit();

        // $authData = [
        //     'client_id' => 'b9uSEuuiACV2x2lMm6C62w',
        //     'client_secret' => 'JLN4KIM_yrJ2e_dbj9bOywqk41NdvCJw-C5V41rpNjeHGGEm2Z13jcadRMNG3dwMq0MsOwc_aj7m5_xkrYmO4w',
        // ];
        $authData = [
            'client_id' => 'VN3SkrC4cSt0Vhccdr-eGg',
            'client_secret' => '5noSbvY69LKJt76uVT8jzPc2uEJO4ni3bc3YsWXu9IseY8nZft4QzPftSEsYQy1oVSpzQZAiK3W6o9MVVbH1rQ',
        ];
        $service = new WayfairService($authData['client_id'], $authData['client_secret']);
        $this->line(json_encode($service->getOrders()));
        // $this->line(json_encode($service->acceptOrder("CA270532548", "GROUND")));
        // $this->line(json_encode($service->getLabel("CA270532548")));

        // [2020-08-07 17:12:19] develop.INFO: [Wayfair] Request: {"query":"mutation acceptOrder($poNumber: String!, $shipSpeed: ShipSpeed!, $lineItems: [AcceptedLineItemInput!]!) {    purchaseOrders {        accept(          poNumber: $poNumber,          shipSpeed: $shipSpeed,          lineItems: $lineItems        ) {        id,        handle,        status,        submittedAt,        completedAt        }    }}","variables":{"poNumber":"CS256754024","shipSpeed":"GROUND","lineItems":[{"partNumber":"EISWAU1003AA2","quantity":"1","unitPrice":"27","estimatedShipDate":"2020-08-08 10:16:44.000000 -04:00"}]}}
        // [2020-08-07 17:13:05] develop.INFO: [Wayfair] Response: {"data":{"purchaseOrders":{"accept":{"id":"116058","handle":"BB29B36C-CD84-4284-8B2C-944E4583A175","status":"NEW","submittedAt":"2020-08-07 09:13:02.7900 +00:00","completedAt":null}}}}

        // $service = new WalmartService();
        // $this->line($service->getReleasedOrders());
    }
}

class TempOutboundOrder implements \App\ShippingOrderInterface
{
    public $orderId;
    public $length;
    public $width;
    public $height;
    public $order_type;

    protected $order;

    public function __construct($order)
    {
        $this->order = $order;
        $this->orderId = $order['orderId'];

        $this->length = $order['length'];
        $this->width = $order['width'];
        $this->height = $order['height'];

        $this->order_type = 'direct_order';
    }

    public function shipFromAddress()
    {
        return $this->order['shipFrom'];
    }

    public function shipToAddress()
    {
        return $this->order['shipTo'];
    }

    public function shipItems()
    {
    }

    public function references()
    {
    }

    public function weightG()
    {
        return $this->order['weight'];
    }

    public function itemsWeight()
    {
        // TODO: Implement itemsWeight() method.
    }

    public function calcVolume()
    {
    }

    public function getShippingChannel()
    {
    }

    public function getShippingChannelMeta()
    {
    }

    public function getWarehouseId()
    {
    }

    public function getOrderType()
    {
        return OutboundOrder::class;
    }

    public function getOrderId()
    {
    }

    public function isSigcon()
    {
    }

    public function getBillThirdParty()
    {
    }
}
