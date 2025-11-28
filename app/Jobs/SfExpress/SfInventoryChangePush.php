<?php

namespace App\Jobs\SfExpress;

use App\Helper;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfCommodity;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\logic\SfInventoryLogic;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Warehouse;
use App\WarehouseInventoryLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SfInventoryChangePush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use SfHttp;
    use SfLogService;

    private WarehouseInventoryLog $data;        // warehouse_inventory_logs 表的数据
    private ?array $batchUuidAndUsers;


    /**
     * 3.31 库存调整接口
     *
     * @param  WarehouseInventoryLog  $data
     * @param  array|null             $batchUuidAndUsers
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
        // 检查commodityId是否存在
        $sfCommodity = SfCommodity::where('commodity_id', $commodityId)->first();
        // 如果不存在，直接返回
        if (!$sfCommodity) {
            return;
        }

        $changeMethod = $this->data->makeVisible('change_method')->change_method;
        // 不在范围内的操作类型不推送
        if (!in_array($changeMethod, array_keys(SfInventoryLogic::OPT_TYPE))) {
            return;
        }

        $pushType = config('sf_express.common_service.sf-inventory-change-push.push_type');
        $service = config('sf_express.common_service.sf-inventory-change-push.service');
        $uri = config('sf_express.common_service.sf-inventory-change-push.uri');

        // 变动数量有正负之分
        $changeQty = $this->data->add_quantity > 0 ? $this->data->add_quantity : -$this->data->deduce_quantity;

        $businessData = [
            'TransactionId'    => SfTools::makeUniqueTransactionId(),
            'CompanyCode'      => $sfCommodity->company_code,
            'WarehouseCode'    => SfTools::reverseMapWarehouseCode(Warehouse::find($this->data->warehouse_id)->code),
            'BeforeOnHandQty'  => $this->data->before_quantity,
            'AfterOnHandQty'   => $this->data->after_quantity,
            'SkuNo'            => $sfCommodity->sku_no,
            'Quantity'         => $changeQty,
            'ActivityDateTime' => now()->toDateTimeString(),
            'OperateTm'        => now()->toDateTimeString(),
            'Direction'        => $changeQty > 0 ? 'TO' : 'FROM',
            'AfterSts'         => '10',
            'BeforeSts'        => '10',
            'RecDate'          => SfInventoryLogic::getRecDate($this->data),
            'ActivityType'     => 40  // 40是数量的调整 // 60是属性调整(良品调次品这种)
            // 'ActivityReason' => '',
        ];

        $inventoryBody = [
            'SysCode'    => SfTools::getSfSysCode(),
            'Inventorys' => ['Inventory' => $businessData],
        ];

        // 出库单获取对应的订单号
        [$erpOrderNo, $wmsOrderNo] = SfInventoryLogic::getSfOrderInfo($this->data);
        if ($erpOrderNo) {
            $inventoryBody['ErpOrderNo'] = $erpOrderNo;
        }
        if ($wmsOrderNo) {
            $inventoryBody['WmsOrderNo'] = $wmsOrderNo;
        }

        // 构建顺丰xml请求参数
        $bodyKey = (string)config('sf_express.common_service.sf-inventory-change-push.body', 'UploadInventoryTransRequest');
        $xml = SfTools::arrayToXml([
            'Request' => [
                '_attr' => ['service' => $service],
                'Head'  => [
                    'AccessCode' => SfTools::getSfAccessCode(),
                    'Checkword'  => SfTools::getSfCheckWord(),
                ],
                'Body'  => [$bodyKey => $inventoryBody],
            ],
        ]);


        // 最终请求参数
        $request = [
            'logistics_interface' => $xml,
            'sys_code'            => SfTools::getSfSysCode(),
            'data_digest'         => SfTools::makeSign($xml)
        ];

        // 发送请求
        $this->sendRequest($request, [
            'sf_company_code'            => $sfCommodity->company_code,
            'user_id'                    => $this->data->user_id,
            'commodity_id'               => $commodityId,
            'warehouse_id'               => $this->data->warehouse_id,
            'warehouse_inventory_log_id' => $this->data->id,
            'sf_commodity_id'            => $sfCommodity->id,
        ], $pushType, $uri);
    }
}
