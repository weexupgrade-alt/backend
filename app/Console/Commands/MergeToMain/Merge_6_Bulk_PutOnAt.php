<?php

namespace App\Console\Commands\MergeToMain;

use App\BulkStorageBoxItem;
use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\ModelLog;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * 新仓租用户迁移脚本
 */
class Merge_6_Bulk_PutOnAt extends Command
{
    protected $signature = 'merge_6:bulk_put_on_at {--state=""}';

    protected $description = '合并第6步，大宗上架时间还原，通过指定类型 state: disabled / limited / active ';

    public function handle()
    {
        set_time_limit(0);
        $state = $this->option('state');
        if (empty($state)){
            dd("未有指定用户类型");
        }

        $log_data = "merge_6_data";
        $user_ids = User::where("state",$state)->orderBy('last_logged_at')->get()->pluck('id')->toArray();

        foreach ($user_ids as $user_id){
            $this->log_data = "merge_6_data_" .$user_id;
            $this->line("开始为{$user_id}追溯大宗上架时间");

            DB::beginTransaction();
            try {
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

                    //默认时间
                    $bulkBoxItem->put_on_at = $bulkBoxItem->created_at;

                    // 如果存在 $log，则为大转小
                    if ($log) {
                        $this->line(" 批次{$bulkBoxItem->id} 由小包转换而来，开始查找小包的上架时间");
                        $commodity_id = $this->getCommodityFromLog($log,$bulkBoxItem->commodity->SKU);
                        if ($commodity_id == null){
                            $this->line("批次{$bulkBoxItem->id} 找不到对应的小包产品,无法追溯,跳过");
                            continue;
                        }
                        $inventoryLogs = $this->getInvtoryLog($commodity_id,$log->warehouse_id,$fromTime);
                        $logsCount = $inventoryLogs->count();
                        $this->line("在{$fromTime} 之前，找到 {$logsCount} 条记录");
                        if ($logsCount == 0){
                            $this->line("记录为0,无法追溯 $commodity_id,{$log->warehouse_id},{$fromTime}");
                            continue;
                        }
                        $batchArray = [];
                        //依次执行上架和下载操作，即还原批次
                        foreach ($inventoryLogs as $index => $inventoryLog){
                            $this->line("增减批次({$inventoryLog->id}) => $index / $logsCount");
                            $batchArray = $this->changeStorageCount($inventoryLog, $batchArray);
                        }
                        $this->line("还原的批次为" . json_encode($batchArray));
                        if (count($batchArray) == 0){
                            $this->warn("还原的批次数量为0".json_encode($inventoryLogs));
                            continue;
                        }
                        $put_on_at = null;
                        foreach ($batchArray as $index => $batchItem){
                            if ($batchItem['mounted_count'] == 0 && $index != count($batchArray) - 1 ){
                                continue;
                            }
                            $put_on_at = $batchItem['created_at'];
                        }
                        if ($put_on_at){
                            $this->line("批次{$bulkBoxItem->id}追溯到上架时间为{$put_on_at}");
                            $bulkBoxItem->put_on_at = $put_on_at;
                        }
                    }

                    Helper::writeLog($log_data, $bulkBoxItem);
                    $bulkBoxItem->save();
                }
                DB::commit();
            } catch (QueryException $e) {
                DB::rollBack();
                $this->warn("{$user_id} 追溯异常，已还原数据". $e->getMessage());
                dd($e);
            }
            $this->line("用户{$user_id}追溯大宗上架时间完成");
        }
    }

    private function changeStorageCount($log, $batchArray)
    {
        // 如果是上架，在为 batchArray 新增批次
        if ($log->addQuantity > 0) {
            $batchArray[] = [
                'mounted_count' => $log->addQuantity,
                'created_at' => $log->created_at
            ];
            return $batchArray;
        }

        // 如果是下架，依次减去批次
        if ($log->deduceQuantity > 0) {
            return $this->deduceCount($log->deduceQuantity, $batchArray);
        }
    }

    public function deduceCount($deduceQuantity,$batchArr)
    {
        if (count($batchArr) == 0){
            Helper::writeLog("merge_5_proccess", "在这条扣减库存之前，没有入库记录，无法追溯，跳过");
            return [];
        }
        foreach ($batchArr as $index => &$item){
            if ($item['mounted_count'] == 0){
                continue;
            }
            $leftCount = $deduceQuantity  > $item['mounted_count'] ? $deduceQuantity - $item['mounted_count'] : 0;
            //当前批次剩余数量，如果不够扣，则为0了，继续扣下一批
            $item['mounted_count'] =  $deduceQuantity  > $item['mounted_count'] ? 0 : $item['mounted_count'] - $deduceQuantity;
            $this->line("当前数量{$item['mounted_count']}：减去数量 {$deduceQuantity}, 剩余数量 {$leftCount}");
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
