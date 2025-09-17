<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfInboundOrdersCancel;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Repository\Abstract\InternalService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\WarehouseEntryService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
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
            throw new LogicException('Cannot find the corresponding SF user information');
        }
        // 获取货主 ID
        $validatedData['sf_user_id'] = $sfUser->id;
        $validatedData['vendor_code'] = $this->getVendorCode($validatedData);// todo 供应商 code 默认 ZipTo
        // 检查是否有重复的receipt_id
        $inboundExit = SfInboundOrder::query()
            ->where('sf_user_id', $sfUser->id)
            ->where('receipt_id', $validatedData['receipt_id'])
            ->first();
        if ($inboundExit) {
            throw new LogicException('Duplicate ReceiptId: ' . $validatedData['receipt_id']);
        }
        // 创建 Inbound 主表, 有数据则更新
        $inbound = new SfInboundOrder($validatedData);
        $inbound->save();
        return $inbound;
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
            'transport_type'                                              => ['nullable', 'string', 'max:64'],// 运输方式
            'need_clearance_doc'                                          => ['nullable', 'boolean'],// 是否需要清关文件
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
     * @param  SfInboundOrder  $model
     *
     * @throws LogicException
     * @throws Throwable
     */
    public function storeInboundOrder(SfInboundOrder $model): void
    {
        $boxes = [];
        // 获取仓库 ID
        $warehouseId = SfTools::getWarehouse($model->warehouse_code)->id;
        $trackingNumber = $model->receipt_id;//  TODO: ReceiptId 顺丰-入库单号代替运单号

        // 拿出顺丰订单中的订单明细
        $orderDetails = $model->details['detail'];
        // 提取顺丰订单明细中所有的SkuNo
        $allSkus = collect($orderDetails)->pluck('sku_no')->unique()->toArray();
        // 如果有不存在的SkuNo，报错
        $existingSkus = SfCommodity::query()
            ->whereIn('sku_no', $allSkus)
            ->where('sf_user_id', $model->sf_user_id)->get();
        $missingSkus = array_diff($allSkus, $existingSkus->pluck('sku_no')->toArray());
        if (!empty($missingSkus)) {
            throw new LogicException('The following SkuNo do not exist: ' . implode(', ', $missingSkus));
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
                            'count' => (int)$sfBoxDetail['qty'],// TODO: count是number 类型，但是文档示例是 float类型：1.0000
                        ]
                    ]
                ];
            }
        }
        $warehouseEntryData = [
            'warehouse_id'           => $warehouseId,
            'user_id'                => $model->user_id,
            'is_official_shipper'    => false,
            'entry_type'             => 'full',// TODO: 目前仅支持 full 整柜运输类型
            'load_type'              => 'floor', // TODO: 顺丰并未在文档中说明「整柜装载类型」这里先默认使用 「floor 落地柜代替」后续肯定会调整
            'trackingNumber'         => $model->receipt_id,
            'commercial_invoice_url' => null,
            'packing_list_url'       => null,
            'customs_file_url'       => null,
            'boxes'                  => $boxes,
            'remark'                 => 'sf-' . $trackingNumber,
        ];
        // 创建系统内头程
        /** @var WarehouseEntryService $service */
        $service = InternalService::getService(InternalService::TYPE_INBOUND_ORDER);
        $warehouseEntry = $service::store($warehouseEntryData);
        $model->inbound_order_id = $warehouseEntry->id;
        $model->save();
    }

    /**
     * @desc 3.5 入库单取消下发接口 DOWNLOAD_CANCEL_RECEIPT_SERVICE
     * @throws LogicException
     *
     * 'user_id',
     * 'sf_user_id',
     * 'sf_inbound_order_id',
     * 'transaction_id',
     * 'company_code',
     * 'warehouse_code',
     * 'order_code',
     * 'erp_order',
     */
    public function cancelInboundOrder($receipt, $userId): SfInboundOrdersCancel
    {
        $preData = Helper::arrayKeyToSnake($receipt);
        $rules = self::getValidateRules($this->getRulesCancel());
        // TODO：message 处理
        $validatedData = validator($preData, $rules)->validate();
        $validatedData['user_id'] = $userId;

        // 查询这个货主编码是否存在
        $sfUser = SfUser::query()->where('company_code', $validatedData['company_code'])->first();
        if (!$sfUser) {
            throw new LogicException('Cannot find the corresponding SF user information');
        }
        // 查询sf 入库单信息
        $sfInboundOrder = SfInboundOrder::query()
            ->where('sf_user_id', $sfUser->id)
            ->where('receipt_id', $validatedData['order_code'])
            ->whereIn('state', [
                SfInboundOrder::STATE_DRAFT,
                SfInboundOrder::STATE_ACCEPTED,
                SfInboundOrder::STATE_RESERVED
            ])
            ->first();
        if (!$sfInboundOrder) {
            throw new LogicException('Cannot find the corresponding inbound order information');
        }
        // 查询系统内头程入库单
        if (!$sfInboundOrder->inboundOrder) {
            throw new LogicException('The inbound order has not been created in the system');
        }
        $validatedData['sf_user_id'] = $sfUser->id;
        $validatedData['sf_inbound_order_id'] = $sfInboundOrder->id;
        $inboundCancel = new SfInboundOrdersCancel($validatedData);
        $inboundCancel->save();
        if ($sfInboundOrder->canRunEvent('cancel')) {
            $sfInboundOrder->runEvent('cancel');
        }
        return $inboundCancel;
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
}
