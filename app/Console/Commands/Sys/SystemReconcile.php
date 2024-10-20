<?php

namespace App\Console\Commands\Sys;

use App\AppModel;
use App\BulkOutboundOrder;
use App\ChargeDetail;
use App\OutboundOrder;
use App\ReconcileLog;
use App\ReturnOrder;
use App\Services\Notify\Feishu;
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

    public const DAYS = 7;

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
    public function checkChargeDetail(): void
    {
        $classes = [
            OutboundOrder::class,
            //BulkOutboundOrder::class,
            // \App\ReturnPlanEntryError::class,
            ReturnOrder::class,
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
            $query = $class::query()->where('created_at', '>=', $this->start_date);

            switch ($class) {
                case OutboundOrder::class:
                    $query->where('state', OutboundOrder::STATE_FINISHED);
                    break;
                case ReturnOrder::class:
                    $query->where('state', ReturnOrder::STATE_FINISHED);
                    break;
                case BulkOutboundOrder::class:
                    $query->where('state', BulkOutboundOrder::STATE_FINISHED);
                    break;
                //                case ReturnPlanEntryBox::class:
                //                    $query->where('state', ReturnPlanEntryBox::STATE_CHECKED);
                //                    break;
                //                case ReturnPlanEntry::class:
                //                    $query->where('state', ReturnPlanEntry::STATE_CHECKED);
                //                    break;
                //                case ReturnPlanEntryError::class:
                //                case BulkWarehouseEntry::class:
                //                case BulkStorageHistory::class:
                //                    break;
            }

            $index = 1;
            $rs = $query->chunk(5000, function ($items) use ($class, &$index) {
                //                $this->info("\nget items:" . ($index - 1) * 5000 . '-' . $index * 5000 . "\n");
                foreach ($items as $item) {
                    $classIn = [$class];
                    if ($class == OutboundOrder::class){
                        $classIn = [$class, BulkOutboundOrder::class];
                    }
                    $query = ChargeDetail::query()->whereIn('chargeable_type', $classIn)
                        ->where('chargeable_id', $item->id);
                    if (isset($item->user_id)) {
                        $query->where('user_id', $item->user_id);
                    }

                    $count = $query->count();

                    if ($count != 0) {
                        continue;
                    }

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
                    $priceTable = $item->price_table;

                    //存在错误则跳出不进行检查
                    if (isset($priceTable['error']) && isset($priceTable['code'])) {
                        continue;
                    }
                    if (!Arr::has($priceTable, 'items')) {
                        ReconcileLog::record($item, '原始订单price_table.items 字段不存在');
                        continue;
                    }

                    // 分拣细致的错误
                    $errMsg = $this->sortingError($item, $priceTable['items']);

                    if (0 === count($errMsg)) {
                        //如果有discount=0,且只有一个收费项，就可能$priceTable['sum']就是为0。所以这里跳过，不告警。
                        if (isset($priceTable['sum']) && $priceTable['sum'] == 0) {
                            continue;
                        }
                        $errMsg[] = '未知错误';
                    }
                    ReconcileLog::record($item, implode(' | ', $errMsg));
                }
                $index++;
                unset($items);
            });

            unset($rs);
        }
    }

    /**
     * 分拣细致的错误
     * @param $items
     * @return array
     */
    public function sortingError($model, $items): array
    {
        if (empty($items)) {
            return [];
        }
        $errMsg = [];
        foreach ($items as $priceItem) {
            // 查看price 字段是否存在
            if (!Arr::has($priceItem, 'price')) {
                $errMsg[] = '原始订单price_table.items.price 字段不存在';
                continue;
            }
            $price = floatval($priceItem['price']);
            if ($price > 0) {  // 严重错误，price_table 里面计的有费用 流水表里面却没有。
                $errMsg[] = '费用：' . $priceItem['name'] . ' 存在，却没有流水记录，严重！！！';
                continue;
            }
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
            //$priceItem['price'] <=0 && $priceItem['base'] != 0
            if (floatval($discountValue) == 0) {
                $isDiscountError = $this->checkUserChargeDiscount($priceItem['name'], $model);
                if ($isDiscountError) {
                    $errMsg[] = '费用：' . $priceItem['name'] . ' 折扣为0';
                }
            }
        }
        return $errMsg;
    }

    public function sendNotification()
    {
        $logs = ReconcileLog::query()->where('created_at', '>=', now()->startOfDay())->get();
        $level = Feishu::LEVEL_INFO;
        if ($logs->count() > 0) {
            $level = Feishu::LEVEL_CRITICAL;
            $message = '对账发现异常，请及时处理. ' . date('Y-m-d H:i:s') . "\n"
                . $logs->map(function ($log) {
                    return $log->id . ' | ' . $log->logable_type . ' | ' . $log->logable_id . ' | ' . $log->remark;
                })->join("\n");
        } else {
            $message =
                "---------------------\n"
                . '对账未发现异常. ' . date('Y-m-d H:i:s') . "\n"
                . "---------------------\n";
        }
        Feishu::sendNotifyText($message, $level, [
            Feishu::TAG_CHARGE
        ]);
    }

    private function checkUserChargeDiscount($chargeName, $model): bool
    {
        $isDiscountError = true;
        $discount = 1;
        switch ($chargeName) {
            case '处理费':
                //调用getProcessingChargeDiscount确认用户面板的折扣是否为0
                if (method_exists($model, 'getProcessingChargeDiscount')) {
                    $discount = $model->getProcessingChargeDiscount();
                }
                break;
            case '运费':
                //调用getShippingChargeDiscount确认用户面板的折扣是否为0
                if (method_exists($model, 'getShippingChargeDiscount')) {
                    $discount = $model->getShippingChargeDiscount();
                }
                break;
            case '包材费':
                //调用getPackageChargeDiscount确认用户面板的折扣是否为0
                if (method_exists($model, 'getPackageChargeDiscount')) {
                    $discount = $model->getPackageChargeDiscount();
                }
                break;
            case '自提费':
                //调用getPickupSelfChargeDiscount确认用户面板的折扣是否为0
                if (method_exists($model, 'getPickupSelfChargeDiscount')) {
                    $discount = $model->getPickupSelfChargeDiscount();
                }
                break;
            case '换标费':
                //调用getChangeBarcodeChargeDiscount确认用户面板的折扣是否为0
                if (method_exists($model, 'getChangeBarcodeChargeDiscount')) {
                    $discount = $model->getChangeBarcodeChargeDiscount();
                }
                break;
        }
        if (floatval($discount) == 0) {
            $isDiscountError = false;
        }
        return $isDiscountError;
    }
}
