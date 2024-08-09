<?php

namespace App\Console\Commands\Sys\CommodityMerge;

use App\Commodity;
use App\CommodityPlan;
use App\Exceptions\PublishCancelException;
use App\Services\DataType\Scopes\DataTypeScope;
use App\UniqueCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class CheckMergeResult extends Command
{
    protected $signature = "sys:commodity-merge:check-merge-result {--sendFeishu=1}";

    protected $description = '检查产品合并结果，保证结果的可用性';

    public $publishKey = 'check-merge-result-publish-key';

    public $isFeishu = false;

    public function handle()
    {
        // 默认检查当天的，留个检查所有结果的入口
        $this->isFeishu = $this->option('sendFeishu');

        // 首先给所有需要验证的数据拿出来
        // 产品表
        $commodity = Commodity::query()
            ->withoutGlobalScope(DataTypeScope::class)
            ->withTrashed()
            ->setEagerLoads([]) // 什么都不加载，节约性能
            ->get();
        // 合并计划表
        $commodityPlan = CommodityPlan::query()
            ->withTrashed()
            ->setEagerLoads([]) // 什么都不加载，节约性能
            ->get();
        // 唯一产品表
        $uniqueCommodity = UniqueCommodity::query()
            ->withTrashed()
            ->setEagerLoads([]) // 什么都不加载，节约性能
            ->get();

        // 检查结果
        $result = [
            '** 【产品预合并最终结果可用性检测】 **'
        ];

        // 分为几种情况来进行检查
//        try {
//            echo '执行通用检查' . PHP_EOL;
//            // 通用检查
//            $this->commonCheck($commodity, $commodityPlan, $uniqueCommodity);
//
//            echo '开始监听返回' . PHP_EOL;
//            Redis::subscribe([$publishKey], function ($message) use (&$subscribeCount, &$result, $publishKey, $asyncCount, &$errMsg) {
//                $subscribeCount++;
//                $message = json_decode($message, true);
//                print_r($message);
//                echo PHP_EOL;
//
//                if ($message['state'] == 'bidder') {
//                    $result = array_merge($result, $message['result']);
//                }
//
//                if ($message['state'] == 'error') {
//                    $errMsg = array_merge($errMsg, [
//                        '【' . $message['errName'] . '】',
//                        $message['errInfo'],
//                    ]);
//                }
//
//                if ($subscribeCount === $asyncCount) {
//                    Redis::unsubscribe([$publishKey]);
//                    throw new PublishCancelException('取消订阅频道：' . $publishKey);
//                }
//            });
//        } catch (PublishCancelException $e) {
//            // 正常退出
//        } // 其余异常直接报错

        $commonResult = $this->commonCheck($commodity, $commodityPlan, $uniqueCommodity);
        $result = array_merge($result, $commonResult);

        $errMsg = implode(PHP_EOL, $result);
        $this->info($errMsg);
        print_r($errMsg);
    }

    public function commonCheck($commodity, $commodityPlan, $uniqueCommodity)
    {
        // 记录一下等待时间过长的业务， 拿取前 10条推送，太多的推送也不好
        $waitLog = [];
        $errorLog = [];
        // 进行通用的检查，主要是从产品合并计划中开始的
        $uniqueCommodity->each(function ($item) use ($commodity, $commodityPlan, &$errorLog) {
            // 5. 唯一产品必须出现在 commodity_plan 产品计划表的 to_commodity_id
            $uniqueId = $item->id;
            if (
                $commodityPlan->filter(function ($plan) use ($uniqueId) {
                    return $plan->to_commodity_id == $uniqueId;
                })->count() != 1
            ) {
                $errorLog[] = vsprintf("唯一产品：%s，在合并计划表中数量不等于1，请调查员前往调查", [$item->id]);
            }

            // 在 v2_commodities 表中与唯一产品对应的产品，每个 data_type 只能有一个（v2产品表的产品各项属性都相同）
            //（这两个产品指向唯一产品表必须是同一结果）（未删除状态）
            $commodityC = $commodity->filter(function ($commodity) use ($uniqueId) {
                return $commodity->unique_commodity_id == $uniqueId && is_null($commodity->deleted_at);
            });
            if ($commodityC->count() > 2) {
                $errorLog[] = vsprintf("唯一产品：%s，在v2产品表中能够查询到超过2条未删除的数据，请调查员前往调查", [$item->id]);
            }
            if ($commodityC->count() <= 0) {
                $errorLog[] = vsprintf("唯一产品：%s，在v2产品表中没有查询到数据，请调查员前往调查", [$item->id]);
            }
            if ($commodityC->count() == 2) {
                // 如果只查出来了二个，那么必定要一个大宗一个小包
                $bulkCommodity = $commodityC->first(function ($commodity) {
                    return $commodity->data_type == 'bulk_commodity';
                });
                $smallCommodity = $commodityC->first(function ($commodity) {
                    return $commodity->data_type == 'commodity';
                });
                if (!$bulkCommodity || !$smallCommodity) {
                    $errorLog[] = vsprintf("唯一产品：%s，在v2产品表中查询到2条数据，但是并不是一个大宗一个小包，请调查员前往调查", [$item->id]);
                }
                // 检测两个产品是否相同
                if (!$this->checkCommoditySame($bulkCommodity, $smallCommodity)) {
                    $errorLog[] = vsprintf("大宗产品：%s，小包产品：%s，v2产品表字段数据不相同，请调查员前往调查", [$bulkCommodity->id, $smallCommodity->id]);
                }
            }
        });

        $commodityPlan->each(function ($plan) use ($commodity, $uniqueCommodity, &$errorLog, &$waitLog) {
            //  4. 合并计划表，通过 to_commodity_id 去查询唯一产品表，必定可以找到唯一产品
            if (
                $uniqueCommodity->filter(function ($unique) use ($plan) {
                    return $plan->to_commodity_id == $unique->id;
                })->count() <= 0
            ) {
                $errorLog[] = vsprintf("合并计划：%s, to_commodity_id：%s，在唯一表中查询不到数据，请调查员前往调查", [$plan->id, $plan->to_commodity_id]);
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

        // 2. 合并计划表，不能存在 from_commodity_id 相同的产品计划
        $commodityPlan->filter(function ($item) {
            // 正在运行的合并计划
            return $item->state != CommodityPlan::STATE_DELETED;
        })
            ->groupBy('from_commodity_id')
            ->filter(function ($items) {
                return $items->count() > 1;
            })
            ->each(function ($items) use (&$errorLog) {
                // 记录错误，
                $errorLog[] = vsprintf("合并计划：%s, from_commodity_id 相同，请调查员前往调查", [
                    $items->pluck('id')->implode(' | ')
                ]);
            });

        // 1. 合并计划表，相关计划应该保持状态相同（要么都是草稿， 要么都是已处理）
        $commodityPlan->filter(function ($item) {
            // 正在运行的合并计划
            return $item->state != CommodityPlan::STATE_DELETED;
        })
            ->groupBy('to_commodity_id')
            ->filter(function ($items) {
                return $items->count() > 1;
            })
            ->each(function ($items) use (&$errorLog) {
                // 这里要看下如果已经有已完成的计划，那么已完成的计划数量要等于自身的数量
                $okCount = $items->filter(function ($item) {
                    return $item->state == CommodityPlan::STATE_PROCESSED;
                })->count();
                if ($okCount > 0 && $okCount != $items->count()) {
                    $errorLog[] = vsprintf("合并计划：%s, 有已完成但是还有其他状态，请调查员前往调查", [
                        $items->pluck('id')->implode(' | ')
                    ]);
                }
            });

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
                $errorLog[] = vsprintf("合并计划：%s, SKU 相同，请调查员前往调查", [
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
                $errorLog[] = vsprintf("合并计划：%s, barCode 相同，请调查员前往调查", [
                    $items->pluck('id')->implode(' | ')
                ]);
            });
        return $errorLog;
    }

    public function checkCommoditySame($commodityA, $commodityB)
    {
        $commodityAArr = $commodityA->toArray();
        $commodityBArr = $commodityB->toArray();

        // 要排除的字段
        $excludeFields = ['id', 'data_type', 'created_at', 'updated_at', 'deleted_at'];

        // 移除不需要比较的字段
        foreach ($excludeFields as $field) {
            unset($commodityAArr[$field]);
            unset($commodityBArr[$field]);
        }

        // 比较剩下的字段
        return $commodityAArr == $commodityBArr;
    }
}
