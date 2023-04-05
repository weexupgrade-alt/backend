<?php

namespace App\Console\Commands\Sys;

use App\AppModel;
use App\User;
use App\UserStatement;
use App\ReconcileLog;
use App\ChargeDetail;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

class SystemReconcile extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:system-reconclie';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '';

    const DAYS = 7;

    protected $start_date = null;
    protected $end_date = null;

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
        $this->start_date = now()->subDays(self::DAYS)->startOfDay();
        $this->end_date = now()->endOfDay();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->checkChargeDetail();
        $this->sendNotification();

        return 0;
    }

    /**
     * 检查原始订单流水是否有问题
     * @return void
     */
    public function checkChargeDetail()
    {
        $classes = [
            \App\OutboundOrder::class,
            \App\BulkOutboundOrder::class,
            // \App\ReturnPlanEntryError::class,
            \App\ReturnOrder::class,

            // \App\ReturnPlanEntryBox::class,
            // \App\BulkWarehouseEntry::class,
            // \App\ReturnPlanEntry::class,
            // \App\BulkStorageHistory::class,

            // \App\Commodity::class,
            // \App\BulkCommodity::class,
        ];

        /** @var AppModel $class */
        foreach ($classes as $class) {
//            $this->info('start process ' . $class);
            $query = $class::query()->where('created_at', '>=', $this->start_date)
                ->select(['id', 'user_id', 'created_at', 'price_table']);

            if ($class == \App\OutboundOrder::class) {
                $query->where('state', \App\OutboundOrder::STATE_FINISHED);
            } elseif ($class == \App\ReturnPlanEntryError::class) {
                /** @pass */
            } elseif ($class == \App\ReturnOrder::class) {
                $query->where('state', \App\ReturnOrder::STATE_FINISHED);
            } elseif ($class == \App\BulkOutboundOrder::class) {
                $query->where('state', \App\BulkOutboundOrder::STATE_FINISHED);
            } elseif ($class == \App\ReturnPlanEntryBox::class) {
                $query->where('state', \App\ReturnPlanEntryBox::STATE_CHECKED);
            } elseif ($class == \App\BulkWarehouseEntry::class) {
                /**  @pass */
            } elseif ($class == \App\ReturnPlanEntry::class) {
                $query->where('state', \App\ReturnPlanEntry::STATE_CHECKED);
            } elseif ($class == \App\BulkStorageHistory::class) {
                /** @pass */
            }

            $index = 1;
            $rs = $query->chunk(5000, function ($items) use ($class, &$index) {
//                $this->info("\nget items:" . ($index - 1) * 5000 . '-' . $index * 5000 . "\n");
                foreach ($items as $item) {
                    $query = ChargeDetail::query()->where('chargeable_type', $class)
                        ->where('chargeable_id', $item->id);
                    if (isset($item->user_id)) {
                        $query->where('user_id', $item->user_id);
                    }

                    $count = $query->count();

                    if ($count == 0) {
                        /**
                         * 如果记录不存在这里要拿出来为什么记录不存在, 由于price_table 里面是个数组，所有暂时有不合理的地方都给出提示
                         * 暂时有两种可能不存在，
                         * 1，base金额为0，那么订单总体金额为0所以没流水
                         * 2. base 不为 0， price 最终计算结果为 0，那么可能是折扣的问题 折扣为0 的话，不管怎么计算都是0
                         * 如果是这两种之外的话，就比较危险需要手动排查下，进到这里面来，总要抛出去一个问题，不可能没问题
                         */
                        if (empty($item->price_table)) {
                            ReconcileLog::record($item, '原始订单price_table 记录不存在');
                            continue;
                        }
                        if (!Arr::has($item->price_table, 'items')) {
                            ReconcileLog::record($item, '原始订单price_table.items 字段不存在');
                            continue;
                        }
                        $errMsg = [];
                        foreach ($item->price_table['items'] as $priceItem) {
                            // 查看price 字段是否存在
                            if (!Arr::has($priceItem, 'price')) {
                                $errMsg[] = '原始订单price_table.items.price 字段不存在';
                                continue;
                            }
                            $price = floatval($priceItem['price']);
                            if ($price > 0) {  // 严重错误，price_table 里面计的有费用 流水表里面却没有。
                                $errMsg[] = '费用：' . $priceItem['name'] . ' 存在，却没有流水记录，严重！！！';
                            } else {
                                // 查看基础费用是否存在
                                if (!Arr::has($priceItem, 'base')) {
                                    $errMsg[] = '原始订单price_table基础费用 base字段不存在';
                                    continue;
                                }
                                // 查看基础费用是否未0
                                if (floatval($priceItem['base']) == 0) {
                                    $errMsg[] = '费用：' . $priceItem['name'] . ' 基础金额为0';
                                    continue;
                                }
                                if (!Arr::has($priceItem, 'operation.discount.value')) {
                                    $errMsg[] = '原始订单price_table 折扣字段不存在';
                                    continue;
                                }
                                $discountValue = $priceItem['operation']['discount']['value'];
                                if (is_null($discountValue)) {
                                    $errMsg[] = '费用：' . $priceItem['name'] . ' 折扣为null';
                                    continue;
                                }
                                // 如果不是基础费用问题的话，查看折扣是否未0
                                if (floatval($discountValue) == 0) {
                                    $errMsg[] = '费用：' . $priceItem['name'] . ' 折扣为0';
                                }
                            }
                        }
                        if (0 === count($errMsg)) {
                            $errMsg[] = '未知错误';
                        }
                        ReconcileLog::record($item, implode(' | ', $errMsg));
                    }
                }
                $index++;
                unset($items);
            });

            unset($rs);
        }
    }

    public function sendNotification()
    {
        $logs = \App\ReconcileLog::query()->where('created_at', '>=', now()->startOfDay())->get();
        if ($logs->count() > 0) {
            $message = '对账发现异常，请及时处理. ' . date('Y-m-d H:i:s') . "\n"
                . $logs->map(function ($log) {
                    return $log->id . ' | ' . $log->logable_type . ' | ' . $log->logable_id . ' | ' . $log->remark;
                })->join("\n");

            \App\Services\Notify\Feishu::sendNotifyText($message);
        } else {
            $message =
                "---------------------\n"
                . '对账未发现异常. ' . date('Y-m-d H:i:s') . "\n"
                . "---------------------\n";

            \App\Services\Notify\Feishu::sendNotifyText($message);
        }
    }
}
