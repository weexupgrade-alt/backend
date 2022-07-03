<?php

namespace App\Console\Commands\Manuals;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Warehouse;
use Illuminate\Console\Command;
use App\Exceptions\LogicException;

class ScanStorageCountDiff extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scan:StorageCountDiff';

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

        //$itemMountedCountByUsers = [];
        $commodities = [];
        foreach ($query->get() as $boxItem) {
            $_container = $boxItem->box->container();
            $_itemWarehouse = $warehouses->first(function ($wItem) use ($_container) {
                return $wItem->id === $_container->warehouse_id;
            });

            if (!isset($commodities[$boxItem->commodity_id])) {
                $this->initComRow($commodities, $warehouses, $boxItem->commodity_id);
                $commodities[$boxItem->commodity_id][$_itemWarehouse->code]['itemMountedCount'] = 0;
            }
            $commodities[$boxItem->commodity_id][$_itemWarehouse->code]['itemMountedCount'] += $boxItem->mounted_count;

            $boxItem = null;
            unset($boxItem);
            $_container = null;
            unset($_container);
        }

        // 把storage_count分仓库全部扫描出来
        $bulkCommodityWarehouses = BulkCommodityWarehouse::query();
        foreach ($bulkCommodityWarehouses->get() as $_bcw) {
            $_bcwWarehouse = $warehouses->first(function ($wItem) use ($_bcw) {
                return $wItem->id === $_bcw->warehouse_id;
            });

            if (!isset($commodities[$_bcw->commodity_id])) {
                $this->initComRow($commodities, $warehouses, $_bcw->commodity_id);
                $commodities[$_bcw->commodity_id][$_bcwWarehouse->code]['storageCount'] = 0;
            }
            $commodities[$_bcw->commodity_id][$_bcwWarehouse->code]['storageCount'] += $_bcw->storage_count;

            $_bcw = null;
            unset($_bcw);
        }

        // 【分仓库】把item的实际库存，和storage_count比较一下，分别列出有差异的值；
        //TODO 【分仓库】以及item有、storage_count没的商品；以及item没，storage_count有的商品。



    }

    protected function initComRow(&$commodities, &$warehouses, $commodityId)
    {
        $commodities[$commodityId] = [];
        $commodities[$commodityId]['commodity'] = BulkCommodity::findOrFaile($commodityId);
        foreach ($warehouses as $_warehouse) {
            $commodities[$commodityId][$_warehouse->code] = [];
            //$commodities[$commodityId][$_warehouse->code]['itemMountedCount'] = 0;
        }
    }
}
