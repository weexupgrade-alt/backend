<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\InboundOrder;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Repository\Abstract\InternalService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\WarehouseEntryService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SfInboundOrdersService extends SfService
{
    /**
     * @desc 保存顺丰抽象层入库单信息
     *
     * @param  array  $sfOrder
     * @param  int    $userId
     *
     * @return SfInboundOrder
     * @throws ValidationException
     * @throws LogicException|Throwable
     */
    public function store(array $sfOrder, int $userId): SfInboundOrder
    {
        // 特殊处理 snake case
        if (isset($sfOrder['SFOrderType'])) {
            $sfOrder['SfOrderType'] = $sfOrder['SFOrderType'];
            unset($sfOrder['SFOrderType']);
        }

        $preData = Helper::arrayKeyToSnakeMulti($sfOrder);
        $rules = self::getValidateRules($this->getRules());
        // TODO：message 处理
        $validatedData = validator($preData, $rules)->validate();
        $validatedData['user_id'] = $userId;

        // 查询这个货主编码是否存在
        $sfUser = SfUser::query()->where('company_code', $validatedData['company_code'])->first();
        if (!$sfUser) {
            throw new LogicException(SfExpressController::ERROR_SF_USER_NOT_FOUND['message'], SfExpressController::ERROR_SF_USER_NOT_FOUND['code']);
        }

        // 获取货主 ID
        $validatedData['sf_user_id'] = $sfUser->id;
        $validatedData['vendor_code'] = $this->getVendorCode($validatedData);

        // 业务规则验证
        $this->check($sfUser, $validatedData);

        // 创建 Inbound 主表, 有数据则更新
        $inbound = new SfInboundOrder($validatedData);
        $inbound->save();

        return $inbound;
    }


    /**
     * @desc 业务规则验证
     *
     * @param  SfUser  $sfUser
     * @param  array   $validatedData
     *
     * @throws LogicException
     */
    private function check(SfUser $sfUser, array $validatedData): void
    {
        $receiptId = $validatedData['receipt_id'] ?? '';

        // 入库单是否已被删除
        $inboundExit = SfInboundOrder::onlyTrashed()
            ->where('sf_user_id', $sfUser->id)
            ->where('receipt_id', $receiptId)
            ->first();
        if ($inboundExit) {
            throw new LogicException('The ReceiptId has been deleted: ' . $receiptId);
        }

        // 入库单是否已存在
        $inboundExit = SfInboundOrder::query()
            ->where('sf_user_id', $sfUser->id)
            ->where('receipt_id', $receiptId)
            ->first();

        if ($inboundExit) {
            throw new LogicException('Duplicate ReceiptId: ' . $receiptId);
        }
    }


    /**
     * @param $validatedData
     *
     * @return string
     * 获取供应商编码
     */
    private function getVendorCode($validatedData): string
    {
        // todo 示例未使用，且文档为必填
        return $validatedData['vendor_code'] ?? 'ZipTo';
    }


    /**
     * 创建系统内部头程入库单
     *
     * @param  SfInboundOrder  $sfInboundOrder
     *
     * @throws LogicException
     * @throws Throwable
     */
    public function storeInboundOrder(SfInboundOrder $sfInboundOrder): void
    {
        $boxes = [];
        // 获取仓库 ID
        $warehouseId = SfTools::getWarehouse($sfInboundOrder->warehouse_code)->id;
        $trackingNumber = $sfInboundOrder->receipt_id;//  TODO: ReceiptId 顺丰-入库单号代替运单号

        // 拿出顺丰订单中的订单明细
        $orderDetails = $sfInboundOrder->details['detail'];
        // 提取顺丰订单明细中所有的SkuNo
        $allSkus = collect($orderDetails)->pluck('sku_no')->unique()->toArray();

        // 如果有不存在的SkuNo，报错
        $existingSkus = SfCommodity::query()
            ->whereIn('sku_no', $allSkus)
            ->where('sf_user_id', $sfInboundOrder->sf_user_id)
            ->get();
        $missingSkus = array_diff($allSkus, $existingSkus->pluck('sku_no')->toArray());
        if (!empty($missingSkus)) {
            throw new LogicException(SfExpressController::ERROR_SF_SKU_NOT_FOUND['message'] . implode(', ', $missingSkus), SfExpressController::ERROR_SF_SKU_NOT_FOUND['code']);
        }

        // 至美通 商品 ID (commodity_id) 与 顺丰 SKU 映射(sku_no)
        $zipToCommodity = $existingSkus->pluck('commodity_id', 'sku_no')->toArray();
        if (is_array($orderDetails)) {
            foreach ($orderDetails as $key => $sfBoxDetail) {
                $boxes[] = [
                    'box_id' => $sfBoxDetail['erp_order_line_num'] ?? $key + 1,
                    'items'  => [
                        [
                            'id'    => $zipToCommodity[$sfBoxDetail['sku_no']],
                            'count' => (int)$sfBoxDetail['qty'],
                        ]
                    ]
                ];
            }
        }

        $warehouseEntryData = [
            'warehouse_id'           => $warehouseId,
            'user_id'                => $sfInboundOrder->user_id,
            'is_official_shipper'    => false,
            'entry_type'             => SfInboundOrder::SF_TRANSPORT_TYPE_MAP[$sfInboundOrder->transport_type],
            'trackingNumber'         => $sfInboundOrder->receipt_id,
            'commercial_invoice_url' => null,
            'packing_list_url'       => null,
            'customs_file_url'       => null,
            'boxes'                  => $boxes,
            'remark'                 => 'sf-' . $trackingNumber,
        ];

        // 整柜类型，设置 load_type
        if ($warehouseEntryData['entry_type'] == InboundOrder::TYPE_FULL) {
            $warehouseEntryData['load_type'] = SfInboundOrder::SF_CABINET_TYPE;
        }

        // 创建系统内头程
        /** @var WarehouseEntryService $service */
        $service = InternalService::getService(InternalService::TYPE_INBOUND_ORDER);
        $warehouseEntry = $service::store($warehouseEntryData);
        $sfInboundOrder->inbound_order_id = $warehouseEntry->id;
        $sfInboundOrder->save();
    }


    /**
     * @desc 3.5 入库单取消下发接口 DOWNLOAD_CANCEL_RECEIPT_SERVICE
     * @throws LogicException|ValidationException
     */
    public function cancelInboundOrder($receipt): bool
    {
        $preData = Helper::arrayKeyToSnake($receipt);
        $rules = self::getValidateRules($this->getRulesCancel());
        // TODO：message 处理
        $validatedData = validator($preData, $rules)->validate();

        // 货主不存在
        $sfUser = SfUser::query()->where('company_code', $validatedData['company_code'])->first();
        if (!$sfUser) {
            throw new LogicException(SfExpressController::ERROR_SF_USER_NOT_FOUND['message'], SfExpressController::ERROR_SF_USER_NOT_FOUND['code']);
        }

        // 订单已经取消
        $delSfInboundOrder = SfInboundOrder::onlyTrashed()
            ->where('sf_user_id', $sfUser->id)
            ->where('receipt_id', $validatedData['order_code'])
            ->exists();
        if ($delSfInboundOrder) {
            throw new LogicException(SfExpressController::ERROR_INBOUND_ORDER_ALREADY_CANCELED['message'], SfExpressController::ERROR_INBOUND_ORDER_ALREADY_CANCELED['code']);
        }

        // 入库单不存在
        $sfInboundOrder = SfInboundOrder::query()
            ->where('sf_user_id', $sfUser->id)
            ->where('receipt_id', $validatedData['order_code'])
            ->first();
        if (!$sfInboundOrder) {
            throw new LogicException(SfExpressController::ERROR_INBOUND_ORDER_NOT_FOUND['message'], SfExpressController::ERROR_INBOUND_ORDER_NOT_FOUND['code']);
        }

        // 至美通入库单未创建
        if (!$sfInboundOrder->inboundOrder) {
            throw new LogicException(SfExpressController::ERROR_INBOUND_ORDER_NOT_CREATED['message'], SfExpressController::ERROR_INBOUND_ORDER_NOT_CREATED['code']);
        }

        if ($sfInboundOrder->canRunEvent('cancel')) {
            $sfInboundOrder->runEvent('cancel');
        } else {
            throw new LogicException(SfExpressController::ERROR_INBOUND_ORDER_INVALID_STATUS['message'], SfExpressController::ERROR_INBOUND_ORDER_INVALID_STATUS['code']);
        }

        return true;
    }


    /**
     * @desc 获取验证规则 - 取消入库单
     *
     * @return array
     */
    public function getRulesCancel(): array
    {
        return [
            'company_code'   => ['required', 'string', 'max:32'],// 货主编码(由顺丰提供)
            'warehouse_code' => ['required', 'string', 'max:32'],// 仓库编码(由顺丰提供)
            'order_code'     => ['required', 'string', 'max:32'],// 入库单号
            'erp_order'      => ['required', 'string', 'max:64'],// ERP订单号
        ];
    }


    /**
     * @desc 获取验证规则
     *
     * @return array
     */
    public function getRules(): array
    {
        $sfOrderTypes = 'in:10,20,30,40,50,60'; // 10:采购入库,20:退货入库,30:调拨入库,40:赠品入库,50:换货入库,60:其它入库
        $inventoryStatuses = 'in:10,20'; // 10:正品,20:残品
        $rules = [
            // -- order 字段
            //必选字段
            'transaction_id'                                              => ['required', 'string', 'max:32'],// 事务ID，去重用
            'company_code'                                                => ['required', 'string', 'max:32'],// 货主编码(由顺丰提供)
            'warehouse_code'                                              => ['required', 'string', 'max:32'],// 仓库编码(由顺丰提供)
            'receipt_id'                                                  => ['required', 'string', 'max:64'],// 入库单号
            'erp_order'                                                   => ['required', 'string', 'max:64'],// 订单号码
            'erp_order_type'                                              => ['required', 'string', 'max:32'],// 客户订单类型
            'sf_order_type'                                               => ['required', 'string', 'max:32', $sfOrderTypes],// 顺丰订单类型
            'scheduled_receipt_date'                                      => ['required', 'date_format:Y-m-d H:i:s'], // 预计收货时间
            'vendor_code'                                                 => ['nullable', 'string', 'max:32'],// 供应商代码 todo 文档必选，示例非必选
            //可选字段
            'monthly_account'                                             => ['nullable', 'string', 'max:32'],// 月结账号
            'order_date'                                                  => ['nullable', 'date_format:Y-m-d H:i:s'], // 订单日期
            'buyer'                                                       => ['nullable', 'string', 'max:64'],// 采购员
            'buyer_phone'                                                 => ['nullable', 'string', 'max:256'],// 采购员联系方式
            'original_order_no'                                           => ['nullable', 'string', 'max:64'],// 原销售订单号
            'note'                                                        => ['nullable', 'string', 'max:1024'],// 采购订单备注
            'license_plate_number'                                        => ['nullable', 'string', 'max:32'],// 车辆号
            'driver'                                                      => ['nullable', 'string', 'max:32'],// 司机
            'driver_calls'                                                => ['nullable', 'string', 'max:32'],// 司机电话
            'trade_platform'                                              => ['nullable', 'string', 'max:32'],// 交易平台
            'trade_order'                                                 => ['nullable', 'string', 'max:64'],// 平台交易号
            'carrier_code'                                                => ['nullable', 'string', 'max:64'],// 承运商编码
            'total_weight'                                                => ['nullable', 'numeric', 'min:0'],// 总重量g
            'total_volume'                                                => ['nullable', 'numeric', 'min:0'],// 总体积cm3
            'tay_num'                                                     => ['nullable', 'numeric', 'min:0'],// 预报总托数
            'box_num'                                                     => ['nullable', 'numeric', 'min:0'],// 预报总箱数
            'transport_type'                                              => ['required', 'string', 'max:64'],// 运输方式
            'need_clearance_doc'                                          => ['nullable', Rule::in(GeneralParameterValidationParams::$validateBoolean)],// 是否需要清关文件
            'vat'                                                         => ['nullable', 'string', 'max:128'],// 税号
            'international_type'                                          => ['nullable', 'string', 'max:128'],// 国际系统来源
            // --- 明细 details 字段
            'details'                                                     => ['required', 'array', 'min:1'], // 明细列表，至少一行
            'details.detail'                                              => ['required', 'array', 'min:1'],
            'details.detail.*.sku_no'                                     => ['required', 'string', 'max:64'],// 商品编码
            'details.detail.*.qty'                                        => ['required', 'numeric', 'min:0'],// 应收数量
            'details.detail.*.erp_order_line_num'                         => ['nullable', 'string', 'max:32'],// ERP行号
            'details.detail.*.qty_um'                                     => ['nullable', 'string', 'max:32'],// 数量单位，默认EA
            'details.detail.*.price'                                      => ['nullable', 'numeric', 'min:0'],// 单价
            'details.detail.*.inventory_status'                           => ['nullable', 'string', 'max:32', $inventoryStatuses],// 库存状态
            'details.detail.*.lot'                                        => ['nullable', 'string', 'max:32'],// 批号
            'details.detail.*.location'                                   => ['nullable', 'string', 'max:32'],// 库位
            'details.detail.*.note'                                       => ['nullable', 'string', 'max:1024'],// 备注
            'details.detail.serial_numbers'                               => ['nullable', 'array'], // 序列号列表
            'details.detail.serial_numbers.serial_number'                 => ['nullable', 'array'], // 序列号列表
            'details.detail.serial_numbers.serial_number.*.serial_number' => ['nullable', 'string', 'max:64'],// 序列号
            'details.detail.serial_numbers.serial_number.*.UserDef1'      => ['nullable', 'string', 'max:256'],
            'details.detail.serial_numbers.serial_number.*.UserDef2'      => ['nullable', 'string', 'max:256'],
            'details.detail.serial_numbers.serial_number.*.UserDef3'      => ['nullable', 'string', 'max:256'],
            'details.detail.serial_numbers.serial_number.*.UserDef4'      => ['nullable', 'string', 'max:256'],
            'details.detail.serial_numbers.serial_number.*.UserDef5'      => ['nullable', 'string', 'max:512'],
            'details.detail.serial_numbers.serial_number.*.UserDef6'      => ['nullable', 'string', 'max:512'],
            'details.detail.serial_numbers.serial_number.*.UserDef7'      => ['nullable', 'string', 'max:512'],
            'details.detail.serial_numbers.serial_number.*.UserDef8'      => ['nullable', 'string', 'max:512'],
            // -- Cabinets 字段
            'cabinets'                                                    => ['nullable', 'array'],
            'cabinets.cabinet'                                            => ['nullable', 'array'],
            'cabinets.cabinet.*.cabinet_no'                               => ['nullable', 'string', 'max:128'],// 柜号
            'cabinets.cabinet.*.cabinet_type'                             => ['nullable', 'integer'],// 柜型
            'cabinets.cabinet.*.cabinet_num'                              => ['nullable', 'numeric', 'min:0'],// 柜数量
            // -- Vehicles 字段
            'vehicles'                                                    => ['nullable', 'array'],
            'vehicles.vehicle'                                            => ['nullable', 'array'],
            'vehicles.vehicle.*.vehicle_no'                               => ['nullable', 'string', 'max:128'],// 车辆号
            'vehicles.vehicle.*.vehicle_type'                             => ['nullable', 'integer'],// 车型
            'vehicles.vehicle.*.vehicle_num'                              => ['nullable', 'numeric', 'min:0'],// 车数
        ];

        // 动态添加 user_def1 ~ user_def8
        $userDefRules = [];
        for ($i = 1; $i <= 8; $i++) {
            $userDefRules["user_def$i"] = ['nullable', 'string', 'max:512']; // 用户自定义字段
        }
        // 动态添加 lot_attr1 ~ lot_attr12
        $lotAttrRulesDetails = [];
        for ($i = 1; $i <= 12; $i++) {
            $lotAttrRulesDetails["details.detail.*.lot_attr$i"] = ['nullable', 'string', 'max:512']; // 批号属性
        }
        // 动态添加 user_def1 ~ user_def8
        $userDefRulesDetails2 = [];
        for ($i = 1; $i <= 8; $i++) {
            $userDefRulesDetails2["details.detail.*.user_def$i"] = ['nullable', 'string', 'max:512']; // 预留字段
        }

        return array_merge($rules, $userDefRules, $lotAttrRulesDetails, $userDefRulesDetails2);
    }
}
