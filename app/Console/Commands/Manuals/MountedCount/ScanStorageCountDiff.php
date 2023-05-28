<?php

namespace App\Console\Commands\Manuals\MountedCount;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBoxItem;
use App\Helper;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class ScanStorageCountDiff extends Command
{
    public const KEY_RESULT = 'ScanStorageCountDiff';
    //const KEY_RESULT = 'ScanStorageCountDiff_NEW';
    public const LOG = 'scan_storage_count_diff';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:mounted-count:scan-storage-count-diff';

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
        $storageCountField = 'total_mounted_count';
        $warehouses = Warehouse::query()->get();
        Redis::del(static::KEY_RESULT);

        // 先把boxItem的实际库存分仓库全部扫出来。

        $query = BulkStorageBoxItem::query()
            ->whereHas('box', function ($query) {
                return $query->whereNotNull('container_id');
            })
            ->where('mounted_count', '>', 0);

        /*$query = BulkStorageBoxItem::query()
            ->where('mounted_count', '>', 0)
            ->whereHas('box.container.histories', function ($query) {
                return $query->whereRaw('released_at is null');
            });*/

        $commodities = [];
        foreach ($query->get() as $boxItem) {
            //if ($boxItem->commodity_id !== 2) continue; //调试用

            $this->comment('add item ' . $boxItem->id);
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
            Helper::writeLog(static::LOG, 'BOX ITEM =' . $boxItem->id . '|mounted_count=' . $boxItem->mounted_count . '|container=' . $_container->id . '|' . $_itemWarehouse->code);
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

            $this->comment('add bcw ' . $_bcw->id);
            $_bcwWarehouse = $warehouses->first(function ($wItem) use ($_bcw) {
                return $wItem->id === $_bcw->warehouse_id;
            });
            if (!$_bcwWarehouse) {
                Helper::writeLog(static::LOG, 'BCW WAREHOUSEID NOT FOUND IN WAREHOUSE.' . $_bcw->id . '|' . $_bcw->warehouse_id . '|' . $_bcw->{$storageCountField});
                continue;
            }

            if (!isset($commodities[$_bcw->commodity_id])) {
                $_initComRet = $this->initComRow($commodities, $warehouses, $_bcw->commodity_id, false);
                if (!$_initComRet) {
                    continue;
                } //如果是bcw找不到商品，就不管了，因为到时候save的时候统一置为0
            }
            if (!isset($commodities[$_bcw->commodity_id][$_bcwWarehouse->code]['storageCount'])) {
                $commodities[$_bcw->commodity_id][$_bcwWarehouse->code]['storageCount'] = 0;
            }
            Helper::writeLog(static::LOG, 'COM WAREHOUSE =' . $_bcw->id . '|storage_count=' . $_bcw->{$storageCountField});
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
                    $retRow['warehouses'][$_wKey]['mounted_count'] = 0;
                    $retRow['warehouses'][$_wKey]['storage_count'] = 0;
                } else {
                    if (!isset($c[$_wKey]['itemMountedCount'])) {
                        $retRow['warehouses'][$_wKey]['mounted_count'] = 0;
                    } else {
                        $retRow['warehouses'][$_wKey]['mounted_count'] = $c[$_wKey]['itemMountedCount'];
                    }
                    if (!isset($c[$_wKey]['storageCount'])) {
                        $retRow['warehouses'][$_wKey]['storage_count'] = 0;
                    } else {
                        $retRow['warehouses'][$_wKey]['storage_count'] = $c[$_wKey]['storageCount'];
                    }
                }

                if ($retRow['warehouses'][$_wKey]['mounted_count'] !== $retRow['warehouses'][$_wKey]['storage_count']) {
                    $_diffByWarehouses[$_wKey] = true;
                }
            }

            if (count($_diffByWarehouses) > 0) {
                $diffTotalCount++;
                Redis::hset(static::KEY_RESULT, $c['commodity']->id, json_encode($retRow));
                $this->comment('add redis ' . $c['commodity']->id);
            } else {
                $this->comment('skipped ' . $c['commodity']->id);
            }
        }

        Redis::expire(static::KEY_RESULT, 86400 * 1000);
        $this->comment('DONE. COMMODITY COUNT=' . count($commodities) . ' | diffTotalCount=' . $diffTotalCount . ' | TTL=' . Redis::ttl(static::KEY_RESULT));
    }

    protected function initComRow(&$commodities, &$warehouses, $commodityId, $throw = true)
    {
        $c = BulkCommodity::find($commodityId);
        if (!$c) {
            Helper::writeLog(static::LOG, 'COMMODITY NOT FOUND MAYBE DELETED. |' . $commodityId);
            if ($throw) {
                throw new \Exception('COMMODITY NOT FOUND MAYBE DELETED. |' . $commodityId);
            }
            return false;
        }
        $commodities[$commodityId] = [];
        $commodities[$commodityId]['commodity'] = $c;
        foreach ($warehouses as $_warehouse) {
            $commodities[$commodityId][$_warehouse->code] = [];
        }
        return true;
    }
}
