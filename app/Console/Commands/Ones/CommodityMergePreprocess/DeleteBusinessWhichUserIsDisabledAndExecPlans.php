<?php

namespace App\Console\Commands\Ones\CommodityMergePreprocess;

use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\CommodityPlan;
use App\Helper;
use App\Models\WarehouseStorageTask;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryError;
use App\Services\CommodityMerge\BaseData;
use App\Services\CommodityMerge\CheckBuCommodityStatus;
use App\WarehouseEntry;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DeleteBusinessWhichUserIsDisabledAndExecPlans extends Command
{
    use ConfirmableTrait;

    protected $signature = 'ones:commodityMergePreprocess:delete-business-which-user-is-disabled-and-exec-plans {--save=0}';
    protected $description = '删除已禁用客户等待完成的业务，并执行「等待业务完成」的计划」';

    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $save = (int)$this->option('save');
        if (1 == $save) {
            $this->handelMsg('保存数据');
        } else {
            $this->handelMsg('不保存数据');
        }

        // 限制使用4G内存
        ini_set('memory_limit', '4G');

        // 处理前已禁用客户「等待业务完成」的删除计划总数
        $beforeWaitingForBusinessEndPlansCount = CommodityPlan::query()
            ->whereHas('user', function (Builder $query) {
                $query->where('state', 'disabled');
            })
            ->where('state', CommodityPlan::STATE_WAITING_FOR_BUSINESS_END)
            ->where('plan_type', CommodityPlan::PLAN_TYPE_DELETE)
            ->count();
        $this->handelMsg('处理前已禁用客户「等待业务完成」的删除计划总数：' . $beforeWaitingForBusinessEndPlansCount);

        // 软删有等待业务完成计划的禁用客户的所有业务
        $userIds = CommodityPlan::query()
            ->whereHas('user', function (Builder $query) {
                $query->where('state', 'disabled');
            })
            ->where('state', CommodityPlan::STATE_WAITING_FOR_BUSINESS_END)
            ->where('plan_type', CommodityPlan::PLAN_TYPE_DELETE)
            ->groupBy('user_id')
            ->pluck('user_id')
            ->toArray();

        $this->handelMsg('存在「等待业务完成」的删除处理计划的已禁用客户id:' . json_encode($userIds));

        // 查询计划的待处理业务
        $businessTypes = array_values(BaseData::getModelList());
        foreach ($businessTypes as $businessType) {
            $this->handelMsg('删除已禁用客户的 ' . $businessType . ' 业务');
            if (1 == $save) {
                switch ($businessType) {
                    case 'warehouse-entry':
                        // 删除除已上架和删除以外的其他状态的头程单
                        WarehouseEntry::query()
                            ->whereIn('user_id', $userIds)
                            ->whereNotIn('state', [WarehouseEntry::STATE_ON_SHELVES, WarehouseEntry::SHOW_STATE_DELETED])
                            ->delete();
                        break;
                    case 'bulk-warehouse-entry':
                        // 删除除已上架和删除以外的其他状态的大宗头程单
                        BulkWarehouseEntry::query()
                            ->whereIn('user_id', $userIds)
                            ->whereNotIn('state', [WarehouseEntry::STATE_ON_SHELVES, WarehouseEntry::SHOW_STATE_DELETED])
                            ->delete();
                        break;
                    case 'outbound':
                        // 删除除已完成以外的其他状态的小包出库单
                        OutboundOrder::query()
                            ->whereIn('user_id', $userIds)
                            ->whereNotIn('state', [OutboundOrder::STATE_FINISHED])
                            ->delete();
                        break;
                    case 'bulk-outbound':
                        // 删除除已完成以外的其他状态的大宗出库单
                        BulkOutboundOrder::query()
                            ->whereIn('user_id', $userIds)
                            ->whereNotIn('state', [OutboundOrder::STATE_FINISHED])
                            ->delete();
                        break;
                    case 'task':
                        WarehouseStorageTask::query()
                            ->whereIn('user_id', $userIds)
                            ->whereNotIn('status', [
                                WarehouseStorageTask::STATUS_CANCELED,
                                WarehouseStorageTask::STATUS_REJECTED,
                                WarehouseStorageTask::STATUS_FINISHED
                            ])
                            ->delete();
                        break;
                    case 'return-plan-order':
                        ReturnPlanEntry::query()
                            ->whereIn('user_id', $userIds)
                            ->whereNotIn('state', [
                                ReturnPlanEntry::STATE_CHECKED,
                                ReturnPlanEntry::SHOW_STATE_DELETED
                            ])
                            ->delete();
                        break;
                    case 'return-order':
                        ReturnOrder::query()
                            ->whereIn('user_id', $userIds)
                            ->whereNotIn('state', [
                                ReturnOrder::SHOW_STATE_DELETED,
                                ReturnOrder::STATE_FINISHED
                            ])
                            ->delete();
                        break;
                    case 'return-plan-entry-errors':
                        ReturnPlanEntryError::query()
                            ->whereIn('user_id', $userIds)
                            ->whereIn('state', [
                                // 只有等待换标属于在系统内
                                ReturnPlanEntryError::STATE_WAITING_FOR_BARCODE_CHANGE
                            ])
                            ->delete();
                        break;
                }
            }
        }

        $chunkNum = 200;
        $totalChunks = (int)ceil($beforeWaitingForBusinessEndPlansCount / $chunkNum);
        $progressBar = $this->output->createProgressBar($totalChunks);
        $progressBar->start();

        // 统计启用客户草稿状态的处理计划
        CommodityPlan::query()
            ->whereHas('user', function (Builder $query) {
                $query->where('state', 'disabled');
            })
            ->where('state', CommodityPlan::STATE_WAITING_FOR_BUSINESS_END)
            ->where('plan_type', CommodityPlan::PLAN_TYPE_DELETE)
            ->chunkById($chunkNum, function ($plans) use ($progressBar, $save) {
                foreach ($plans as $plan) {
                    $this->handelMsg('开始处理计划：' . $plan->id);
                    if (1 == $save) {
                        DB::transaction(function () use ($plan) {
                            // 先把计划变为处理中
                            $plan->state = CommodityPlan::STATE_PROCESSING;
                            $plan->save();
                            $this->confirmPlan($plan);
                        });
                    }
                    $this->handelMsg('计划处理完成：' . $plan->id);
                }
                $progressBar->advance();
            });

        // 处理后已禁用客户「等待业务完成」的删除计划总数
        $afterWaitingForBusinessEndPlansCount = CommodityPlan::query()
            ->whereHas('user', function (Builder $query) {
                $query->where('state', 'disabled');
            })
            ->where('state', CommodityPlan::STATE_WAITING_FOR_BUSINESS_END)
            ->where('plan_type', CommodityPlan::PLAN_TYPE_DELETE)
            ->count();
        $this->handelMsg('处理后已禁用客户「等待业务完成」的删除计划总数：' . $afterWaitingForBusinessEndPlansCount);

        $progressBar->finish();
        if (0 == $afterWaitingForBusinessEndPlansCount) {
            $this->handelMsg('所有已禁用客户「等待业务完成」的删除计划确认完成');
        } else {
            $this->handelMsg('未能确认已禁用客户「等待业务完成」的删除计划数：' . $afterWaitingForBusinessEndPlansCount, 'error');
        }
    }

    private function handelMsg(string $msg, string $type = 'info', $output = true)
    {
        if ($output) {
            if ('info' == $type) {
                $this->info($msg);
            } else {
                $this->error($msg);
            }
        }

        Helper::WriteLog('commodity-merge-pre-process-delete-business-which-user-is-disabled-and-exec-plans', $msg);
    }

    private function confirmPlan(CommodityPlan $plan)
    {
        if (CommodityPlan::STATE_DRAFT == $plan->state) {
            // 确认计划
            $plan->state = CommodityPlan::STATE_PROCESSING;
            // 确认时，把来源商品的 unique_commodity_id 更新为处理计划的 to_commodity_id
            $fromCommodity = $plan->fromCommodity;
            $fromCommodity->unique_commodity_id = $plan->to_commodity_id;
            $fromCommodity->save();
            $plan->save();
        }

        if (CommodityPlan::STATE_PROCESSING == $plan->state) {
            // 检测产品占用情况
            $checkManager = new CheckBuCommodityStatus($plan->from_commodity_id);
            // 如果有业务占据，把计划更新为「等待业务完成状态」
            if ($checkManager->checkAll()) {
                $plan->state = CommodityPlan::STATE_WAITING_FOR_BUSINESS_END;
                $plan->save();
            } else {
                // 没有业务占据则执行计划
                $plan->runMerge();
            }
        }
    }
}
