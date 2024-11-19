<?php

namespace App\Console\Commands\Ones\CommodityMergeEnd;

use App\BulkCommodityDiscard;
use App\BulkCommodityWarehouse;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkOutboundOrderDeliveryTempBox;
use App\BulkOutboundOrderDeliveryTempItem;
use App\BulkStorageBoxItem;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehouseStorage;
use App\ChargeDetail;
use App\CommodityDiscard;
use App\CommodityPlan;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Helper;
use App\InventoryLog;
use App\Models\RobotOrderJobTask;
use App\Models\RobotPutawayJobTask;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\WarehouseStocktakeRecommendStorageLog;
use App\ReturnPlanEntryBoxItem;
use App\Services\SnowflakeService;
use App\WarehouseStorageBox;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\InboundOrderStocktakeItem;
use App\WarehouseEntryBoxItem;
use App\DataScopePermission;
use App\WarehouseInventoryLog;
use App\PutawayWarehouseCommodityBatch;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TempFixInventryData extends Command
{
    protected $signature = 'ones:commodity-merge-end:temp-fix-inventory-data';

    protected $description = '临时修复灰度数据出入库日志脏数据问题';


    public function handle()
    {
        DB::transaction(function () {
            // 由于此阶段 数据库表在频繁变动当中，所以用直接查询sql的形式来进行查询与修改
            // 首先拿取所有唯一产品
//            $uniques = Cache::rememberForever('unique_local_test', function () {
            $uniques = collect();
            DB::table('unique_commodities')
                ->orderBy('id')
                ->chunkById(5000, function ($chunk) use (&$uniques) {
                    $uniques = $uniques->merge($chunk);
                });
//                return $uniques;
//            });

            $this->info('唯一产品表查询完毕');

//            $plans = Cache::rememberForever('plan_local_test', function () {
            $plans = DB::table('commodity_plans')
                ->get();
//                return $plans;
//            });
            $this->info('计划表查询完毕');

//            $commodities = Cache::rememberForever('commodities_local_test', function () {
            $commodities = collect();
            DB::table('v2_commodities')
                ->orderBy('id')
                ->chunkById(5000, function ($chunk) use (&$commodities) {
                    $commodities = $commodities->merge($chunk);
                });
//                return $commodities;
//            });
            $this->info('v2产品表查询完毕');

            // 创建一下索引
            $planForToCommodityId = $plans->groupBy('to_commodity_id');
            $planForFromCommodityId = $plans->groupBy('from_commodity_id');
            $commodityForUnique = $commodities->groupBy('unique_commodity_id');

            $bar = $this->output->createProgressBar($uniques->count());

            // 拿取需要处理的唯一产品，只处理合并计划和修改计划的产品，其他计划不需要额外处理
            $uniques->each(function ($unique) use ($planForToCommodityId, $commodityForUnique, $planForFromCommodityId, &$bar) {
                $bar->advance();
                if (empty($planForToCommodityId[$unique->id])) {
                    // 反向找一下看看是否存在
                    if (empty($commodityForUnique[$unique->id])) {
//                        if (is_null($unique->deleted_at)) {
                            // 如果没有找到对应v2产品，并且唯一产品是正常的没有删除的情况的话，报错
//                            throw new LogicException('唯一产品：' . $unique->id . '；没有合并计划，也没有v2产品对应');
//                        }
                        // 已经被删除的话，正常跳过
                        return;
                    }
                    $firstCommodity = $commodityForUnique[$unique->id]->first();
                    // 再去看下合并计划表
                    if (empty($planForFromCommodityId[$firstCommodity->id])) {
                        // 正常创建出来的，不处理
                        // 这里要看下， 如果是正常创建的话，但是有两个以上的产品的话，那就说明执行过大小转换了，还是要处理
                        if ($commodityForUnique[$unique->id]->count() == 1) {
                            return;
                        }
                    } else {
                        $planGroup = $planForFromCommodityId[$firstCommodity->id];
                        if (!in_array($planGroup->first()->plan_type, [CommodityPlan::PLAN_TYPE_MERGE, CommodityPlan::PLAN_TYPE_MODIFY, CommodityPlan::PLAN_TYPE_PRESERVE])) {
                            return;
                        }
                    }
                } else {
                    $planGroup = $planForToCommodityId[$unique->id];
                    if (!$planGroup->whereIn('plan_type', [
                        // 保留也要处理，一些产品在保留之后进行了大转小或者小转大，这种也需要处理
                        CommodityPlan::PLAN_TYPE_MERGE, CommodityPlan::PLAN_TYPE_MODIFY, CommodityPlan::PLAN_TYPE_PRESERVE
                    ])->first()) {
                        // 如果不是这三种计划的产品，那么则不处理
                        return;
                    }
                }

                // 开始正式进行处理
                if (empty($commodityForUnique[$unique->id])) {
                    if (!is_null($unique->deleted_at)) {
                        // 如果已经被删除了，那么正常跳过
                        return;
                    }
                    throw new LogicException('唯一产品：' . $unique->id . '；没有找到对应的v2产品。');
                }
                Helper::writeLog('commodity-merge-end-command', '开始处理唯一产品：' . $unique->id);

                $planType = '';
                $plan = null;
                if (!empty($planForToCommodityId[$unique->id])) {
                    $plan = $planForToCommodityId[$unique->id];
                    $planType = $plan->first()->plan_type;
                }
                if (!$plan) {
                    if (!empty($planForFromCommodityId[$unique->id])) {
                        $plan = $planForFromCommodityId[$unique->id];
                        $planType = $plan->first()->plan_type;
                    }
                }
                // 如果是保留计划， 那么看下对应的v2产品有几个，如果只有一个则跳过不处理
                if ($planType == CommodityPlan::PLAN_TYPE_PRESERVE && $commodityForUnique[$unique->id]->count() == 1) {
                    return;
                }
                $this->warn('开始处理唯一产品：' . $unique->id . '；计划类型：' . $planType);

                $commodityForUnique[$unique->id]->each(function ($commodity) use ($unique, $planType) {
                    if ($planType) {
                        if ($planType == CommodityPlan::PLAN_TYPE_MERGE) {
                            // 提过已经被删除的产品
                            if (!is_null($commodity->deleted_at)) {
                                return;
                            }
                        }
                    }
                    Helper::writeLog('commodity-merge-end-command', '开始处理唯一产品对应v2产品：' . $commodity->id);
                    $this->info('开始处理唯一产品对应v2产品：' . $commodity->id);
                    $this->handleCommodity($commodity, $unique);
                });
            });
            echo PHP_EOL;
            $this->info('处理完毕');
        });
    }

    private function handleCommodity($commodity, $uniqueCommodity)
    {
        switch ($commodity->data_type) {
            case 'commodity':
                // 按照小包来处理
                $this->smallWork($commodity, $uniqueCommodity);
                break;
            case 'bulk_commodity':
                // 按照大宗来处理
                $this->bulkWork($commodity, $uniqueCommodity);
                break;
            default:
                // 直接报错
                throw new LogicException('v2产品：' . $commodity->id . '；data_type 无法识别');
        }
    }

    private function handleInveotry($oldCommodity, $newCommodity, $event, $changeMethod, $dataType)
    {
        $oldCommodityId = $oldCommodity->id;

        // 替换出入库日志老的产品id替换为新的产品id
        WarehouseInventoryLog::query()
            ->where('commodity_id', $oldCommodityId)
            ->update([
                'commodity_id' => $newCommodity->id
            ]);
    }

    private function smallWork($commodity, $newCommodity)
    {
        Helper::writeLog('commodity-merge-end-command', 'v2产品：' . $commodity->id . '；进入小包处理流程，准备批量替换表数据');
        Helper::writeLog('commodity-merge-end-command', 'v2产品：' . $commodity->id . '；开始处理出入库日志');
        $this->info('v2产品：' . $commodity->id . '；进入小包处理流程，准备批量替换表数据');
        $this->info('v2产品：' . $commodity->id . '；开始处理出入库日志');

        $this->handleInveotry($commodity, $newCommodity, InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, 'commodity');
    }

    private function bulkWork($bulkCommodity, $newBulkCommodity)
    {
        Helper::writeLog('commodity-merge-end-command', 'v2产品：' . $bulkCommodity->id . '；进入大宗处理流程，准备批量替换表数据');
        Helper::writeLog('commodity-merge-end-command', 'v2产品：' . $bulkCommodity->id . '；开始处理出入库日志');
        $this->info('v2产品：' . $bulkCommodity->id . '；进入大宗处理流程，准备批量替换表数据');
        $this->info('v2产品：' . $bulkCommodity->id . '；开始处理出入库日志');

        $this->handleInveotry($bulkCommodity, $newBulkCommodity, InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, 'bulk_commodity');
    }
}
