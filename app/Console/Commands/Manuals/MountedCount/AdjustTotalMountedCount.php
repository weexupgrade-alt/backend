<?php

namespace App\Console\Commands\Manuals\MountedCount;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Helper;
use App\Services\ExcelWriter\ScanStorageCountDiffWriter;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class AdjustTotalMountedCount extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mountedCount:AdjustTotalMountedCount  {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'SaveTotalMountedCount';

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
        $warehouses = Warehouse::query()->get();
        // 注意有些默认是一定会save的，不然走不下去了。
        $toSave = $this->option('save') == 1 ? true : false;

        $this->comment('START trashed. ');
        $trashedCommodities = BulkCommodity::onlyTrashed()->get();
        $trashUpdatedCount = 0;
        foreach ($trashedCommodities as $trashedCom) {
            foreach ($warehouses as $w) {
                $bcw = $trashedCom->warehouses()->where('warehouse_id', $w->id)->first();
                if ($bcw && $bcw->total_mounted_count !== 0) {
                    $this->line('TRASHED Bulk Commodity ' . $trashedCom->id . ' Warehouse ' . $w->id .' | ori count='.$bcw->total_mounted_count);
                    if ($toSave) {
                        $bcw->total_mounted_count = 0;
                        $bcw->save();
                        Helper::writeLog(ScanStorageCountDiff::LOG, 'TRASHED Bulk Commodity ' . $trashedCom->id . ' Warehouse ' . $w->id .' | ori count='.$bcw->total_mounted_count);
                        $trashUpdatedCount++;
                    }
                }
            }
        }
        Helper::writeLog(ScanStorageCountDiff::LOG, 'DONE. trashUpdatedCount|'.$trashUpdatedCount);
        $this->comment('DONE. trashUpdatedCount|'.$trashUpdatedCount);

        $this->comment('START NORMAL. ');
        $commodities = BulkCommodity::query()->get();
        $createdBcwCount = 0;
        $adjustedBcwCount = 0;
        foreach ($commodities as $c) {
            foreach ($warehouses as $w) {
                $bcw = $c->warehouses()->where('warehouse_id', $w->id)->first();
                if (!$bcw) {
                    $this->line('CREATE Bulk Commodity ' . $c->id . ' Warehouse ' . $w->id);
                    // 注意有些默认是一定会save的，不然走不下去了。
                    $bcw = $c->warehouses()->create([
                        'warehouse_id' => $w->id,
                        'total_mounted_count' => 0,
                    ]);
                    Helper::writeLog(ScanStorageCountDiff::LOG, 'CREATE Bulk Commodity ' . $c->id . ' Warehouse ' . $w->id);
                    $createdBcwCount++;
                }

                $itemMountedCount = $c->warehouseMountedCountRealTime($w->id);
                if (!is_numeric($itemMountedCount)) throw new \Exception('itemMountedCount not number:'.$c->id.'|'.$w->id);
                $oriBcwCount = $bcw->total_mounted_count;
                if ($itemMountedCount !== $bcw->total_mounted_count) {
                    $this->line('ADJUST Bulk Commodity ' . $c->id . ' Warehouse ' . $w->id.' COUNT='.$itemMountedCount. ' oriBcwCount='.$oriBcwCount);
                    if ($toSave) {
                        $bcw->total_mounted_count = $itemMountedCount;
                        $bcw->save();
                        Helper::writeLog(ScanStorageCountDiff::LOG, 'ADJUST Bulk Commodity ' . $c->id . ' Warehouse ' . $w->id.' COUNT='.$itemMountedCount. ' oriBcwCount='.$oriBcwCount);
                        $adjustedBcwCount++;
                    }
                }
            }
        }
        unset($c);
        unset($w);
        unset($bcw);

        Helper::writeLog(ScanStorageCountDiff::LOG, 'DONE. createdBcwCount|'.$createdBcwCount.' | adjustedBcwCount'.$adjustedBcwCount);
        $this->comment('DONE. trashUpdatedCount|'.$trashUpdatedCount);
        $this->comment('DONE. createdBcwCount='.$createdBcwCount.' | adjustedBcwCount='.$adjustedBcwCount);
    }
}
