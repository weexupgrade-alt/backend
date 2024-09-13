<?php

namespace App\Traits;
use App\Models\OrderLogistics;
use App\Services\Charge\Manager\BulkOrderBillToThirdManager;
use App\Services\Charge\Manager\BulkOrderCustomerLabelManager;
use App\Services\Charge\Manager\BulkOrderTransferManager;
use App\Services\Charge\Manager\BulkVCOrderManager;
use App\Services\Charge\Manager\OutboundOrderManager;
use App\Services\Charge\Manager\ReturnOrderClaimManager;
use App\Warehouse;

/**
 * 本文件用于 OutboundOrder 和 BulkOutboundOrder 的共同逻辑
 */
trait OrderTrait
{
    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     * 所属仓库
     */
    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * 获取订单号前缀， 都将使用 O 开头
     * @return string
     */
    public static function getOrderIdPrefix()
    {
        return 'O';
    }

    // IChargeable implements
    public function getOrderId()
    {
        return $this->orderId;
    }

    public function logistics()
    {
        $this->morphMany(OrderLogistics::class, 'order');
    }

    private function chargeItemsMap()
    {
        return [
            static::TYPE_TRANSFER => new BulkOrderTransferManager($this),
            static::TYPE_CUSTOMER_LABEL => new BulkOrderCustomerLabelManager($this),
            static::TYPE_BILL_TO_THIRD => new BulkOrderBillToThirdManager($this),
            static::TYPE_VC => new BulkVCOrderManager($this),
            static::TYPE_OUTBOUND_ORDER => new OutboundOrderManager($this),
            static::TYPE_RETURN_ORDER => new ReturnOrderClaimManager($this),
        ];
    }
}
