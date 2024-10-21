<?php

namespace App\Console\Commands\Sys\CommodityMerge;

use App\Commodity;
use App\CommodityPlan;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\Feishu;
use App\UniqueCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckMergeResult extends Command
{
    protected $signature = "sys:commodity-merge:check-merge-result {--sendFeishu=0}";

    protected $description = '检查产品合并结果，保证结果的可用性';

    /**
     * 跳过检测的产品id，此跳过id是大宗产品ID，因为大转小barCode不相同的原因，额外排除掉
     */
    public $skipBulkIds = [
        '637990623982522368', '613959611954892800', '613959612248494080', '504940519793758208', '560620234483044352',
        '547595108854403072', '547595109210918912', '592219445607403520', '630670454608236544', '630670455199633408',
        '630670456663445504', '630670457246453760', '633307731163484160', '630670456386621440', '628560528884764672',
        '617930419412799488', '608551723463741440', '644450720938070016', '664017238340276224', '642974278110810112',
        '662220794272813056', '639719859546099712', '640378824814628864', '639720370533961728', '645875916316217344',
        '612836727903621120', '612847012307668992', '551957508764340224', '641880974413664256', '621556810570141696',
        '613566304099635200', '517887012980789248', '526688736776425472', '552417644972740608', '600633011997904896',
        '637140363324297216', '600633005219909632', '600633009762340864', '600149903494221824', '600155663171194880',
        '576286874830770176', '644864720200929280', '644864719836024832', '644864720825880576', '638314625271730176',
        '631679752289259520', '634298017209520128', '655965521518399488', '471941857207783424', '652691632063385600',
        '630670454251720704', '97173', '405973039679934464', '471941870562447360', '648419875773091840', '641880496040710144',
    ];

    public $isFeishu = 0;

    public $infoSend = [];

    public function handle()
    {
        $this->isFeishu = $this->option('sendFeishu');

        // 首先给所有需要验证的数据拿出来
        // 产品表
        $commodity = Commodity::query()
            ->withoutGlobalScope(DataTypeScope::class)
            ->withTrashed()
            ->setEagerLoads([]) // 什么都不加载，节约性能
            ->get();
        $this->info('commodity 表数据查找完毕');
        // 合并计划表
        $commodityPlan = CommodityPlan::query()
            ->withTrashed()
            ->setEagerLoads([]) // 什么都不加载，节约性能
            ->get();
        $this->info('commodityPlan 表数据查找完毕');
        // 唯一产品表
        $uniqueCommodity = UniqueCommodity::query()
            ->withTrashed()
            ->setEagerLoads([]) // 什么都不加载，节约性能
            ->get();
        $this->info('uniqueCommodity 表数据查找完毕');

        // 检查结果
        $result = [
            '** 【产品预合并最终结果可用性检测1】 **'
        ];
        $this->infoSend = [
            '** 【产品预合并最终结果可用性检测1可接受情况】 **'
        ];

        $this->info('开始执行通用性检查');
        $commonResult = $this->commonCheck($commodity, $commodityPlan, $uniqueCommodity);
        $result = array_merge($result, $commonResult);
        $this->info('通用性检查执行完毕');

        if (count($result) > 1) {
            // 出现错误了
            $errMsg = implode(PHP_EOL, $result);

            if ($this->isFeishu == 1) {
                Feishu::sendNotifyText($errMsg, Feishu::LEVEL_ERROR);
            } else {
                print_r($result);
            }
        }

        /** @psalm-suppress TypeDoesNotContainType */
        if (count($this->infoSend) > 1) {
            /** @psalm-suppress NoValue */
            $errMsg = implode(PHP_EOL, $this->infoSend);

            if ($this->isFeishu == 1) {
                Feishu::sendNotifyText($errMsg, Feishu::LEVEL_INFO);
            } else {
                print_r($this->infoSend);
            }
        }
    }

    public function commonCheck($commodity, $commodityPlan, $uniqueCommodity)
    {
        // 记录一下等待时间过长的业务， 拿取前 10条推送，太多的推送也不好
        $waitLog = [];
        $errorLog = [];
        $this->info('通用性检查第一步');
        // 进行通用的检查，主要是从产品合并计划中开始的
        $commodityPlanForToIdMap = $commodityPlan->groupBy('to_commodity_id');
        $commodityPlanForFromIdMap = $commodityPlan->groupBy('from_commodity_id');
        $commodityForUniqueIdMap = $commodity->groupBy('unique_commodity_id');
        $uniqueCommodityForIdMap = $uniqueCommodity->groupBy('id');

        $uniqueCommodity->whereNull('deleted_at')
            ->each(function ($item) use (&$errorLog, $commodityPlanForToIdMap, $commodityForUniqueIdMap) {
                // 5. 唯一产品必须出现在 commodity_plan 产品计划表的 to_commodity_id
                $uniqueId = $item->id;
                if (empty($commodityPlanForToIdMap[$uniqueId])) {
                    // 如果在合并计划内没有找到，那么有可能是新创建的产品，找下v2产品表看下
                    if (empty($commodityForUniqueIdMap[$uniqueId])) {
                        $errorLog[] = vsprintf("唯一产品：%s，在合并计划表中数量为0，在v2产品中的数量也为0", [$item->id]);
                        return;
                    }
                    return;
                }
                // 如果唯一产品对应的产品计划没有执行完毕，那么跳过以下检查
                if (
                    $commodityPlanForToIdMap[$uniqueId]->filter(function ($item) {
                        return $item->state != CommodityPlan::STATE_PROCESSED;
                    })->count() > 0
                ) {
                    return;
                }

                if (empty($commodityForUniqueIdMap[$uniqueId])) {
                    $errorLog[] = vsprintf("唯一产品：%s，在合并计划中存在，但是在v2表中数量为0", [$uniqueId]);
                    return;
                }
                // 在 v2_commodities 表中与唯一产品对应的产品，每个 data_type 只能有一个（v2产品表的产品各项属性都相同）
                $commodityC = $commodityForUniqueIdMap[$uniqueId]->whereNull('deleted_at');
                $commodityCount = $commodityC->count();
                if ($commodityCount > 2) {
                    $errorLog[] = vsprintf("唯一产品：%s，在v2产品表中能够查询到超过2条未删除的数据", [$item->id]);
                    return;
                }
                if ($commodityCount == 2) {
                    // 如果只查出来了二个，那么必定要一个大宗一个小包
                    $bulkCommodity = $commodityC->firstWhere('data_type', 'bulk_commodity');
                    $smallCommodity = $commodityC->firstWhere('data_type', 'commodity');

                    if (!$bulkCommodity || !$smallCommodity) {
                        $errorLog[] = vsprintf("唯一产品：%s，在v2产品表中查询到2条数据，但是并不是一个大宗一个小包", [$item->id]);
                        return;
                    }
                    // 检测两个产品是否相同
                    if (!CheckMergeResult::checkCommoditySame($bulkCommodity, $smallCommodity)) {
                        // 正常检测
                        $nextCheck = false;
                        // 这里判断下， 如果只是尺寸重量不一致，那么看下是否是尺寸取整造成的。
                        // length, width, height, weight
                        $attributes = ['length', 'width', 'height', 'weight'];
                        foreach ($attributes as $attribute) {
                            $arrA = $bulkCommodity->toArray();
                            $arrB = $smallCommodity->toArray();

                            $valueA = $arrA[$attribute];
                            $valueB = $arrB[$attribute];

                            if (abs($valueA - $valueB) > 1) {
                                // 说明不是取整造成的, 那么要正常报错
                                $nextCheck = true;
                            }
                        }

                        if (!$nextCheck) {
                            // 看下是不是大转小 或者小转大造成的
                            $bulkAudits = DB::table('audits_2024')->where('auditable_id', $bulkCommodity->id)->orderBy('created_at')->first();
                            if ($bulkAudits) {
                                $url = $bulkAudits->url;
                                if (str_contains($url, 'change-type')) {
                                    // 直接跳过
                                    return ;
                                }
                            }

                            $smallAudits = DB::table('audits_2024')->where('auditable_id', $smallCommodity->id)->orderBy('created_at')->first();
                            if ($smallAudits) {
                                $url = $smallAudits->url;
                                if (str_contains($url, 'change-type')) {
                                    // 直接跳过
                                    return ;
                                }
                            }
                        }

                        // 另外这里有一些只需要推info的情况，手动编码加一下
                        $infoBulkIds = [
                            '664415592740163584', '662269099707076608',
                            '662553077404012544', '662243034678824960',
                            '413503949384060928', '471959746610597888',
                            '397978339542962176', '504940521635057664',
                            '413503958871576576', '397978335478681600',
                            '661499473213657088'
                        ];
                        if (in_array($bulkCommodity->id, $infoBulkIds)) {
                            $this->infoSend[] = vsprintf("大宗产品：%s，小包产品：%s，unique_commodity_id 相同，v2产品表字段数据不相同", [$bulkCommodity->id, $smallCommodity->id]);
                            return;
                        }
                        if (!in_array($bulkCommodity->id, $this->skipBulkIds)) {
                            $errorLog[] = vsprintf("大宗产品：%s，小包产品：%s，unique_commodity_id 相同，v2产品表字段数据不相同", [$bulkCommodity->id, $smallCommodity->id]);
                        }
                    }
                }
            });

        $this->info('通用性检查第二步');
        $commodityPlan->where('state', 'CommodityPlan::STATE_PROCESSED')
            ->each(function ($plan) use (&$errorLog, &$waitLog, $uniqueCommodityForIdMap) {
                //  4. 合并计划表，通过 to_commodity_id 去查询唯一产品表，必定可以找到唯一产品
                if (empty($uniqueCommodityForIdMap[$plan->to_commodity_id])) {
                    $errorLog[] = vsprintf("合并计划：%s, to_commodity_id：%s，在唯一表中查询不到数据", [$plan->id, $plan->to_commodity_id]);
                }

                // 3. 合并计划表，长时间卡在草稿或者 等待业务完成状态的产品计划
                // 如果 处于草稿 或者 等待业务状态的时间超过 24小时进行一个推送
                if (in_array($plan->state, [CommodityPlan::STATE_DRAFT, CommodityPlan::STATE_WAITING_FOR_BUSINESS_END])) {
                    $updatedAt = $plan->updated_at;
                    if (now()->diffInHours($updatedAt) > 24) {
                        $waitLog[] = [
                            'diff' => now()->diffInHours($updatedAt),
                            'id' => $plan->id,
                            'state' => $plan->state
                        ];
                    }
                }
            });

        $this->info('通用性检查第三步');
        // 处理一下 $waitLog， 只拿取 diff 最大的前10条记录
        if (count($waitLog) > 0) {
            usort($waitLog, function ($a, $b) {
                return $b['diff'] <=> $a['diff'];
            });
            $waitLog = array_slice($waitLog, 0, 10);
            foreach ($waitLog as $log) {
                $errorLog[] = vsprintf("合并计划：%s, 处于 %s 状态 已经过去了 %s 小时，请调查员注意", [$log['id'], $log['state'], $log['diff']]);
            }
        }

        $this->info('通用性检查第四步');
        $commodityPlan->where('state', CommodityPlan::STATE_PROCESSED)
            ->whereNull('deleted_at')
            ->groupBy('from_commodity_id')
            ->filter(function ($items) {
                return $items->count() > 1;
            })
            ->each(function ($items) use (&$errorLog) {
                // 记录错误，
                $errorLog[] = vsprintf("合并计划：%s, from_commodity_id 相同", [
                    $items->pluck('id')->implode(' | ')
                ]);
            });

        $this->info('通用性检查第五步');
        // 1. 合并计划表，相关计划应该保持状态相同（要么都是草稿， 要么都是已处理）
        $commodityPlan->where('state', '!=', CommodityPlan::STATE_DELETED)
            ->groupBy('to_commodity_id')
            ->filter(function ($items) {
                return $items->count() > 1;
            })
            ->each(function ($items) use (&$errorLog) {
                // 这里要看下如果已经有已完成的计划，那么已完成的计划数量要等于自身的数量
                $okCount = $items->where('state', CommodityPlan::STATE_PROCESSED)->count();
                if ($okCount > 0 && $okCount != $items->count()) {
                    $errorLog[] = vsprintf("合并计划：%s, 有已完成但是还有其他状态", [
                        $items->pluck('id')->implode(' | ')
                    ]);
                }
            });


        $this->info('通用性检查第六步');
        //   1. 不能存在相同SKU和barCode的产品
        $uniqueCommodity->filter(function ($item) {
            return is_null($item->deleted_at);
        })
            ->groupBy('SKU')
            ->filter(function ($items) {
                return $items->count() > 1;
            })
            ->each(function ($items) use (&$errorLog) {
                // 记录错误，
                $errorLog[] = vsprintf("唯一产品表：%s, SKU 相同", [
                    $items->pluck('id')->implode(' | ')
                ]);
            });
        $uniqueCommodity->filter(function ($item) {
            return is_null($item->deleted_at);
        })
            ->groupBy('barCode')
            ->filter(function ($items) {
                return $items->count() > 1;
            })
            ->each(function ($items) use (&$errorLog) {
                // 记录错误，
                $errorLog[] = vsprintf("唯一产品表：%s, barCode 相同", [
                    $items->pluck('id')->implode(' | ')
                ]);
            });

        $this->info('通用性检查第七步');
        //   2. 在 v2_commoities 表中通过 unique_commodity_id 指向唯一产品表的产品，必须具有相同的SKU与条码，其余所有属性都应该相同
        $commodity->whereNotNull('unique_commodity_id')
            ->each(function ($c) use (&$errorLog, $uniqueCommodityForIdMap, $commodityPlanForToIdMap, $commodityPlanForFromIdMap) {
                // 查看下自身的合并计划是否已经完成，如果没有完成不考虑
                if (empty($commodityPlanForFromIdMap[$c->id])) {
                    return;
                }
                // 产品计划没有合并完 就跳过
                if ($commodityPlanForFromIdMap[$c->id]->firstWhere('state', '!=', CommodityPlan::STATE_PROCESSED)) {
                    return;
                }

                // 去唯一产品表去找产品
                $uniqueC = $uniqueCommodityForIdMap[$c->unique_commodity_id] ?? null;
                if (!$uniqueC) {
                    $errorLog[] = vsprintf("v2产品表：%s, 没有在唯一产品表中查找到数据", [
                        $c->id
                    ]);
                    return;
                }

                $uniqueC = $uniqueC->first();
                if (!CheckMergeResult::checkCommoditySame($c, $uniqueC)) {
                    // 看一下 如果是大宗产品 已删除，并且在合并计划内是合并，那么是正常情况进行跳过
                    if ($c->data_type == 'bulk_commodity' && !is_null($c->deleted_at)) {
                        $plans = $commodityPlanForToIdMap[$uniqueC->id];
                        if (empty($plans)) {
                            $errorLog[] = vsprintf("唯一产品表：%s，在合并计划 to_commodity_id 中找不到数据", [$uniqueC->id]);
                            return;
                        }
                        if (empty($plans->firstWhere('from_commodity_id', $c->id))) {
                            $errorLog[] = vsprintf("唯一产品表：%s，在对应的合并计划中 from_commodity_id 中找不到v2产品：%s的数据", [$uniqueC->id, $c->id]);
                            return;
                        }
                        if ($plans->firstWhere('from_commodity_id', $c->id)->plan_type == CommodityPlan::PLAN_TYPE_MERGE) {
                            return;
                        }
                    }
                    if (is_null($c->deleted_at)) {
                        $skipIds = [
                            5644, 5643, 5641, 5647, 5646, 5645, 5649, 5648, 622765254442618880,
                            5651, 5650, 622765254421647362, 622765254425841664, 5652
                        ];
                        if (!in_array($c->id, $skipIds)) {
                            $errorLog[] = vsprintf("v2产品表：%s，唯一产品表：%s，字段数据不相同", [$c->id, $uniqueC->id]);
                        }
                    }
                }
            });

        return $errorLog;
    }

    public static function checkCommoditySame($commodityA, $commodityB)
    {
        $commodityAArr = $commodityA->toArray();
        $commodityBArr = $commodityB->toArray();

        // 要排除的字段
        $excludeFields = [
            'id',
            'data_type',
            'created_at',
            'updated_at',
            'deleted_at',
            'platformSKUs',
            'sorting_count',
            'deprecated_storage_count',
            'return_scan',
            'platformBarCodes',
            'unique_commodity_id',
            'merged_at',
            'merged_commodity_id',
            'imageUrl',
            'image',
            'lower_than',
            'need_measure',
        ];

        // 移除不需要比较的字段
        foreach ($excludeFields as $field) {
            unset($commodityAArr[$field]);
            unset($commodityBArr[$field]);
        }

        ksort($commodityAArr);
        ksort($commodityBArr);
        // 比较剩下的字段
        return json_encode($commodityAArr) == json_encode($commodityBArr);
    }
}
