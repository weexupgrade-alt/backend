<?php

namespace App\Console\Commands\Charge20_Init;

use App\InventoryLog;

class Helper
{
    public static function retrospect($commodityId, $warehouse_id, $before){
        $logs = InventoryLog::where('warehouse_id', $warehouse_id)
            ->where("commodityId", $commodityId)
            ->where('created_at', '<=', $before)
            ->latest("id")->get()->toArray();
        $calc_logs = [];  //截取的用来还原的数组

        if (count($logs) == 0 ){
            return [];
        }

        //如果最新的记录产生后，total_quantity 为0，那么表示更早之前的数据都已经出库完了，无需追溯了
        if ($logs[0]['afterQuantity'] == 0 && $logs[0]['total_quantity'] == 0){
            \App\Helper::writeLog("recover-putonat", "最新库存为0，无需追溯");
            \App\Helper::writeLog("recover-putonat", $logs);
            return [
                [
                    'warehouse_id' => $warehouse_id,
                    'commodity_id' => $commodityId,
                    'count' => $logs[0]['addQuantity'],
                    'put_on_at' => $logs[0]['created_at']
                ]
            ]; //返回最新的时间，如果小转大需要追溯小包的时间的话
        }

        foreach ($logs as $key => $log){
            if ($log['total_quantity'] == 0){ //如果是出库之后，总数量为0，则这一条记录不追溯
                $calc_logs = array_slice($logs,0,$key);
                break;
            }
            if ($log['total_quantity'] == $log['addQuantity']){  //如果总数量刚好等于入库数量，则说明更早的一条记录总数量为0，则追溯这条记录
                $calc_logs = array_slice($logs,0,$key + 1);
                break;
            }
        }

        if (empty($calc_logs)){
            //todo: 如何处理 ？
            \App\Helper::writeLog("recover-putonat", "追溯不到最近为0的记录");
            \App\Helper::writeLog("recover-putonat", $logs);
            return [];
        }else{
            \App\Helper::writeLog("recover-putonat", "追溯到最近为0的记录");
            \App\Helper::writeLog("recover-putonat", $calc_logs);
        }
        $putOnAtBatch = []; //上架批次数组
        $calc_logs = array_reverse($calc_logs);
        foreach ($calc_logs as $log){
            if ($log['addQuantity'] > 0){
                $putOnAtBatch[] = [  //如果是上架，往上架批次数组中依次写入
                    'warehouse_id' => $warehouse_id,
                    'commodity_id' => $commodityId,
                    'count' => $log['addQuantity'],
                    'put_on_at' => $log['created_at']
                ];
            }else{ //如果下架，往批次数组中依次减去，如果某一项为0，则删除某一项记录
                if (count($putOnAtBatch) == 0){
                    //如果发生此情况，则数据有异常，记录一下
                    \App\Helper::writeLog("recover-putonat", "上架批次数量为0");
                    \App\Helper::writeLog("recover-putonat", $calc_logs);
                    break;
                }

                $needDeduce = $log['deduceQuantity'];
                foreach ($putOnAtBatch as $key => $putOnAtRecord){
                    if ($putOnAtRecord['count'] >= $needDeduce){
                        $putOnAtRecord['count'] -= $needDeduce;
                        $needDeduce = 0;
                    }else{
                        $putOnAtRecord['count'] = 0;
                        $needDeduce = $needDeduce - $putOnAtRecord['count'];
                    }
                    //如果某个批次数量减为0了，则删除该批次
                    if ($putOnAtRecord['count'] == 0){
                        array_splice($putOnAtRecord, $key,1);
                    }
                }
            }
        }
        \App\Helper::writeLog("recover-putonat", "成功追溯到记录");
        \App\Helper::writeLog("recover-putonat", $putOnAtBatch);
        return $putOnAtBatch;
    }
}
