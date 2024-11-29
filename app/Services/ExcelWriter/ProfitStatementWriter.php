<?php

namespace App\Services\ExcelWriter;

use Illuminate\Http\Response;
use League\Csv\Writer;

/**
 * @deprecated 只在 Statistic 逻辑中用到。 如果 Statistic 逻辑被废弃，这个类也应该被删除
 */
class ProfitStatementWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            '结算日',
            '客户ID',
            '小包订单数',
            '小包订单处理费总额',
            '小包订单提成总额',
            '大宗订单数',
            '大宗订单运费总额',
            '大宗订单包材费总额',
            '大宗订单换标费总额',
            '大宗订单自提费总额',
            '大宗订单处理费总额',
            '大宗订单提成总额',
            '大宗储位费总额',
            '大宗储位费提成总额',
        ];
    }

    protected function transform(): array
    {
        $res = [];

        foreach ($this->data as $item) {
            $res[] = [
                \Carbon\Carbon::parse($item->planed_at)->format("Y-m-d"),
                $item->user_id,
                $item->detail_table->OutboundOrderCount,
                $item->detail_table->OutboundOrderHandlerCharge,
                $item->detail_table->OutboundOrderProfitAmount,
                $item->detail_table->BulkOutboundOrderCount,
                $item->detail_table->BulkOutboundOrderShippingCharge,
                $item->detail_table->BulkOutboundOrderPackingCharge,
                $item->detail_table->BulkOutboundOrderTagCharge,
                $item->detail_table->BulkOutboundOrderPickUpSelfCharge,
                $item->detail_table->BulkOutboundOrderHandlerCharge,
                $item->detail_table->BulkOutboundOrderProfitAmount,
                $item->detail_table->BulkWarehouseStorageCharge,
                $item->detail_table->BulkWarehouseStorageProfitAmount,
            ];
        }

        return $res;
    }
}
