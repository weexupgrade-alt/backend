<?php

namespace App\Console\Commands\Manuals;

use App\Audit;
use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkStorageBoxItem;
use App\BulkWarehouseEntry;
use App\BulkWarehouseStorage;
use App\OrderItem;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\Sales\WalmartService;
use App\Services\Sales\WayfairService;
use App\User;
use App\Services\Logistics\Ups;
use App\UserStatement;
use Carbon\CarbonPeriod;
use Illuminate\Console\Command;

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
        $authData = [
            'client_id' => 'b9uSEuuiACV2x2lMm6C62w',
            'client_secret' => 'JLN4KIM_yrJ2e_dbj9bOywqk41NdvCJw-C5V41rpNjeHGGEm2Z13jcadRMNG3dwMq0MsOwc_aj7m5_xkrYmO4w',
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

        $statements = \App\UserStatement::whereNotNull('order_id')->where('out', '>', 0)->where('created_at', '>', '2020-06-01 00:00:00')->orderBy('user_id', 'asc')->orderBy('id', 'asc')->get();
        foreach ($statements as $key => $statement) {
            for ($i = 1; $i < 5; $i++) {
                if (!isset($statements[$key + $i]) || !isset($statements[$key + $i + 1])) continue;
                $next = $statements[$key + $i];
                $useStatement = $statements[$key + $i + 1];
                if ($next->beforeAmount == $statement->beforeAmount) {
                    if ($useStatement->beforeAmount == $statement->afterAmount) {
                        $currentAmount = $statement->afterAmount;
                    } else if ($useStatement->beforeAmount == $next->afterAmount) {
                        $currentAmount = $next->afterAmount;
                    } else {
                        $currentAmount = 0;
                    }
                    $this->line('Before,' . $statement->id . ',' . $statement->statementId . ',' . $statement->beforeAmount . ',' . $statement->afterAmount . ',' . $currentAmount . ',' . $statement->user_id . ',' . $statement->out . ',' . $statement->order_id . ',' . $statement->created_at);
                    $this->line('Next' . $i . ','  . $next->id . ',' . $next->statementId . ',' . $next->beforeAmount . ',' . $next->afterAmount . ',' . $currentAmount . ',' . $next->user_id . ',' . $next->out . ',' . $next->order_id . ',' . $next->created_at);
                }
            }
        }
        exit();

        $json = file_get_contents(storage_path('audits.json'));
        $audits = json_decode($json);
        $res = [];
        foreach ($audits as $audit) {
            foreach ($audit->record as $key => $item) {
                if ($key == 0) continue;
                $last = $audit->record[$key - 1];
                if ($last->old->storage_count == $item->old->storage_count && $last->at == $item->at) {
                    if (!isset($res[$audit->id])) {
                        $res[$audit->id] = [];
                    }
                    $res[$audit->id][$key - 1] = ['value' => $last->old->storage_count, 'at' => $last->at];
                    $res[$audit->id][$key] = ['value' => $item->old->storage_count, 'at' => $item->at];
                }
            }
        }
        $this->line(json_encode($res));
        exit();

        $skip = 0;
        $commodities = \App\BulkCommodityWarehouse::orderBy('id', 'asc')->skip($skip)->take(10000)->get();
        $out = [];
        foreach ($commodities as $commodity) {
            $res = [];
            $audits = $commodity->audits()->where('url', 'console')->where('created_at', '>', '2020-06-01 00:00:00')->orderBy('id', 'asc')->get();
            foreach ($audits as $audit) {
                if (isset($audit->old_values['storage_count'])) {
                    $res[] = ['old' => $audit->old_values, 'new' => $audit->new_values, 'at' => $audit->created_at];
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
