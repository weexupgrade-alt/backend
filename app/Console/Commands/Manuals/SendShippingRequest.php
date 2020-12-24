<?php

namespace App\Console\Commands\Manuals;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\OutboundOrder;
use App\Services\Sales\WalmartService;
use App\Services\Sales\WayfairService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use League\Csv\Reader;

class SendShippingRequest extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'send:shipping-request';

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
        $res = [
            85192, 85191, 85190, 85189, 85188, 85187, 80830, 76684, 76683, 76682, 76681, 76680, 76667, 76666, 76665, 76664, 76663, 76662, 76661, 76660, 76659, 76658, 76657, 76656, 76655, 76654, 76653, 76652,
        ];
        $boxItems = \App\BulkStorageBoxItem::whereIn('id', $res)->get();
        foreach ($boxItems as $item) {
            $this->line($item->commodity_id . ' Cleared...');
            $vv = \App\BulkStorageBoxItem::find($item->id);
            $vv->mounted_count = 0;
            $vv->save();
            $box = $vv->box;
            $box->tryRelease();
            $container = $box->container;
            $container->tryRelease();

            $commodity = \App\BulkCommodityWarehouse::where('warehouse_id', 2)
                ->where('commodity_id', $item->commodity_id)
                ->first();
            $commodity->storage_count -= $item->mounted_count;
            $commodity->save();
        }
        exit();

        $res = [
            // [87379, 180, 360],
            // [87374, 84, 444],
            // [87376, 192, 396],
            // [87400, 205, 105],
            // [87380, 240, 444],
            // [87382, 470, 470],
            // [87383, 600, 1110],
            [87384, 700, 1090],
            // [87387, 510, 510],
            // [87396, 200, 200],
            // [87377, 200, 200],
            // [87399, 210, 210],
            // [87405, 200, 700],
            // [87406, 200, 800],
        ];

        foreach ($res as $item) {
            $commodityId = $item[0];
            $minusCount = $item[1];
            $boxItems = \App\BulkStorageBoxItem::where('commodity_id', $commodityId)
                ->where('count', '=', \DB::raw('mounted_count'))
                ->whereHas('box.container', function ($q) {
                    $q->where('warehouse_id', 2);
                })
                ->orderBy('id', 'desc')
                ->get();
            $tempCount = 0;
            $tempList = [];
            foreach ($boxItems as $key => $v) {
                $tempCount += $v->mounted_count;
                $tempList[] = $v->id;
                $this->line($commodityId . ':' . $tempCount . '/' . $minusCount);
                if ($tempCount == $minusCount || (($commodityId == 87400 || $commodityId == 87382) && $key == count($boxItems) - 1)) {
                    foreach ($tempList as $id) {
                        $this->line($commodityId . ' Cleared...');
                        $vv = \App\BulkStorageBoxItem::find($id);
                        $vv->mounted_count = 0;
                        $vv->save();
                        $box = $vv->box;
                        $box->tryRelease();
                        $container = $box->container;
                        $container->tryRelease();
                    }
                    $commodity = \App\BulkCommodityWarehouse::where('warehouse_id', 2)
                        ->where('commodity_id', $commodityId)
                        ->first();
                    $commodity->storage_count -= $minusCount;
                    $commodity->save();
                    break;
                }
            }
        }
        exit();

        $entry = \App\BulkWarehouseEntry::find(940);
        $res = [];

        foreach ($entry->items as $item) {
            if (!isset($res[$item->commodity->barCode])) {
                $res[$item->commodity->barCode] = 0;
            }
            $res[$item->commodity->barCode] += $item->mounted_count;
        }
        $this->line(json_encode($res));
        exit();

        $orders = \App\OutboundOrder::where('shipping_channel_key', 'DHL_EC_Expedited_Max')
            ->where('created_at', '>=', '2020-01-01 00:00:00')
            ->where('order_type', 'outbound_order')
            ->skip(0)
            ->take(50000)
            ->orderBy('id', 'desc')
            ->get();
        foreach ($orders as $order) {
            $this->line($order->id . ',' . $order->orderId . ',' . $order->tracking_no . ',' . $order->shipTo->postal_code . ',' . $order->shipTo->state . ',' . $order->weight . ',' . $order->state);
        }
        exit();

        $file = fopen(storage_path('statements.csv'), "r");
        $records = [];
        $i = 0;

        while (!feof($file)) {
            $records[$i] = fgets($file);
            $i++;
        }
        fclose($file);

        $res = [];
        foreach ($records as $key => $record) {
            if (!$record) continue;
            $list = explode("\"id\"", $record);
            $value = str_replace('[] []', '', "{\"id\"" . $list[1]);

            $statement = json_decode($value);

            if (!isset($res[$statement->user_id])) {
                $res[$statement->user_id] = [
                    'started' => $statement->beforeAmount,
                    'current' => $statement->beforeAmount,
                    'in' => 0,
                    'out' => 0
                ];

                if ($key != 0) {
                    $list1 = explode("\"id\"", $records[$key - 1]);
                    $value1 = str_replace('[] []', '', "{\"id\"" . $list1[1]);
                    $statement1 = json_decode($value1);

                    $res[$statement1->user_id]['ended'] = $statement1->afterAmount;
                }
            }

            if ($key == count($records) - 1) {
                $res[$statement->user_id]['ended'] = $statement->afterAmount;
            }

            $res[$statement->user_id]['current'] -= $statement->out;
            $res[$statement->user_id]['current'] += $statement->in;
            $res[$statement->user_id]['in'] += $statement->in;
            $res[$statement->user_id]['out'] += $statement->out;
        }

        foreach ($res as $userId => $item) {
            $this->line($userId . ',' . $item['started'] . ',' . $item['ended'] . ',' . $item['in'] . ',' . $item['out'] . ',' . round($item['current'], 2) . ',' . (round(($item['ended'] - $item['current']), 2)));
        }
        exit();

        $statements = \App\UserStatement::where('created_at', '>', '2020-06-01 00:00:00')->orderBy('user_id', 'asc')->orderBy('id', 'asc')->get();
        foreach ($statements as $key => $statement) {
            \Helper::writeLog("statements.log", json_encode($statement));
        }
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
        exit();

        $skip = 0;
        $commodities = \App\BulkCommodityWarehouse::orderBy('id', 'asc')->skip($skip)->take(10000)->get();
        $out = [];
        foreach ($commodities as $commodity) {
            $res = [];
            $audits = $commodity->audits()->where('url', 'console')->where('created_at', '>', '2020-06-01 00:00:00')->orderBy('id', 'asc')->get();
            foreach ($audits as $key => $audit) {
                if (isset($audit->old_values['storage_count'])) {
                    $res[] = ['id' => $audit->id, 'old' => $audit->old_values, 'new' => $audit->new_values, 'at' => $audit->created_at];
                }
            }
            if ($res) {
                $out[] = ['id' => $commodity->id, 'record' => $res];
            }
        }
        $this->line(json_encode($out));
        exit();

        $orders = \App\BulkOutboundOrder::whereIn('warehouse_id', [1, 2])->where('user_id', 81473)->where('created_at', '>=', '2020-11-01 00:00:00')->where('created_at', '<', '2020-12-01 00:00:00')->get();
        foreach ($orders as $order) {
            $this->line($order->id . ',' . $order->orderId . ',' . $order->type . ',' . $order->trackings() . ',' . $order->skus() . ',' . $order->warehouse_id . ',' . $order->created_at);
        }
        exit();

        $commodities = \App\BulkCommodity::where('user_id', 81909)->get();
        foreach ($commodities as $commodity) {
            $logs = \App\ModelLog::where('event', 'bulk-commodity-storage-change')
                ->whereRaw("meta::json->>'commodity_id'=?", $commodity->id)
                ->orderBy('id', 'desc')
                ->get();
            $isChinese = true;
            $collect = $logs->transform(function ($log) use ($isChinese) {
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

            foreach ($collect->values() as $log) {
                $this->line($log->id . ',' . $log->name . ',' . $log->bar_code . ',' . $log->type . ',' . $log->count . ',' . $log->created_at);
            }
        }
        exit();

        $storages = \App\BulkWarehouseStorage::all();
        foreach ($storages as $storage) {
            if (str_contains($storage->container_id, 'TRK')) {
                $storage->type = \App\BulkWarehouseStorage::TYPE_TRUCK;
            } else {
                $storage->type = \App\BulkWarehouseStorage::TYPE_BOX;
            }
            $this->line($storage->container_id);
            $storage->save();
        }
        exit();

        $entries = \App\WarehouseEntry::where('state', 'shipping')->get();
        foreach ($entries as $entry) {
            $this->line($entry->id . ',' . $entry->entryId . ',' . $entry->user_id . ',' . $entry->warehouse_id . ',' . $entry->created_at);
        }
        exit();

        $entry = \App\BulkWarehouseEntry::where('entryId', 'BA814732009150006')->first();
        $items = \App\BulkStorageBoxItem::whereHas('box', function ($q) {
            $q->where('tracking_no', 'bulk_warehouse_entry-BA814732009150006');
        })
            ->orderBy('id', 'desc')
            ->get();

        foreach ($items as $item) {
            $maxCount = \App\BulkWarehouseEntryBoxItem::whereHas('box.entry', function ($q) {
                $q->where('entryId', 'BA814732009150006');
            })
                ->where('commodity_id', $item->commodity_id)
                ->sum('mounted_count');

            $storageCount = \App\BulkStorageBoxItem::whereHas('box', function ($q) {
                $q->where('tracking_no', 'bulk_warehouse_entry-BA814732009150006');
            })
                ->where('commodity_id', $item->commodity_id)
                ->sum('mounted_count');

            if ($maxCount >= $storageCount) {
                continue;
            }

            $this->line($storageCount . '/' . $maxCount);

            $mountedCount = $item->mounted_count;
            $item->mounted_count = 0;
            $item->save();

            $item->box->tryRelease();
            $item->box->container->tryRelease();

            $commodity = \App\BulkCommodityWarehouse::where('commodity_id', $item->commodity_id)
                ->where('warehouse_id', $entry->warehouse_id)
                ->first();
            $commodity->storage_count -= $mountedCount;
            $commodity->save();
        }
        exit();

        $entries = \App\BulkWarehouseEntry::where('created_at', '>=', '2020-07-01 00:00:00')->where('state', 'on_shelves')->get();
        foreach ($entries as $entry) {
            $entryId = $entry->entryId;
            $itemCountMap = [];
            foreach ($entry->items as $item) {
                if (!isset($itemCountMap[$item->commodity_id])) {
                    $itemCountMap[$item->commodity_id] = 0;
                }
                $itemCountMap[$item->commodity_id] += $item->mounted_count;
            }

            $items = \App\BulkStorageBoxItem::whereHas('box', function ($q) use ($entryId) {
                $q->where('tracking_no', 'bulk_warehouse_entry-' . $entryId);
            })->get();
            $itemCountStorageMap = [];
            foreach ($items as $item) {
                if (!isset($itemCountStorageMap[$item->commodity_id])) {
                    $itemCountStorageMap[$item->commodity_id] = 0;
                }
                $itemCountStorageMap[$item->commodity_id] += $item->mounted_count;
            }

            foreach ($itemCountMap as $commodityId => $count) {
                if (!isset($itemCountStorageMap[$commodityId])) {
                    $this->error("[{$entryId}] not found commodity " . $commodityId);
                    continue;
                }

                if ($itemCountStorageMap[$commodityId] > $count) {
                    $this->line("[{$entryId}]" . $commodityId . " count in storage > plan");
                }
            }
        }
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

    function __construct($order)
    {
        $this->order = $order;
        $this->orderId = $order["orderId"];

        $this->length = $order["length"];
        $this->width = $order["width"];
        $this->height = $order["height"];

        $this->order_type = "direct_order";
    }

    public function shipFromAddress()
    {
        return $this->order["shipFrom"];
    }

    public function shipToAddress()
    {
        return $this->order["shipTo"];
    }

    public function shipItems()
    {
    }

    public function references()
    {
    }

    public function weightG()
    {
        return $this->order["weight"];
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
}
