<?php

namespace App\Jobs\Temu;

use App\Commodity;
use App\Helper;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\TemuSkuMap;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Logic\InventoryLogic;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Warehouse;
use App\WarehouseInventoryLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class WarehouseInventoryChangePush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    private WarehouseInventoryLog $data;        // inbound_orders 表的数据


    protected array|null $batchUuidAndUsers;


    /**
     * @desc 仓库库存变动推送
     * @param WarehouseInventoryLog $data
     * @return void
     * 3.3 对接仓推送库存变动流水接口
     * bg.certified.warehouse.inventory.change.push
     */
    public function __construct(WarehouseInventoryLog $data, array|null $batchUuidAndUsers = null)
    {
        $this->data = $data;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }
        $commodityId = $this->data->commodity_id;
        $commodity = Commodity::find($commodityId);
        $temuSkuMap = TemuSkuMap::where('user_id', $commodity->user_id)->first();
        $changeMethod = $this->data->makeVisible('change_method')->change_method;

        // 不在范围内的操作类型不推送
        if (!in_array($changeMethod, array_keys(InventoryLogic::OPT_TYPE))) {
            return;
        }

        // 查询仓库信息
        $warehouse = Warehouse::find($this->data->warehouse_id);

        // 变动数量有正负之分
        $changeQty = $this->data->add_quantity > 0 ? $this->data->add_quantity : -$this->data->deduce_quantity;

        [$batchOrderNo, $optType] = InventoryLogic::getBatchOrderInfo($this->data, $changeQty);

        // 按照单个商品推送
        $businessData = [
            'cwCustomCode' => $temuSkuMap->cw_custom_code,
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'cwSkuCode' => $commodity->SKU,
            'uniqueId' => $this->data->id,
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

        $uri = config('temu.common_uri.warehouse-inventory-change-push');
        $request = TemuTools::addRequestCommonParams($businessData, $uri);

        $this->sendRequest($request, [
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodityId,
            'warehouse_id' => $this->data->warehouse_id,
            'warehouse_inventory_log' => $this->data,
        ], $uri);
    }
}
