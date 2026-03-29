<?php

namespace App\Jobs\SfExpress;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfTransferOrder;
use App\OutboundOrder;
use App\OutboundOrderBox;
use App\OutboundOrderBoxItem;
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

class SfTransferOrderConfirmStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use SfHttp;
    use SfLogService;

    private SfTransferOrder $sfTransferOrder;
    private ?array $batchUuidAndUsers;


    /**
     * 3.15 出库单状态回传接口 确认顺丰出库单
     *
     * @param  SfTransferOrder  $sfTransferOrder
     * @param  array|null       $batchUuidAndUsers
     */
    public function __construct(SfTransferOrder $sfTransferOrder, array|null $batchUuidAndUsers = null)
    {
        $this->sfTransferOrder = $sfTransferOrder;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }


    /**
     * Execute the job.
     *
     * @return void
     * @throws Throwable
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }

        // 加一个判定, 如果在确认之前这个单被取消了, 那么就不需要再确认了
        if (SfTransferOrder::onlyTrashed()->find($this->sfTransferOrder->id)) {
            return;
        }

        /** @var OutboundOrder $outboundOrder */
        $outboundOrder = $this->sfTransferOrder->outboundOrder;
        // 确认订单修改状态 检查分箱 等等
        try {
            DB::transaction(function () use ($outboundOrder) {
                // 检查库存是否足够
                $orderItems = $outboundOrder->items;
                $commodityNeeds = $orderItems->groupBy('commodity_id')->map(function ($items) {
                    return $items->sum('count');
                });
                $inSufficientCommodities = [];
                foreach ($commodityNeeds as $commodityId => $needCount) {
                    $commodity = Commodity::find($commodityId);
                    list($availableCount, $total, $lockCount) = $commodity->getAvailableCount($outboundOrder->warehouse_id);
                    if ($needCount > $availableCount) {
                        $inSufficientCommodities[] = "缺货信息: 缺货商品sku：$commodity->SKU, 订单需要商品数：$needCount, 实际可用库存数：$availableCount";
                    }
                }
                if (!empty($inSufficientCommodities)) {
                    throw new LogicException(Helper::trans("exceptions.common.message", ['message' => implode(';', $inSufficientCommodities)]));
                }
                // 确认订单
                $outboundOrder->runEvent('confirming');
                // 顺丰自定义分箱
                $this->sfAutoSubBox($outboundOrder);
                // 自动分箱结果检查 - 商品总数是否正确
                $outboundOrder->subBoxFulfilled();
                // 管理端 - 完成分箱
                $outboundOrder->runEvent('sub_box');
                // 客户端 - 确认分箱结果
                $outboundOrder->runEvent('confirm_sub_box');
                // 模拟上传箱唛
                $this->sfUploadSlip($outboundOrder);
                // 检查箱唛结果
                $outboundOrder->checkPackingSlip();
                // 客户端 - 确认上传箱唛
                $outboundOrder->runEvent('confirm_packing_slip');
                // 客户端 - 自动填写追踪号
                $this->sfAutoFillTrackingNumber($outboundOrder);
                // 确认上传追踪号检查每个箱子是否都有tracking 订单进如到代发货状态
                $this->sfConfirmTracking($outboundOrder);
            });
        } catch (Throwable $th) {
            // 顺丰出库单确认失败处理逻辑
            $uri = config('sf_express.common_service.customer-label-order-delete-status.uri');
            $service = config('sf_express.common_service.customer-label-order-delete-status.service');
            $pushType = 'sf-transfer-order-confirm-fail';
            $businessData = [
                'serviceCode' => $service,
                'requestId'   => SfTools::makeUniqueTransactionId(),
                'requestData' => [
                    'companyCode'        => $this->sfTransferOrder->company_code,
                    'portalFunctionType' => 'ISCO_ORDER_CANCEL',
                    'inputData'          => [
                        'customerCode'  => $this->sfTransferOrder->company_code, //客户编码
                        'warehouseCode' => $this->sfTransferOrder->warehouse_code, //仓库编码
                        'erpNo'         => $this->sfTransferOrder->erp_order, //出库单 erpNo
                        'cancelReason'  => $th->getMessage() //取消原因
                    ]
                ]
            ];

            // 这里先删除出库单 提交事务 再发送请求
            try {
                DB::beginTransaction();
                $msg = SfTransferOrder::DELETE_REASON_SYSTEM_CONFIRM_FAIL;

                // 飞书告警
                SfNotify::sfConfirmWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), $th, $pushType);
                // 记录异常原因
                $this->sfTransferOrder->abnormal_reason = $th->getMessage();
                // 删除sf订单 && 标记删除原因 && 删除至美通订单
                $this->sfTransferOrder->delete_reason = $msg;
                $this->sfTransferOrder->save();
                $this->sfTransferOrder->runEvent('cancel');
                // 提交事务后再发送请求，避免顺丰回调时读取到未提交的数据
                DB::commit();

                // 发送请求
                $this->sendRequestJson($businessData, [
                    'push_type'            => $pushType,
                    'sf_company_code'      => $this->sfTransferOrder->company_code,
                    'user_id'              => $outboundOrder->user_id,
                    'outbound_order_id'    => $outboundOrder->id,
                    'sf_transfer_order_id' => $this->sfTransferOrder->id,
                ], $pushType, $uri);
            } catch (Throwable $innerTh) {
                DB::rollBack();
                // 删除失败也需要进行报警
                SfNotify::sfConfirmWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), $innerTh, $pushType, Feishu::LEVEL_ERROR);
            }
        }
    }

    /**
     * @desc 顺丰自定义分箱逻辑， 每个商品一个箱子
     *
     * @param  OutboundOrder  $outboundOrder
     *
     * @return void
     */
    private function sfAutoSubBox(OutboundOrder $outboundOrder): void
    {
        // 一箱一件：每个商品单独装箱
        $outboundOrder->items->each(function ($item) use ($outboundOrder) {
            // 根据 item.count 创建对应数量的箱子
            for ($i = 0; $i < $item->count; $i++) {
                $orderBox = new OutboundOrderBox([
                    'weight'              => null,      // TODO 分箱的重量这块需要重新计算吗
                    'type'                => 'box',
                    'packing_material_id' => null,      // TODO 分箱使用的包材这块需要重新计算吗
                ]);
                $outboundOrder->boxes()->save($orderBox);

                // 每个箱子只装 1 个商品
                $boxItem = new OutboundOrderBoxItem([
                    'count'        => 1,
                    'commodity_id' => $item->commodity_id,
                ]);
                /** @psalm-suppress InvalidArgument */
                $orderBox->items()->save($boxItem);
            }
        });
    }

    /**
     * @desc 模拟上传箱唛
     *
     * @param  OutboundOrder  $outboundOrder
     *
     * @return void
     * @throws LogicException
     */
    private function sfUploadSlip(OutboundOrder $outboundOrder): void
    {
        $outboundOrder->shipping_channel_key = 'PAC_SS';        //  渠道固定
        $outboundOrder->custom_channel = 1;                     //  自提选项固定
        $outboundOrder->resetBaseShippingCharge();
        $labelBase64 = SfTools::getSfLabelImageBase64($this->sfTransferOrder->waybill_no_print_label_url);
        $packingSlipKey = 'packing-slips/' . date('Y') . '/' . date('m') . '/' . Helper::createUuid();
        $outboundOrder->packing_slip_url = Helper::uploadBase64Image($labelBase64, $packingSlipKey);
        $outboundOrder->save();
    }

    /**
     * @desc 自动填充跟踪号
     *
     * @param  OutboundOrder  $outboundOrder
     *
     * @return void
     * @throws LogicException
     */
    private function sfAutoFillTrackingNumber(OutboundOrder $outboundOrder): void
    {
        $trackingNo = Helper::removeBlank($this->sfTransferOrder->waybill_no);

        // 检查跟踪号是否已被使用
        $boxes = OutboundOrderBox::where('outbound_order_boxes.tracking_no', $trackingNo)
            ->leftjoin('outbound_orders', 'outbound_order_boxes.order_id', '=', 'outbound_orders.id')
            ->where('outbound_orders.state', 'finished')
            ->select("outbound_order_boxes.*")
            ->get();
        if ($boxes->isEmpty() === false) {
            throw new LogicException(Helper::trans('validate.common.duplicate-tracking'));
        }

        // 每个箱子都填写相同的tracking
        // $outboundOrder->boxes()->update(['tracking_no' => $trackingNo]);

        // 这里是否还需要审计？
        foreach ($outboundOrder->boxes as $box) {
            $box->tracking_no = $trackingNo;
            $box->save();  // 每次执行一条 UPDATE
        }
    }

    /**
     * 确认跟踪号 && 确认追踪号上传
     *
     * @param  OutboundOrder  $outboundOrder
     *
     * @throws LogicException
     */
    private function sfConfirmTracking(OutboundOrder $outboundOrder): void
    {
        $bool = false;
        if ($outboundOrder->isCustomChannel()) {
            $bool = $outboundOrder->boxes()->get()->every(function ($value) {
                return $value->tracking_no;
            });
        }

        if ($bool) {
            $outboundOrder->runEvent('confirm_tracking');
        } else {
            throw new LogicException(Helper::trans('outbound-orders.change-state.confirm-all-box-tracking'));
        }
    }
}
