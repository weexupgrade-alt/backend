<?php

namespace App\Console\Commands\Manuals\MountedCount;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Helper;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class ScanStorageCountDiff3 extends Command
{
    const KEY_RESULT = 'ScanStorageCountDiff';
    const LOG = 'scan_storage_count_diff';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mountedCount:ScanStorageCountDiff3';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '扫描storage_count和mounted_count不一致的地方';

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
        $storageCountField = 'storage_count';
        $warehouses = Warehouse::query()->get();
        Redis::del(static::KEY_RESULT);

        // 先把boxItem的实际库存分仓库全部扫出来。
        /*$boxItems = BulkStorageBoxItem::query()
            ->select('bulk_storage_box_items.id as item_id')
            ->leftJoin('bulk_storage_boxes','bulk_storage_box_items.box_id', '=', 'bulk_storage_boxes.id')
            ->where('bulk_storage_box_items.mounted_count', '>', 0)
            ->whereNull('bulk_storage_boxes.deleted_at')
            ->orderBy('bulk_storage_box_items.created_at', 'asc')
            ->get();*/

        $query = BulkStorageBoxItem::query()
            ->where('mounted_count', '>', 0)
            ->whereHas('box.container.histories', function ($query) {
                return $query->whereRaw('released_at is null');
            });

        $commodities = [];
        foreach ($query->get() as $boxItem) {
            //if ($boxItem->commodity_id !== 2) continue; //调试用

            $this->comment('add item'.$boxItem->id);
            $_container = $boxItem->box->container()->first();
            $_itemWarehouse = $warehouses->first(function ($wItem) use ($_container) {
                return $wItem->id === $_container->warehouse_id;
            });

            if (!isset($commodities[$boxItem->commodity_id])) {
                $this->initComRow($commodities, $warehouses, $boxItem->commodity_id);
            }
            if (!isset($commodities[$boxItem->commodity_id][$_itemWarehouse->code]['itemMountedCount'])) {
                $commodities[$boxItem->commodity_id][$_itemWarehouse->code]['itemMountedCount'] = 0;
            }
            Helper::writeLog(static::LOG, 'BOX ITEM ='.$boxItem->id. '|mounted_count='.$boxItem->mounted_count.'|container='.$_container->id.'|'.$_itemWarehouse->code);
            //Helper::writeLog(static::LOG, json_encode($commodities));
            $commodities[$boxItem->commodity_id][$_itemWarehouse->code]['itemMountedCount'] += $boxItem->mounted_count;

            $boxItem = null;
            unset($boxItem);
            $_container = null;
            unset($_container);
        }

        // 把storage_count分仓库全部扫描出来
        $bulkCommodityWarehouses = BulkCommodityWarehouse::query();
        foreach ($bulkCommodityWarehouses->get() as $_bcw) {
            //if ($_bcw->commodity_id !== 2) continue; //调试用

            $this->comment('add bcw'.$_bcw->id);
            $_bcwWarehouse = $warehouses->first(function ($wItem) use ($_bcw) {
                return $wItem->id === $_bcw->warehouse_id;
            });

            if (!isset($commodities[$_bcw->commodity_id])) {
                $this->initComRow($commodities, $warehouses, $_bcw->commodity_id);
            }
            if (!isset($commodities[$_bcw->commodity_id][$_bcwWarehouse->code]['storageCount'] )) {
                $commodities[$_bcw->commodity_id][$_bcwWarehouse->code]['storageCount'] = 0;
            }
            Helper::writeLog(static::LOG, 'COM WAREHOUSE ='.$_bcw->id . '|storage_count='.$_bcw->storage_count);
            $commodities[$_bcw->commodity_id][$_bcwWarehouse->code]['storageCount'] += $_bcw->{$storageCountField};

            $_bcw = null;
            unset($_bcw);
        }

        // 【分仓库】把item的实际库存，和storage_count比较一下，分别列出有差异的值；
        //【分仓库】以及item有、storage_count没的商品；以及item没，storage_count有的商品。
        $diffTotalCount = 0;
        foreach ($commodities as $c) {
            $retRow = [
                'commodityId' => $c['commodity']->id,
                'commoditySku' => $c['commodity']->SKU,
                'commodityBarcode' => $c['commodity']->barCode,
                'commodityName' => $c['commodity']->declareChineseName,
                'warehouses' => [],
            ];

            $_diffByWarehouses = [];
            foreach ($warehouses as $_warehouse) {
                $_wKey = $_warehouse->code;
                $retRow['warehouses'][$_wKey] = [];
                if (!isset($c[$_wKey])) {
                    $retRow['warehouses'][$_wKey]['mounted_count'] = null;
                    $retRow['warehouses'][$_wKey]['storage_count'] = null;
                }else {
                    if (!isset($c[$_wKey]['itemMountedCount'])) {
                        $retRow['warehouses'][$_wKey]['mounted_count'] = null;
                    }else {
                        $retRow['warehouses'][$_wKey]['mounted_count'] = $c[$_wKey]['itemMountedCount'];
                    }
                    if (!isset($c[$_wKey]['storageCount'])) {
                        $retRow['warehouses'][$_wKey]['storage_count'] = null;
                    }else {
                        $retRow['warehouses'][$_wKey]['storage_count'] = $c[$_wKey]['storageCount'];
                    }
                }

                if ($retRow['warehouses'][$_wKey]['mounted_count'] !== $retRow['warehouses'][$_wKey]['storage_count']) {
                    if ($retRow['warehouses'][$_wKey]['mounted_count'] === 0
                        && is_null($retRow['warehouses'][$_wKey]['storage_count'])) {
                        $_diffByWarehouses[$_wKey] = true;
                    } else if ($retRow['warehouses'][$_wKey]['mounted_count'] || $retRow['warehouses'][$_wKey]['storage_count']) {
                        $_diffByWarehouses[$_wKey] = true;
                    }
                }
            }

            if (count($_diffByWarehouses) > 0) {
                $diffTotalCount++;
                Redis::hset(static::KEY_RESULT, $c['commodity']->id, json_encode($retRow));
                $this->comment('add redis '.$c['commodity']->id);
            }else {
                $this->comment('skipped '.$c['commodity']->id);
            }
        }

        Redis::expire(static::KEY_RESULT, 86400);
        $this->comment('DONE. COMMODITY COUNT='.count($commodities).' | diffTotalCount='.$diffTotalCount.' | TTL='.Redis::ttl(static::KEY_RESULT));
    }

    protected function initComRow(&$commodities, &$warehouses, $commodityId)
    {
        $commodities[$commodityId] = [];
        $commodities[$commodityId]['commodity'] = BulkCommodity::findOrFail($commodityId);
        foreach ($warehouses as $_warehouse) {
            $commodities[$commodityId][$_warehouse->code] = [];
        }
    }
}
