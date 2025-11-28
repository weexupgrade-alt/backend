<?php

namespace App\Jobs\SfExpress;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use App\Services\Business\Notify\SfNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class SfCustomerLabelOrderConfirmStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use SfHttp;
    use SfLogService;


    private SfCustomerLabelOrder $sfCustomerLabelOrder;
    private ?array $batchUuidAndUsers;

    /**
     * 3.15 出库单状态回传接口 确认顺丰出库单
     *
     * @param  SfCustomerLabelOrder  $sfCustomerLabelOrder
     * @param  array|null            $batchUuidAndUsers
     */
    public function __construct(SfCustomerLabelOrder $sfCustomerLabelOrder, array|null $batchUuidAndUsers = null)
    {
        $this->sfCustomerLabelOrder = $sfCustomerLabelOrder;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }


    /**
     * Execute the job.
     *
     * @return void
     * @throws LogicException
     * @throws Throwable
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }

        // 加一个判定, 如果在确认之前这个单被取消了, 那么就不需要再确认了
        if (SfCustomerLabelOrder::onlyTrashed()->find($this->sfCustomerLabelOrder->id)) {
            return;
        }

        /** @var OutboundOrder $bulkOutboundOrder */
        $bulkOutboundOrder = $this->sfCustomerLabelOrder->outboundOrder;

        try {
            DB::transaction(function () use ($bulkOutboundOrder) {
                // 检查库存是否足够
                $orderItems = $bulkOutboundOrder->items;
                $commodityNeeds = $orderItems->groupBy('commodity_id')->map(function ($items) {
                    return $items->sum('count');
                });
                $inSufficientCommodities = [];
                foreach ($commodityNeeds as $commodityId => $needCount) {
                    $commodity = Commodity::find($commodityId);
                    list($availableCount, $total, $lockCount) = $commodity->getAvailableCount($bulkOutboundOrder->warehouse_id);
                    if ($needCount > $availableCount) {
                        $inSufficientCommodities[] = "缺货信息: 缺货商品sku：$commodity->SKU, 订单需要商品数：$needCount, 实际可用库存数：$availableCount";
                    }
                }
                if (!empty($inSufficientCommodities)) {
                    throw new LogicException(Helper::trans("exceptions.common.message", ['message' => implode(';', $inSufficientCommodities)]));
                }
                $bulkOutboundOrder->runEvent('confirming');
            });
        } catch (Throwable $th) {
            // 顺丰出库单确认失败处理逻辑
            $uri = config('sf_express.common_service.customer-label-order-delete-status.uri');
            $service = config('sf_express.common_service.customer-label-order-delete-status.service');
            $pushType = 'sf-customer-label-order-confirm-fail';
            $businessData = [
                'serviceCode' => $service,
                'requestId'   => SfTools::makeUniqueTransactionId(),
                'requestData' => [
                    'companyCode'        => $this->sfCustomerLabelOrder->company_code,
                    'portalFunctionType' => 'ISCO_ORDER_CANCEL',
                    'inputData'          => [
                        'customerCode'  => $this->sfCustomerLabelOrder->company_code, //客户编码
                        'warehouseCode' => $this->sfCustomerLabelOrder->warehouse_code, //仓库编码
                        'erpNo'         => $this->sfCustomerLabelOrder->erp_order, //出库单 erpNo
                        'cancelReason'  => $th->getMessage() //取消原因
                    ]
                ]
            ];

            // 这里先删除出库单 提交事务 再发送请求
            try {
                DB::beginTransaction();
                $msg = SfCustomerLabelOrder::DELETE_REASON_SYSTEM_CONFIRM_FAIL;

                // 飞书告警
                SfNotify::sfConfirmWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), $th, $pushType);
                // 记录异常原因
                $this->sfCustomerLabelOrder->abnormal_reason = $th->getMessage();
                // 删除sf订单 && 标记删除原因 && 删除至美通订单
                $this->sfCustomerLabelOrder->delete_reason = $msg;
                $this->sfCustomerLabelOrder->save();
                $this->sfCustomerLabelOrder->runEvent('cancel');
                // 提交事务后再发送请求，避免顺丰回调时读取到未提交的数据
                DB::commit();

                // 发送请求
                $this->sendRequestJson($businessData, [
                    'push_type'                  => $pushType,
                    'sf_company_code'            => $this->sfCustomerLabelOrder->company_code,
                    'user_id'                    => $bulkOutboundOrder->user_id,
                    'outbound_order_id'          => $bulkOutboundOrder->id,
                    'sf_customer_label_order_id' => $this->sfCustomerLabelOrder->id,
                ], $pushType, $uri);
            } catch (Throwable $innerTh) {
                DB::rollBack();
                // 删除失败也需要进行报警
                SfNotify::sfConfirmWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), $innerTh, $pushType, Feishu::LEVEL_ERROR);
            }
        }
    }
}
