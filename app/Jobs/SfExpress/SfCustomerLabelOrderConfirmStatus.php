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

    /**
     * 3.15 出库单状态回传接口 确认顺丰出库单
     *
     * @param  SfCustomerLabelOrder  $sfCustomerLabelOrder
     */
    public function __construct(SfCustomerLabelOrder $sfCustomerLabelOrder)
    {
        $this->sfCustomerLabelOrder = $sfCustomerLabelOrder;
    }


    /**
     * Execute the job.
     *
     * @return void
     * @throws LogicException
     */
    public function handle(): void
    {
        // 加一个判定, 如果在确认之前这个单被取消了, 那么就不需要再确认了
        if (SfCustomerLabelOrder::onlyTrashed()->find($this->sfCustomerLabelOrder->id)) {
            return;
        }

        /** @var OutboundOrder $bulkOutboundOrder */
        $bulkOutboundOrder = $this->sfCustomerLabelOrder->outboundOrder;

        try {
            DB::transaction(function () use ($bulkOutboundOrder) {
                // 检查库存是否足够
                $orderItems = $bulkOutboundOrder->items()->get();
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
            $businessData = [
                'TransactionId' => SfTools::makeUniqueTransactionId(),
                'CompanyCode'   => $this->sfCustomerLabelOrder->company_code,
                'WarehouseCode' => $this->sfCustomerLabelOrder->warehouse_code,
                'ErpOrder'      => $this->sfCustomerLabelOrder->erp_order,
                'ShipmentId'    => $this->sfCustomerLabelOrder->shipment_id,
                'ProcessTime'   => now()->toDateTimeString(),
                'DataStatus'    => 99
            ];
            $pushType = config('sf_express.common_service.customer-label-order-status-change.push_type') . '-confirm-fail';
            // $service = config('sf_express.common_service.customer-label-order-status-change.service');
            // $uri = config('sf_express.common_service.customer-label-order-status-change.uri');


            // 飞书告警
            SfNotify::sfConfirmWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), $th, $pushType);
            // 记录异常原因
            $this->sfCustomerLabelOrder->abnormal_reason = $th->getMessage();
            $this->sfCustomerLabelOrder->save();
            // 回滚下顺丰抽象层订单状态
            $this->sfCustomerLabelOrder->runEvent('confirm_fail');


            // 删除sf订单 && 标记删除原因 && 删除至美通订单
            // $this->sfCustomerLabelOrder->delete_reason = SfCustomerLabelOrder::DELETE_REASON_SYSTEM_CONFIRM_FAIL;
            // $this->sfCustomerLabelOrder->save();
            // $this->sfCustomerLabelOrder->runEvent('cancel');

            // 构建顺丰xml请求参数
            // $xml = SfTools::arrayToXml(
            //     [
            //         'Request' => [
            //             '_attr' => ['service' => $service],
            //             'Head'  => [
            //                 'AccessCode' => SfTools::getSfAccessCode(),
            //                 'Checkword'  => SfTools::getSfCheckWord(),
            //             ],
            //             'Body'  => [
            //                 config('sf_express.common_service.customer-label-order-status-change.body') => [
            //                     'SysCode'    => SfTools::getSfSysCode(),
            //                     'SaleOrders' => [
            //                         'SaleOrder' => $businessData
            //                     ]
            //                 ]
            //             ]
            //         ]
            //     ]
            // );

            // 最终请求参数
            // $request = [
            //     'logistics_interface' => $xml,
            //     'sys_code'            => SfTools::getSfSysCode(),
            //     'data_digest'         => SfTools::makeSign($xml)
            // ];

            // 发送请求
            // $this->sendRequest($request, [
            //     'sf_company_code'            => $this->sfCustomerLabelOrder->company_code,
            //     'user_id'                    => $bulkOutboundOrder->user_id,
            //     'outbound_order_id'          => $bulkOutboundOrder->id,
            //     'sf_customer_label_order_id' => $this->sfCustomerLabelOrder->id,
            // ], $pushType, $uri);
        }
    }
}
