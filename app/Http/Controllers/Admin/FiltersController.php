<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkCommodityWarehouse;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderBatch;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityDiscard;
use App\Exceptions\LogicException;
use App\Http\Requests\Admin\FiltersRequest;
use App\Message;
use App\OutboundOrder;
use App\OutboundOrderBatch;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryError;
use App\ScanOutboundOrder;
use App\SupportTicket;
use App\User;
use App\DeprecatedUserStatement;
use App\WarehouseEntry;
use App\WarehouseInventoryLog;
use App\WarehousesStorageCommodity;

class FiltersController extends BaseController
{
    public function index(FiltersRequest $request)
    {
        $filerModeMap = [
            'users:1' => User::class, // 客户信息列表
            'commodities:1' => Commodity::class, // 小包产品列表
            'warehouse-storages:1' => WarehouseInventoryLog::class, // 小包出入库记录
            'warehouse-storages:2' => WarehousesStorageCommodity::class, // 库存查询
            'warehouse-entries:3' => WarehouseEntry::class, // 小包预报入库清单
            'outbound-orders:3' => OutboundOrder::class, // 出库订单列表
            'outbound-orders:7' => ScanOutboundOrder::class, // 未扣费订单列表
            'outbound-orders-scan:0' => OutboundOrderBatch::class, // 产品拣货出库
            'bulk-order-batch:1' => BulkOutboundOrderBatch::class, // 大宗拣货出库
            'return-orders:3' => ReturnOrder::class, // 退件订单列表
            'bulk-commodities:6' => BulkCommodityDiscard::class, // 大宗弃置订单列表
            'bulk-warehouse-storages:1' => BulkWarehouseStorage::class, // 大宗储位管理
            'bulk-warehouse-entries:3' => WarehouseEntry::class, // 大宗头程入库管理
            'bulk-warehouse-storages:3' => BulkCommodityWarehouse::class, // 大宗库存列表
            'bulk-outbound-orders:3' => BulkOutboundOrder::class, // 大宗订单列表
            'bulk-commodities:1' => BulkCommodity::class, // 大宗产品列表
            'support-tickets:1' => SupportTicket::class, // 工单列表
            'messages:0' => Message::class, // 站内消息列表
            'user-statements:1' => DeprecatedUserStatement::class, // 金额流水列表
            'return-plan-entries:3' => ReturnPlanEntry::class, // 退仓入库清单
            'return-plan-entries:5' => ReturnPlanEntryError::class, // 异常货物列表
            'commodity-discard:0' => CommodityDiscard::class, // 一件代发弃置订单列表
        ];
        $filterId = $request->input('filterId');
        if (!isset($filerModeMap[$filterId])) {
            throw new LogicException('filterId 对应的 model 未配置');
        }

        $filters = $filerModeMap[$filterId]::getFilters();

        return $this->response($filters);
    }
}
