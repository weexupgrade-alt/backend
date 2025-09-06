<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Models\Temu\TemuQueryEntries;
use App\Models\Temu\TemuQueryEntryItems;
use App\Services\Business\ThirdpartyLogicServices\Repository\Abstract\InternalService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Abstract\TemuService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;

class TemuQueryEntryService extends TemuService
{
    public static array $rules = [
        'stock_apply_sn' => 'required|string',
        'cw_provider_code' => 'required|string',
        'cw_provider_name' => 'required|string',
        'cw_warehouse_code' => 'required|string',
        'cw_warehouse_name' => 'required|string',
        'platform' => 'required|string',
        'expect_finish_ts' => 'required|numeric',
        'require_pick_up_service' => 'required|boolean',
        'pick_up_address' => 'nullable|string',
        'container_no' => 'nullable|string',
        'remark' => 'nullable|string',
        'user_id' => 'required|numeric',
        'warehouse_id' => 'required|numeric',
        'sku_list' => 'required|array',
        'sku_list.*.cwSkuCode' => 'required',
        'sku_list.*.qty' => 'required|min:1',
    ];


    /**
     * 保存Temu备货入库单
     * @param array $preData
     * @return TemuQueryEntries
     * @throws LogicException
     */
    public static function store(array $preData): TemuQueryEntries
    {
        $preData = Helper::arrayKeyToSnake($preData);
        $warehouse = TemuTools::getWarehouse($preData['cw_warehouse_code']);
        $preData['warehouse_id'] = $warehouse->id;
        $rules = self::getValidateRules(self::$rules);
        $data = validator($preData, $rules)->validate();

        $temuEntry = new TemuQueryEntries($data);
        $temuEntry->save();

        collect($data['sku_list'])->each(function ($value) use ($temuEntry) {
            $itemData = Helper::arrayKeyToSnake($value);
            $itemData['stock_apply_sn'] = $temuEntry->stock_apply_sn;
            $itemData['query_entry_id'] = $temuEntry->id;
            $item = new TemuQueryEntryItems($itemData);
            $item->save();
        });

        return $temuEntry;
    }


    /**
     * 创建系统内部头程入库单
     * @param TemuQueryEntries $model
     */
    public function storeWarehouseEntry(TemuQueryEntries $model): void
    {
        $stockApplySn =   $model->stock_apply_sn;
        $boxes = [
            [
                'box_id' => 1,
                'items' =>   $model->items->map(function ($value) {
                    return [
                        'id' => $value->commodity->id,
                        'count' => $value->qty,
                    ];
                })->toArray()
            ]
        ];
        $warehouseEntryData = [
            'warehouse_id' =>   $model->warehouse_id,
            'user_id' =>   $model->user_id,
            'is_official_shipper' => false,
            'entry_type' => 'express',                          //  TODO: 默认选择选择什么运输类型 ??
            'trackingNumber' => $stockApplySn,                  //  TODO: 运单号?? 暂时拿备货单号代替
            'commercial_invoice_url' => null,
            'packing_list_url' => null,
            'customs_file_url' => null,
            'boxes' => $boxes,
            'remark' => 'temu' . $stockApplySn,
        ];

        // 创建系统内头程
        /** @var \App\Services\Business\ThirdpartyLogicServices\Repository\Business\WarehouseEntryService $service */
        $service = InternalService::getService(InternalService::TYPE_INBOUND_ORDER);
        $warehouseEntry = $service::store($warehouseEntryData);
        // 保存关联关系
        $model->entryable_type = get_class($warehouseEntry);
        $model->entryable_id = $warehouseEntry->id;
        $model->save();
    }
}
