<?php

namespace App\Console\Commands\Sys\CommodityMerge\Statisical;

use App\Commodity;
use App\CommodityPlan;
use App\Helper;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\Feishu;
use App\User;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CommodityMergeProgress extends Command
{
    protected $signature = "sys:commodity-merge:statistical:commodity-merge-progress";

    protected $description = '每日产品合并进度统计，包含总体进度统计，以及每个用户进度统计';

    public function handle()
    {
        $sendStr = '【产品合并-每日合并进度汇总】' . PHP_EOL;
        // 查找已经提交的合并计划SKU总数
        $commodityPlan = CommodityPlan::query()
            ->whereNotNull('from_SKU')
            ->where('state', '!=', CommodityPlan::STATE_DELETED)
            ->get();
        // 计算剩余需要合并的数量
        $commodity = Commodity::query()
            ->withoutGlobalScope(DataTypeScope::class)
            ->whereRaw('
                (
                    (user_id, "SKU") IN (
                        SELECT user_id, "SKU"
                        FROM v2_commodities
                        WHERE deleted_at IS NULL
                        GROUP BY user_id, "SKU"
                        HAVING COUNT(*) > 1
                    )
                    OR (user_id, "barCode") IN (
                        SELECT user_id, "barCode"
                        FROM v2_commodities
                        WHERE deleted_at IS NULL
                        GROUP BY user_id, "barCode"
                        HAVING COUNT(*) > 1
                    )
                    OR  "SKU" IN (
                        SELECT "SKU"
                        FROM "v2_commodities" vc1
                        WHERE vc1.deleted_at IS NULL
                        GROUP BY "SKU"
                        HAVING COUNT(DISTINCT vc1.user_id) > 1
                    )
                    OR  "barCode" IN (
                        SELECT "barCode"
                        FROM "v2_commodities" vc2
                        WHERE vc2.deleted_at IS NULL
                        GROUP BY "barCode"
                        HAVING COUNT(DISTINCT vc2.user_id) > 1
                    )
                )
            ')
            ->whereNull('unique_commodity_id')
            ->whereDoesntHave('commodityPlan')
            ->get()
            ->unique(function ($item) {
                return $item['SKU'] . ' - ' . $item['user_id'];
            });
        $commodityPlanForFromSKU = $commodityPlan->groupBy('from_SKU');
        $commodityNow = $commodity->filter(function ($item) use ($commodityPlanForFromSKU) {
            // 剔除极端情况下已经合并的产品
            if (empty($commodityPlanForFromSKU[$item->SKU])) {
                return true;
            }
            $exitsCount = $commodityPlanForFromSKU[$item->SKU]->filter(function ($item2) {
                return $item2->state == CommodityPlan::STATE_PROCESSED;
            })->count();
            return $exitsCount <= 0;
        });

        // 进行一下去重
        $commodityPlanUnique = $commodityPlan->unique(function ($item) {
            return $item['from_SKU'] . ' - ' . $item['user_id'];
        });
        // 剩余需要合并的SKU的数量
        $residueCount = $commodityNow->count();
        // 合并计划 SKU 数量
        $planCount = $commodityPlanUnique->count();
        // 已经完成的数量
        $okCount = $commodityPlanUnique->filter(function ($item) {
            return $item->state == CommodityPlan::STATE_PROCESSED;
        })->count();
        // 等待业务完成数量
        $waitCount = $commodityPlanUnique->filter(function ($item) {
            return $item->state == CommodityPlan::STATE_PROCESSING || $item->state == CommodityPlan::STATE_WAITING_FOR_BUSINESS_END;
        })->count();
        // 总的SKU数量
        $allCount = $planCount + $residueCount;

        $sendStr .= '剩余需要合并的SKU 数量：' . $residueCount . PHP_EOL;
        $sendStr .= '总计需要合并的SKU 数量：' . $allCount . PHP_EOL;
        $sendStr .= '等待业务完成准备合并的SKU 数量：' . $waitCount . PHP_EOL;
        $sendStr .= '已经合并的SKU 数量：' . $okCount . PHP_EOL;
        $sendStr .= '已经合并完成占比：' . round(($okCount / $allCount) * 100, 2) . '%' . PHP_EOL;
        $sendStr .= '等待业务加上已经合并完成占比：' . round((($okCount + $waitCount) / $allCount) * 100, 2) . '%' . PHP_EOL;

        // 开始处理每个用户的合并情况
        $allUserIds = $commodity->pluck('user_id')->unique()->toArray();
        $allUserIds2 = $commodityPlanUnique->pluck('user_id')->unique()->toArray();
        $allUserIds = array_merge($allUserIds, $allUserIds2);
        $allUserIds = collect($allUserIds)->unique()->toArray();
        $allUserIds = array_values($allUserIds);

        // 获取所有用户信息
        $userPanelList = app('user_panel')->getUsers($allUserIds, null, Warehouse::CURRENCY_USD);

        $commodityPlanUniqueForUserId = $commodityPlanUnique->groupBy('user_id');
        $commodityNowForUserId = $commodityNow->groupBy('user_id');

        $userMergeProgressTable = "用户ID,用户状态,剩余需要合并的SKU数量,总计需要合并的SKU数量,等待业务完成准备合并的SKU数量,已经合并的SKU数量,合并完成占比(%),等待业务加上合并完成占比(%)" . PHP_EOL;
        foreach ($allUserIds as $userId) {
            $user = null;
            // 获取对应用户信息
            foreach ($userPanelList as $panel) {
                if ($panel['id'] == $userId) {
                    $user = $panel;
                    break;
                }
            }
            // 每个用户挨着查询
            // 拿取需要合并的SKU数量
            $userResidueSkuCount = 0;
            if (!empty($commodityNowForUserId[$userId])) {
                $userResidueSkuCount = $commodityNowForUserId[$userId]->count();
            }

            $userPlanCount = 0;
            $userOkCount = 0;
            $userWaitCount = 0;
            if (!empty($commodityPlanUniqueForUserId[$userId])) {
                // 拿取每个用户已经合并的数量
                $userPlanCount = $commodityPlanUniqueForUserId[$userId]->count();
                // 已经完成的数量
                $userOkCount = $commodityPlanUniqueForUserId[$userId]->filter(function ($item) {
                    return $item->state == CommodityPlan::STATE_PROCESSED;
                })->count();
                // 等待业务完成数量
                $userWaitCount = $commodityPlanUniqueForUserId[$userId]->filter(function ($item) {
                    return $item->state == CommodityPlan::STATE_PROCESSING || $item->state == CommodityPlan::STATE_WAITING_FOR_BUSINESS_END;
                })->count();
            }
            // 总的SKU数量
            $userAllCount = $userPlanCount + $userResidueSkuCount;

            // 制作表格数据
            $userMergeProgressTable .= vsprintf("%s,%s,%s,%s,%s,%s,%s,%s", [
                $userId,
                $user['status'] ?? '用户未查找到',
                $userResidueSkuCount,
                $userAllCount,
                $userWaitCount,
                $userOkCount,
                $userAllCount == 0 ? 0 : round(($userOkCount / $userAllCount) * 100, 2),
                $userAllCount == 0 ? 0 : round((($userOkCount + $userWaitCount) / $userAllCount) * 100, 2)
            ]);
            $userMergeProgressTable .= PHP_EOL;
        }

        $uuid = Str::uuid();
        $tableName = now()->format('Y-m-d') . '-用户合并进度报告' . $uuid . '.csv';
        $path = storage_path($tableName);
        // 防止文件已经存在
        if (file_exists($path)) {
            unlink($path);
        }
        // 制作表格
        file_put_contents($path, $userMergeProgressTable);
        // 上传oss
        $year = now()->format('Y');
        $month = now()->format('m');
        $ossUrl = Helper::uploadOss($path, "csv-file/commodity-merge/{$year}/{$month}/" . $tableName, 'text/csv');
        $ossUrl = Helper::ossUrl($ossUrl);

        $sendStr .= PHP_EOL . '请前往以下链接下载所有用户的合并进度统计报告：' . PHP_EOL;
        $sendStr .= $ossUrl;
        $this->info($sendStr);

        Feishu::sendNotifyText($sendStr);
    }
}
