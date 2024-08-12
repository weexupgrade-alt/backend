<?php

namespace App\Jobs\Temu;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\TemuSkuMap;
use App\OutboundOrder;
use App\Services\Temu\Tools\TemuTools;
use App\Warehouse;
use App\WarehouseInventoryLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

class WarehouseInventoryChangePush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;


    //100:入库上架
    //110:退货上架
    //120:盘盈
    //130:平台出库
    //140:非平台出库
    //150:盘亏
    //160:退供出库
    //170:正转残
    //180:残转正
    //190:其它库存增加
    //200:其它库存减少
    //201:temu 平台取消库存减增加
    // TODO:: 130  140 160 170 201  需要确认?? 目前已定义的也需要确认?? 小转大 大转小对temu用户来说在temu那边的总数不变??
    // 定义查询的流水操作类型范围，以及映射temu流水和至美通流水类型
    public const OPT_TYPE = [
        InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY => 100,                            //  小包头程上架 +
        inventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY => 100,                       //  大宗头程上架 +
        InventoryLog::CHANGE_METHOD_RETURN_ORDER => 110,                                //  小包退件上架 +
        InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY => 110,                           //  大宗退仓入库 +
        InventoryLog::CHANGE_METHOD_INVENTORY_CHECK => ['+' => 120, '-' => 150],        //  盘点 + -
        InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER => 130,                              //  小包出库 -
        InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER => 130,                         //  大宗出库 -
//        InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY => ['+' => 190, '-' => 200],      //  小包转大宗 + -
        InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR => 180,                           //  大宗异常货物入库 +
//        InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY => ['+' => 190, '-' => 200],    //  大宗转小 + -
        InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE => 190,                          //  退仓计划删除 +
        InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY => 190,                          //  零星上架 +
        InventoryLog::CHANGE_METHOD_RETURN_CLAIM => 190,                                //  小包退件认领 +
        InventoryLog::CHANGE_METHOD_COMMODITY_DISCARD => 200,                           //  一件代发弃置 -
        InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD => 200,                      //  大宗弃置 -
//        InventoryLog::MIGRATION, // 数据库老数据，可考虑去掉
//        InventoryLog::MIGRATE, // 数据库老数据，可考虑去掉
    ];
    private WarehouseInventoryLog $data;        // v2_warehouse_entries 表的数据


    /**
     * @desc 仓库库存变动推送
     * @param WarehouseInventoryLog $data
     * @return void
     * 3.3 对接仓推送库存变动流水接口
     * bg.certified.warehouse.inventory.change.push
     */
    public function __construct(WarehouseInventoryLog $data)
    {
        $this->data = $data;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        $commodityId = $this->data->commodity_id;
        $commodity = Commodity::find($commodityId);
        $temuSkuMap = TemuSkuMap::where('user_id', $commodity->user_id)->first();

        // 如果该商品不在temu映射表中，不推送
        if (!in_array($commodity->SKU, $temuSkuMap->skus)) {
            return;
        }
        $changeMethod = $this->data->makeVisible('change_method')->change_method;

        // 不在范围内的操作类型不推送
        if (!in_array($changeMethod, array_keys(self::OPT_TYPE))) {
            return;
        }

        // 查询仓库信息
        $warehouseId = $this->data->warehouse_id;
        $warehouse = Warehouse::find($warehouseId);

        // 变动数量有正负之分
        $changeQty = $this->data->add_quantity > 0 ? $this->data->add_quantity : -$this->data->deduce_quantity;

        // TODO: 确认库存清点是不是包含 + - 操作 ??
        if (in_array($changeMethod, [InventoryLog::CHANGE_METHOD_INVENTORY_CHECK])) {
            $optType = $changeQty > 0 ? self::OPT_TYPE[$changeMethod]['+'] : self::OPT_TYPE[$changeMethod]['-'];
        } else {
            // 确定的操作类型直接取映射值
            $optType = self::OPT_TYPE[$changeMethod];
        }
        // 处理batchOrderNo

        $batchOrderNo = '';
        if (in_array($changeMethod, [InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER, InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER])) {
            $orderId = $changeMethod == InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER
                ? OutboundOrder::where('orderId', TemuTools::convertOrderNumber($this->data->remark))->value('id')
                : BulkOutboundOrder::where('orderId', TemuTools::convertOrderNumber($this->data->remark))->value('id');

            $batchOrderNo = $changeMethod == InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER
                ? TemuQueryBatchOrderList::where('outbound_order_id', $orderId)->first()->batchOrder->value('batch_order_no')
                : TemuQueryBulkBatchOrderList::where('bulk_outbound_order_id', $orderId)->first()->bulkBatchOrder->value('batch_order_no');

            $batchOrderNo = empty($batchOrderNo) ? '' : $batchOrderNo;
        }


        // 按照单个商品推送
        $businessData = [
            'cwCustomCode' => $temuSkuMap->cw_custom_code,
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'cwSkuCode' => $commodity->SKU,
            'cwWarehouseCode' => $warehouse->code,
            'startQty' => $this->data->before_quantity,
            'endQty' => $this->data->after_quantity,
            'changeQty' => $changeQty,
            'optType' => $optType,
            'platformOpt' => !empty($batchOrderNo),
            'refNo' => $batchOrderNo,
            'remark' => $this->data->remark,
            'changeTime' => time(),
        ];

        $url = config('temu.test.us.url');
        $uri = config('temu.common_uri.warehouse-inventory-change-push');
        $request = TemuTools::addRequestCommonParams($businessData, $uri);

        // 推送
        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post($url . '/' . $uri, $request);

        // 记录错误日期 或者 飞书通知
        $response->onError(function ($response) use ($commodityId, $warehouseId, $request) {
            Helper::writeLog('warehouse_inventory_change_push_error', [
                'commodity_id' => $commodityId,
                'warehouse_id' => $warehouseId,
                'warehouse_inventory_log' => $this->data,
                'request' => $request,
                'response' => $response->body()->getContents(),
            ], 'error');
        });
    }
}
