<?php

namespace App\Console\Commands\Charge20_Init;

use App\BulkStorageBoxItem;
use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\ModelLog;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * 新仓租用户迁移脚本
 */
class BulkPutonat extends Command
{
    protected $signature = 'Charge20:migrate {--user_id=""}';

    protected $description = 'Command description';

    private $logfile = "bulk_put_on_at";

    public function handle()
    {
        $user_id = $this->option('user_id');

        // 大宗上架时间追溯
        $bulkBoxItems = BulkStorageBoxItem::whereHas('commodity', function (Builder $query) use ($user_id) {
            $query->where('user_id', $user_id);
        })->get();

        foreach ($bulkBoxItems as $bulkBoxItem) {
            //因为两个表写入时间不一定在同一秒，则预留前后一秒
            $fromTime = date("Y-m-d H:i:s", strtotime($bulkBoxItem->created_at) - 1);
            $toTime = date("Y-m-d H:i:s", strtotime($bulkBoxItem->created_at) + 1);

            $log = ModelLog::where("created_at", "<=", $toTime)
                ->where('created_at', '>=', $fromTime)
                ->where('logable_id', $bulkBoxItem->commodity_id)
                ->where('change_method', 'change-to-bulk-commodity')
                ->first();

            //默认
            $bulkBoxItem->put_on_at = $bulkBoxItem->created_at;

            // 如果存在 $log，则为大转小
            if ($log) {
                Helper::writeLog($this->logfile, " 批次{$bulkBoxItem->id} 由小包转换而来，开始查找小包的上架时间");
                $commodity_id = $this->getCommodityFromLog($log,$bulkBoxItem->commodity->SKU);
                if ($commodity_id == null){
                    Helper::writeLog($this->logfile, "批次{$bulkBoxItem->id} 找不到对应的小包产品,无法追溯,跳过");
                    continue;
                }
                $inventoryLogs = $this->getInvtoryLog($commodity_id,$log->warehouse_id,$fromTime);
                $logsCount = $inventoryLogs->count();
                Helper::writeLog($this->logfile, "在{$fromTime} 之前，找到 {$logsCount} 条记录");
                if ($logsCount == 0){
                    Helper::writeLog($this->logfile, "记录为0,跳过");
                    continue;
                }
                $batchArray = [];
                foreach ($inventoryLogs as $inventoryLog){
                    $batchArray = $this->changeStorageCount($inventoryLog, $batchArray);
                }
                if (count($batchArray) == 0){
                    //todo: 日志记录
                    continue;
                }
                $put_on_at = null;
                foreach ($batchArray as $batchItem){
                    if ($batchItem['mounted_count'] == 0){
                        continue;
                    }
                    $put_on_at = $batchItem['created_at'];
                }
                if ($put_on_at){
                    $bulkBoxItem->put_on_at = $put_on_at;
                }
            }
        }
    }


    private function changeStorageCount(ModelLog $log, $batchArray)
    {
        if ($log->addQuantity > 0) {
            $batchArray[] = [
                'mounted_count' => $log->addQuantity,
                'created_at' => $log->created_at
            ];
            return $batchArray;
        }

        //出库扣减库存
        if ($log->deduceQuantity > 0) {
            return $this->deduceCount($log->deduceQuantity, $batchArray);
        }
    }

    public function deduceCount($deduceQuantity,$batchArr)
    {
        if (count($batchArr) == 0){
            Helper::writeLog($this->logfile, "在这条扣减库存之前，没有入库记录，无法追溯，跳过");
        }
        foreach ($batchArr as &$item){
            $leftCount = $deduceQuantity  > $item['mounted_count'] ? $deduceQuantity - $item['mounted_count'] : 0;
            //当前批次剩余数量，如果不够扣，则为0了，继续扣下一批
            $item['mounted_count'] =  $deduceQuantity  > $item['mounted_count'] ? 0 : $item['mounted_count'] - $deduceQuantity;
            if ($leftCount > 0){
                $batchArr = $this->deduceCount($leftCount,$batchArr);
            }
        }
        return $batchArr;
    }


    private function  getCommodityFromLog($log,$sku){
        if (isset($log->meta['from_commmodity_id'])) {
            return $log->meta['from_commmodity_id']; //如果日志里面有记录了
        }
        $commodity = Commodity::firstWhere(['SKU' => $sku]); //如果找不到，就用 sku 去查
        if ($commodity) {
            return $commodity->id;
        }
        return null;
    }

    public function getInvtoryLog($commodityId, $warehouseId, $before)
    {
        $query =  InventoryLog::where([
            'commodityId' => $commodityId,
            'warehouse_id' => $warehouseId,
        ])->where("created_at", "<=",$before);
        return $query->orderBy('id', 'asc')->get();
    }

}
