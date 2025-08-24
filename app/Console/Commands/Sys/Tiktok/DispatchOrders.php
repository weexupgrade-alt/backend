<?php

namespace App\Console\Commands\Sys\Tiktok;

use App\Models\Tiktok\TkOriginalOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Logic\DispatchCustomerLabelOrdersLogic;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Logic\DispatchOrdersLogic;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Logic\PullOrdersLogic;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Tools\TikTokTools;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

// @codingStandardsIgnoreStart
class DispatchOrders extends Command
{
    public const REFRESH_ORDER_STATUS = [TkOriginalOrder::STATE_UNDISTRIBUTED];                        // 需要二次拉单的订单状态 TODO 分发过的订单是否也要更新状态
    public const DISPATCH_ORDER_STATUS = [TkOriginalOrder::STATE_UNDISTRIBUTED];                       // 需要分发的订单状态
    public const SHIPPING_TYPE_SELLER_ORDER_STATUS = [TkOriginalOrder::AWAITING_SHIPMENT];             // 一件代发分单需要处理的订单状态
    public const SHIPPING_TYPE_TIKTOK_ORDER_STATUS = [TkOriginalOrder::AWAITING_COLLECTION];           // 平台自提上传分单需要处理的订单状态

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tiktok:dispatch-orders';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '定时分发已拉取的tk订单';            // 每个小时扫一下已拉取的订单
    private int $wholeHourTime;                             // 当前脚本执行整点时间


    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
        $this->wholeHourTime = TikTokTools::getWholeHourTime();
    }


    /**
     * Execute the console command.
     *
     * @return void
     * @throws Throwable
     */
    public function handle(): void
    {
        try {
            $this->refreshOrders();
            $this->dispatchOrders();
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
    }


    /**
     * @desc 刷新下未分发的订单状态
     * @return void
     */
    public function refreshOrders(): void
    {
        TkOriginalOrder::whereIn('state', self::REFRESH_ORDER_STATUS)
            ->where('created_at', '<=', Carbon::createFromTimestamp($this->wholeHourTime)->subHour())
            ->get()
            ->groupBy('third_party_shop_info_id') # 按店铺分组
            ->each(function (Collection $orders) {
                # 每50个订单一组
                // TODO:可能一个店铺的历史未处理的订单量比较大，有部分成功刷新成功部分刷新失败的情况
                $orders->chunk(50)->each(fn ($orders) => PullOrdersLogic::getOrderDetail($orders));
            });
    }


    /**
     * @desc 分发订单
     * @return void
     * @throws Throwable
     */
    public function dispatchOrders(): void
    {
        // 根据订单状态和创建时间筛选出需要分发的订单
        $undistributedOrders = TkOriginalOrder::whereIn('state', self::DISPATCH_ORDER_STATUS)
            ->where('created_at', '<=', Carbon::createFromTimestamp($this->wholeHourTime)->subHour())
            ->get();
        // 按照 shipping_type 分组
        $undistributedOrders->groupBy('shipping_type')->each(function (Collection $orders, string $shippingType) {
            if ($shippingType == TkOriginalOrder::SHIPPING_TYPE_SELLER) {
                $this->outBoundOrder($orders);
            } elseif ($shippingType == TkOriginalOrder::SHIPPING_TYPE_TIKTOK) {
                $this->bulkOutboundOrder($orders);
            }
        });
    }


    /**
     * @desc 一件代发订单分发
     *
     * @param  Collection  $orders
     *
     * @return void
     */
    private function outBoundOrder(Collection $orders): void
    {
        // 小包单&&筛选需要处理的订单状态 AWAITING_SHIPMENT
        $groupOrders = $orders
            ->filter(fn(TkOriginalOrder $order) => in_array($order->status, self::SHIPPING_TYPE_SELLER_ORDER_STATUS))
            ->groupBy('split_or_combine_tag')
            ->map(function (Collection $orders, string $tag) {
                if (strtolower($tag) == strtolower(TkOriginalOrder::SPLIT_TAG)) {
                    // TODO 拆单逻辑
                } elseif (strtolower($tag) == strtolower(TkOriginalOrder::COMBINE_TAG)) {
                    return $orders;
                } else {
                    // 普通单
                    $orders->each(fn(TkOriginalOrder $orders) => DispatchOrdersLogic::shipBySellerNormalOrder($orders));
                }
                return $orders;
            });
        // $combineOrders = $groupOrders->get(strtolower(TkOriginalOrder::COMBINE_TAG));
        // if ($combineOrders) {
        //     // 按照 package_id 分组
        //     $combineOrders
        //         ->groupBy(fn(TkOriginalOrder $item) => $item->packages[0]['id'])
        //         ->map(function (Collection $orders, string $packageId) {
        //             // TODO 合单逻辑
        //         });
        // }
    }


    /**
     * @desc 平台自提订单分发
     *
     * @param  Collection  $orders
     *
     * @return void
     * @throws Throwable
     */
    private function bulkOutboundOrder(Collection $orders): void
    {
        // 三方物流单 可拆可合 && 筛选需要处理的订单状态 AWAITING_COLLECTION
        $groupOrders = $orders
            ->filter(fn(TkOriginalOrder $order) => in_array($order->status, self::SHIPPING_TYPE_TIKTOK_ORDER_STATUS))
            ->groupBy('split_or_combine_tag')
            ->map(function (Collection $orders, string $tag) {
                $tag = strtolower($tag);
                if ($tag == strtolower(TkOriginalOrder::SPLIT_TAG)) {
                    // 拆单
                    $orders->each(fn(TkOriginalOrder $order) => DispatchCustomerLabelOrdersLogic::shipByTkSplitOrder($order));
                } elseif ($tag == strtolower(TkOriginalOrder::COMBINE_TAG)) {
                    // 合单
                    return $orders;
                } else {
                    // 普通单
                    $orders->each(fn(TkOriginalOrder $order) => DispatchCustomerLabelOrdersLogic::shipByTkNormalOrder($order));
                }
                return $orders;
            });
        // 合单逻辑
        if ($combineOrders = $groupOrders->get(strtolower(TkOriginalOrder::COMBINE_TAG))) {
            // 按照 package_id 分组
            $combineOrders
                ->groupBy(fn(TkOriginalOrder $item) => $item->packages[0]['id'])
                ->map(fn(Collection $orders, string $packageId) => DispatchCustomerLabelOrdersLogic::shipByTkCombineOrder($orders, $packageId));
        }
    }
}

// @codingStandardsIgnoreEnd