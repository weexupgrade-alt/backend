<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\InboundOrder;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfUser;
use App\Services\Business\AsyncTask\ExcelReader\Manager\SfExpress\Inbound\InboundOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\SfExpress\Inbound\InboundOrderReader;
use App\Services\Business\ThirdpartyLogicServices\Repository\Abstract\InternalService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\WarehouseEntryService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SfInboundOrdersService extends SfService
{
    /**
     * 创建系统内部头程入库单
     *
     * 200 <= 箱子 走原逻辑
     * 200 >= 箱子 走异步服务批量导入入库单
     * 异步导入入库单数据结构：
     * 0 => array:11 [
     * "trackingNumber" => "11223344test26"
     * "warehouse_id" => "IL1"
     * "is_official_shipper" => "否"
     * "entry_type" => "快递"
     * "load_type" => null
     * "remark" => "b1"
     * "box_identifier" => "1"
     * "box_count" => 1
     * "SKU" => "9572139"
     * "count" => 50
     * "identifier" => 2
     * ]
     * 1 => array:11 [
     * "trackingNumber" => null
     * "warehouse_id" => null
     * "is_official_shipper" => null
     * "entry_type" => null
     * "load_type" => null
     * "remark" => null
     * "box_identifier" => "1"
     * "box_count" => 2
     * "SKU" => "9572139"
     * "count" => 60
     * "identifier" => 3
     * ]
     * 2 => array:11 [
     * "trackingNumber" => null
     * "warehouse_id" => null
     * "is_official_shipper" => null
     * "entry_type" => null
     * "load_type" => null
     * "remark" => null
     * "box_identifier" => "2"
     * "box_count" => 3
     * "SKU" => "43654673"
     * "count" => 100
     * "identifier" => 4
     * ]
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
        $trackingNumber = $sfInboundOrder->erp_order;

        // 拿出顺丰订单中的订单明细
        $orderDetails = $sfInboundOrder->details['detail'];
        // 提取顺丰订单明细中所有的SkuNo
        $allSkus = collect($orderDetails)->pluck('sku_no')->unique()->toArray();

        // 如果有不存在的SkuNo，报错
        $existingSkus = SfCommodity::query()
            ->whereIn('sku_no', $allSkus)
            ->where('sf_user_id', $sfInboundOrder->sf_user_id)
            ->get();
        $sfSKU = $existingSkus->pluck('sku_no')->toArray();
        $missingSkus = array_diff($allSkus, $sfSKU);
        if (!empty($missingSkus)) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_SF_SKU_NOT_FOUND['message'] . implode(', ', $missingSkus), SfExpressController::ERROR_SF_SKU_NOT_FOUND['code']);
        }
        // 至美通 商品 ID (commodity_id) 与 顺丰 SKU 映射(sku_no)
        $zipToCommodity = $existingSkus->pluck('commodity_id', 'sku_no')->toArray();
        // 小于等于 200 箱走正常流程，大于 200 箱走异步批量导入服务
        if (200 < count($orderDetails)) {
            // 准备好异步服务导入入库单的数据结构
            $warehouseEntryData = [];
            $warehouseCode = SfTools::getWarehouse($sfInboundOrder->warehouse_code)->code;
            // 至美通 商品SKU (commodity_id) 与 顺丰 SKU 映射(sku_no)
            $zipToCommoditySKU = Commodity::query()
                ->whereIn('id', $zipToCommodity)
                ->pluck('SKU', 'id')
                ->toArray();
            if (is_array($orderDetails)) {
                foreach ($orderDetails as $key => $sfBoxDetail) {
                    if ($key == 0) {
                        $warehouseEntryDataFirst = [
                            'trackingNumber'      => $sfInboundOrder->receipt_id,
                            'warehouse_id'        => $warehouseCode,
                            'is_official_shipper' => Helper::trans('warehouse-commodities.No'),
                            'entry_type'          => SfInboundOrder::SF_TRANSPORT_TYPE_BIG_MAP[$sfInboundOrder->transport_type],
                            'load_type'           => null,
                            'remark'              => 'sf-' . $trackingNumber,
                            'box_id'              => $sfBoxDetail['erp_order_line_num'] ?? ((is_numeric($key) ? (int)$key + 1 : $key)),
                            'box_count'           => 1, // 默认每行一个箱子
                            'SKU'                 => $zipToCommoditySKU[$zipToCommodity[$sfBoxDetail['sku_no']]],
                            'count'               => (int)$sfBoxDetail['qty'],
                            'identifier'          => $sfInboundOrder->id, // 标识，异步服务处理时原样返回
                        ];
                        if (SfInboundOrder::SF_TRANSPORT_TYPE_MAP[$sfInboundOrder->transport_type] == InboundOrder::TYPE_FULL) {
                            $warehouseEntryDataFirst['load_type'] = SfInboundOrder::SF_CABINET_TYPE;
                        }
                        $warehouseEntryData[] = $warehouseEntryDataFirst;
                        continue;
                    }
                    $warehouseEntryData[] = [
                        'trackingNumber' => null,
                        'warehouse_id' => null,
                        'is_official_shipper' => null,
                        'entry_type' => null,
                        'load_type' => null,
                        'remark' => null,
                        'box_id' => $sfBoxDetail['erp_order_line_num'] ?? ((is_numeric($key) ? (int)$key + 1 : $key)),
                        'box_count' => 1,// 默认每行一个箱子
                        'SKU' => $zipToCommoditySKU[$zipToCommodity[$sfBoxDetail['sku_no']]],
                        'count' => (int)$sfBoxDetail['qty'],
                        'identifier' => $trackingNumber, // 标识，异步服务处理时原样返回
                    ];
                }
                // 抛入异步服务队列
                $reader = new InboundOrderReader();
                $response = $reader->pushProcessArray(InboundOrderExcelReader::class, $warehouseEntryData, $sfInboundOrder->id);
                if (empty($response) || !isset($response['res']) || !$response['res']) {
                    Feishu::sendNotifyText(Helper::trans('sf.async-create-inbound-order-failed', ['trackingNumber' => $trackingNumber]), Feishu::LEVEL_ERROR, Feishu::TAG_ASYNC);
                    /** @psalm-suppress InvalidArgument */
                    throw new LogicException(SfExpressController::ERROR_INBOUND_ORDER_CREATION_FAILED['message'], SfExpressController::ERROR_INBOUND_ORDER_CREATION_FAILED['code']);
                }
            }
        } else {
            // 200 箱及以下走正常流程，准备好创建系统内头程入库单的数据结构
            if (is_array($orderDetails)) {
                foreach ($orderDetails as $key => $sfBoxDetail) {
                    $boxes[] = [
                        'box_id' => $sfBoxDetail['erp_order_line_num'] ?? ((is_numeric($key) ? (int)$key + 1 : $key)),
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
            if ($sfInboundOrder->canRunEvent('accept')) {
                $sfInboundOrder->runEvent('accept');
            }
        }
    }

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
        [$rules, $messages] = $this->getRules();
        $rules = self::getValidateRules($rules);
        try {
            $validatedData = validator($preData, $rules, $messages)->validate();
        } catch (ValidationException $e) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException($e->validator->errors()->first(), SfExpressController::ERROR_VALIDATION_FAILED['code']);
        }

        // 手动验证 detail 必选字段（避免使用通配符规则导致大量 Detail 时 Arr.php 遍历超时）
        if (isset($validatedData['details']['detail']) && is_array($validatedData['details']['detail'])) {
            foreach ($validatedData['details']['detail'] as $index => $detail) {
                if (empty($detail['sku_no']) || !is_string($detail['sku_no'])) {
                    /** @psalm-suppress InvalidArgument */
                    throw new LogicException("Detail[$index]: SkuNo is required and must be a string.", SfExpressController::ERROR_VALIDATION_FAILED['code']);
                }
                if (!isset($detail['qty']) || !is_numeric($detail['qty']) || $detail['qty'] < 0) {
                    /** @psalm-suppress InvalidArgument */
                    throw new LogicException("Detail[$index]: Qty is required and must be a non-negative number.", SfExpressController::ERROR_VALIDATION_FAILED['code']);
                }
                if (empty($detail['erp_order_line_num']) || !is_string($detail['erp_order_line_num'])) {
                    /** @psalm-suppress InvalidArgument */
                    throw new LogicException("Detail[$index]: ErpOrderLineNum is required and must be a string.", SfExpressController::ERROR_VALIDATION_FAILED['code']);
                }
            }
        }

        $validatedData['user_id'] = $userId;

        // 查询这个货主编码是否存在
        $sfUser = SfUser::query()->where('company_code', $validatedData['company_code'])->first();
        if (!$sfUser) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_SF_USER_NOT_FOUND['message'], SfExpressController::ERROR_SF_USER_NOT_FOUND['code']);
        }

        // 获取货主 ID
        $validatedData['sf_user_id'] = $sfUser->id;
        $validatedData['vendor_code'] = $this->getVendorCode($validatedData);
        // copy details 用于 上架记录
        $detailsPutAway = [];
        if (isset($validatedData['details']['detail']) && is_array($validatedData['details']['detail'])) {
            foreach ($validatedData['details']['detail'] as $item) {
                $item['put_away_count'] = 0;
                $detailsPutAway[] = $item;
            }
        }
        $validatedData['details_put_away'] = $detailsPutAway;


        // 业务规则验证
        $this->check($sfUser, $validatedData);

        // 特殊处理一下 decimal 类型的字段 顺丰这边有时候传过来的是空串
        $validatedData = $this->handleDecimalField($validatedData);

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
        // $inventoryStatuses = 'in:10,20'; // 10:正品,20:残品
        $rules = [
            // -- order 字段
            //必选字段
            'transaction_id'                  => ['required', 'string', 'max:255'],// 事务ID，去重用
            'company_code'                    => ['required', 'string', 'max:255'],// 货主编码(由顺丰提供)
            'warehouse_code'                  => ['required', 'string', 'max:255'],// 仓库编码(由顺丰提供)
            'receipt_id'                      => ['required', 'string', 'max:255'],// 入库单号
            'erp_order'                       => ['required', 'string', 'max:255'],// 订单号码
            'erp_order_type'                  => ['required', 'string', 'max:255'],// 客户订单类型
            'sf_order_type'                   => ['required', 'string', 'max:255', $sfOrderTypes],// 顺丰订单类型
            'scheduled_receipt_date'          => ['required', 'string'], // 预计收货时间
            'vendor_code'                     => ['nullable', 'string', 'max:255'],// 供应商代码 todo 文档必选，示例非必选
            //可选字段
            'monthly_account'                 => ['nullable', 'string', 'max:255'],// 月结账号
            'order_date'                      => ['nullable', 'string'], // 订单日期
            'buyer'                           => ['nullable', 'string', 'max:255'],// 采购员
            'buyer_phone'                     => ['nullable', 'string', 'max:256'],// 采购员联系方式
            'original_order_no'               => ['nullable', 'string', 'max:255'],// 原销售订单号
            'note'                            => ['nullable', 'string', 'max:1024'],// 采购订单备注
            'license_plate_number'            => ['nullable', 'string', 'max:255'],// 车辆号
            'driver'                          => ['nullable', 'string', 'max:255'],// 司机
            'driver_calls'                    => ['nullable', 'string', 'max:255'],// 司机电话
            'trade_platform'                  => ['nullable', 'string', 'max:255'],// 交易平台
            'trade_order'                     => ['nullable', 'string', 'max:255'],// 平台交易号
            'carrier_code'                    => ['nullable', 'string', 'max:255'],// 承运商编码
            'total_weight'                    => ['nullable', 'numeric', 'min:0'],// 总重量g
            'total_volume'                    => ['nullable', 'numeric', 'min:0'],// 总体积cm3
            'tay_num'                         => ['nullable', 'numeric', 'min:0'],// 预报总托数
            'box_num'                         => ['nullable', 'numeric', 'min:0'],// 预报总箱数
            'transport_type'                  => ['required', 'string', 'max:64'],// 运输方式
            'need_clearance_doc'              => ['nullable', Rule::in(GeneralParameterValidationParams::$validateBoolean)],// 是否需要清关文件
            'vat'                             => ['nullable', 'string', 'max:128'],// 税号
            'international_type'              => ['nullable', 'string', 'max:128'],// 国际系统来源
            // --- 明细 details 字段
            'details'                         => ['required', 'array', 'min:1'], // 明细列表，至少一行
            'details.detail'                  => ['required', 'array', 'min:1'],
            // Detail 内部字段验证已移至 store() 方法中手动循环验证，避免大量 Detail 时通配符展开导致 Arr.php 遍历超时
            // 'details.detail.*.sku_no'             => ['required', 'string', 'max:255'],// 商品编码
            // 'details.detail.*.qty'                => ['required', 'numeric', 'min:0'],// 应收数量
            // 'details.detail.*.erp_order_line_num' => ['required', 'string', 'max:255'],// ERP行号
            // 'details.detail.*.qty_um'                                     => ['nullable', 'string', 'max:255'],// 数量单位，默认EA
            // 'details.detail.*.price'                                      => ['nullable', 'numeric', 'min:0'],// 单价
            // 'details.detail.*.inventory_status'                           => ['nullable', 'string', 'max:255', $inventoryStatuses],// 库存状态
            // 'details.detail.*.lot'                                        => ['nullable', 'string', 'max:255'],// 批号
            // 'details.detail.*.location'                                   => ['nullable', 'string', 'max:255'],// 库位
            // 'details.detail.*.note'                                       => ['nullable', 'string', 'max:1024'],// 备注
            // 'details.detail.*.serial_numbers'                                 => ['nullable', 'array'], // 序列号列表
            // 'details.detail.*.serial_numbers.serial_number'                   => ['nullable', 'array'], // 序列号列表
            // 'details.detail.*.serial_numbers.serial_number.*.serial_number'   => ['nullable', 'string', 'max:64'],// 序列号
            // 'details.detail.*.serial_numbers.serial_number.*.user_def1'       => ['nullable', 'string', 'max:256'],
            // 'details.detail.*.serial_numbers.serial_number.*.user_def2'       => ['nullable', 'string', 'max:256'],
            // 'details.detail.*.serial_numbers.serial_number.*.user_def3'       => ['nullable', 'string', 'max:256'],
            // 'details.detail.*.serial_numbers.serial_number.*.user_def4'       => ['nullable', 'string', 'max:256'],
            // 'details.detail.*.serial_numbers.serial_number.*.user_def5'       => ['nullable', 'string', 'max:512'],
            // 'details.detail.*.serial_numbers.serial_number.*.user_def6'       => ['nullable', 'string', 'max:512'],
            // 'details.detail.*.serial_numbers.serial_number.*.user_def7'       => ['nullable', 'string', 'max:512'],
            // 'details.detail.*.serial_numbers.serial_number.*.user_def8'       => ['nullable', 'string', 'max:512'],
            // -- Cabinets 字段
            'cabinets'                        => ['nullable', 'array'],
            'cabinets.cabinet'                => ['nullable', 'array'],
            'cabinets.cabinet.*.cabinet_no'   => ['nullable', 'string', 'max:255'],// 柜号
            'cabinets.cabinet.*.cabinet_type' => ['nullable', 'integer'],// 柜型
            'cabinets.cabinet.*.cabinet_num'  => ['nullable', 'numeric', 'min:0'],// 柜数量
            // -- Vehicles 字段
            'vehicles'                        => ['nullable', 'array'],
            'vehicles.vehicle'                => ['nullable', 'array'],
            'vehicles.vehicle.*.vehicle_no'   => ['nullable', 'string', 'max:255'],// 车辆号
            'vehicles.vehicle.*.vehicle_type' => ['nullable', 'integer'],// 车型
            'vehicles.vehicle.*.vehicle_num'  => ['nullable', 'numeric', 'min:0'],// 车数
        ];

        // 动态添加 user_def1 ~ user_def8
        $userDefRules = [];
        for ($i = 1; $i <= 8; $i++) {
            $userDefRules["user_def$i"] = ['nullable', 'string', 'max:512']; // 用户自定义字段
        }
        // 动态添加 lot_attr1 ~ lot_attr12（注释掉以避免 969 个 Detail 时通配符展开导致超时）
        // $lotAttrRulesDetails = [];
        // for ($i = 1; $i <= 12; $i++) {
        //     $lotAttrRulesDetails["details.detail.*.lot_attr$i"] = ['nullable', 'string', 'max:512']; // 批号属性
        // }
        // 动态添加 user_def1 ~ user_def8（注释掉以避免 969 个 Detail 时通配符展开导致超时）
        // $userDefRulesDetails2 = [];
        // for ($i = 1; $i <= 8; $i++) {
        //     $userDefRulesDetails2["details.detail.*.user_def$i"] = ['nullable', 'string', 'max:512']; // 预留字段
        // }

        $messages = [
            // 必选字段错误消息
            'transaction_id.required'                 => 'TransactionId is required.',
            'transaction_id.string'                   => 'TransactionId must be a string.',
            'transaction_id.max'                      => 'TransactionId cannot exceed 255 characters.',
            'company_code.required'                   => 'CompanyCode is required.',
            'company_code.string'                     => 'CompanyCode must be a string.',
            'company_code.max'                        => 'CompanyCode cannot exceed 255 characters.',
            'warehouse_code.required'                 => 'WarehouseCode is required.',
            'warehouse_code.string'                   => 'WarehouseCode must be a string.',
            'warehouse_code.max'                      => 'WarehouseCode cannot exceed 255 characters.',
            'receipt_id.required'                     => 'ReceiptId is required.',
            'receipt_id.string'                       => 'ReceiptId must be a string.',
            'receipt_id.max'                          => 'ReceiptId cannot exceed 255 characters.',
            'erp_order.required'                      => 'ErpOrder is required.',
            'erp_order.string'                        => 'ErpOrder must be a string.',
            'erp_order.max'                           => 'ErpOrder cannot exceed 255 characters.',
            'erp_order_type.required'                 => 'ErpOrderType is required.',
            'erp_order_type.string'                   => 'ErpOrderType must be a string.',
            'erp_order_type.max'                      => 'ErpOrderType cannot exceed 255 characters.',
            'sf_order_type.required'                  => 'SfOrderType is required.',
            'sf_order_type.string'                    => 'SfOrderType must be a string.',
            'sf_order_type.max'                       => 'SfOrderType cannot exceed 255 characters.',
            'sf_order_type.in'                        => 'SfOrderType must be 10, 20, 30, 40, 50, or 60.',
            'scheduled_receipt_date.required'         => 'ScheduledReceiptDate is required.',
            'scheduled_receipt_date.date_format'      => 'ScheduledReceiptDate must be in Y-m-d H:i:s format.',
            'transport_type.required'                 => 'TransportType is required.',
            'transport_type.string'                   => 'TransportType must be a string.',
            'transport_type.max'                      => 'TransportType cannot exceed 255 characters.',
            // 数值字段错误消息
            'total_weight.numeric'                    => 'TotalWeight must be a number.',
            'total_weight.min'                        => 'TotalWeight must be greater than or equal to 0.',
            'total_volume.numeric'                    => 'TotalVolume must be a number.',
            'total_volume.min'                        => 'TotalVolume must be greater than or equal to 0.',
            'tay_num.numeric'                         => 'TayNum must be a number.',
            'tay_num.min'                             => 'TayNum must be greater than or equal to 0.',
            'box_num.numeric'                         => 'BoxNum must be a number.',
            'box_num.min'                             => 'BoxNum must be greater than or equal to 0.',
            // Details 相关错误消息
            'details.required'                        => 'Details is required.',
            'details.array'                           => 'Details must be an array.',
            'details.min'                             => 'Details must contain at least 1 item.',
            'details.detail.required'                 => 'Detail is required.',
            'details.detail.array'                    => 'Detail must be an array.',
            'details.detail.min'                      => 'Detail must contain at least 1 item.',
            // Detail 必选字段错误消息（规则已移至 store() 手动验证，消息同步注释）
            // 'details.detail.*.sku_no.required'             => 'SkuNo is required.',
            // 'details.detail.*.sku_no.string'               => 'SkuNo must be a string.',
            // 'details.detail.*.sku_no.max'                  => 'SkuNo cannot exceed 255 characters.',
            // 'details.detail.*.qty.required'                => 'Qty is required.',
            // 'details.detail.*.qty.numeric'                 => 'Qty must be a number.',
            // 'details.detail.*.qty.min'                     => 'Qty must be greater than or equal to 0.',
            // Detail 可选字段错误消息
            // 'details.detail.*.erp_order_line_num.required' => 'ErpOrderLineNum is required.',
            // 'details.detail.*.erp_order_line_num.string'   => 'ErpOrderLineNum must be a string.',
            // 'details.detail.*.erp_order_line_num.max'      => 'ErpOrderLineNum cannot exceed 255 characters.',
            // 'details.detail.*.qty_um.string'                                     => 'QtyUm must be a string.',
            // 'details.detail.*.qty_um.max'                                        => 'QtyUm cannot exceed 255 characters.',
            // 'details.detail.*.price.numeric'                                     => 'Price must be a number.',
            // 'details.detail.*.price.min'                                         => 'Price must be greater than or equal to 0.',
            // 'details.detail.*.inventory_status.string'                           => 'InventoryStatus must be a string.',
            // 'details.detail.*.inventory_status.max'                              => 'InventoryStatus cannot exceed 255 characters.',
            // 'details.detail.*.inventory_status.in'                               => 'InventoryStatus must be 10 or 20.',
            // 'details.detail.*.lot.string'                                        => 'Lot must be a string.',
            // 'details.detail.*.lot.max'                                           => 'Lot cannot exceed 255 characters.',
            // 'details.detail.*.location.string'                                   => 'Location must be a string.',
            // 'details.detail.*.location.max'                                      => 'Location cannot exceed 255 characters.',
            // 'details.detail.*.note.string'                                       => 'Note must be a string.',
            // 'details.detail.*.note.max'                                          => 'Note cannot exceed 1024 characters.',
            // SerialNumbers 相关错误消息
            // 'details.detail.*.serial_numbers.array'                                => 'SerialNumbers must be an array.',
            // 'details.detail.*.serial_numbers.serial_number.array'                  => 'SerialNumber must be an array.',
            // 'details.detail.*.serial_numbers.serial_number.*.serial_number.string' => 'SerialNumber must be a string.',
            // 'details.detail.*.serial_numbers.serial_number.*.serial_number.max'    => 'SerialNumber cannot exceed 64 characters.',
            // Cabinets 相关错误消息
            'cabinets.array'                          => 'Cabinets must be an array.',
            'cabinets.cabinet.array'                  => 'Cabinet must be an array.',
            'cabinets.cabinet.*.cabinet_no.string'    => 'CabinetNo must be a string.',
            'cabinets.cabinet.*.cabinet_no.max'       => 'CabinetNo cannot exceed 255 characters.',
            'cabinets.cabinet.*.cabinet_type.integer' => 'CabinetType must be an integer.',
            'cabinets.cabinet.*.cabinet_num.numeric'  => 'CabinetNum must be a number.',
            'cabinets.cabinet.*.cabinet_num.min'      => 'CabinetNum must be greater than or equal to 0.',
            // Vehicles 相关错误消息
            'vehicles.array'                          => 'Vehicles must be an array.',
            'vehicles.vehicle.array'                  => 'Vehicle must be an array.',
            'vehicles.vehicle.*.vehicle_no.string'    => 'VehicleNo must be a string.',
            'vehicles.vehicle.*.vehicle_no.max'       => 'VehicleNo cannot exceed 255 characters.',
            'vehicles.vehicle.*.vehicle_type.integer' => 'VehicleType must be an integer.',
            'vehicles.vehicle.*.vehicle_num.numeric'  => 'VehicleNum must be a number.',
            'vehicles.vehicle.*.vehicle_num.min'      => 'VehicleNum must be greater than or equal to 0.',
            // 其他可选字段错误消息
            'monthly_account.string'                  => 'MonthlyAccount must be a string.',
            'monthly_account.max'                     => 'MonthlyAccount cannot exceed 255 characters.',
            'order_date.date_format'                  => 'OrderDate must be in Y-m-d H:i:s format.',
            'buyer.string'                            => 'Buyer must be a string.',
            'buyer.max'                               => 'Buyer cannot exceed 255 characters.',
            'buyer_phone.string'                      => 'BuyerPhone must be a string.',
            'buyer_phone.max'                         => 'BuyerPhone cannot exceed 256 characters.',
            'original_order_no.string'                => 'OriginalOrderNo must be a string.',
            'original_order_no.max'                   => 'OriginalOrderNo cannot exceed 255 characters.',
            'note.string'                             => 'Note must be a string.',
            'note.max'                                => 'Note cannot exceed 1024 characters.',
            'license_plate_number.string'             => 'LicensePlateNumber must be a string.',
            'license_plate_number.max'                => 'LicensePlateNumber cannot exceed 255 characters.',
            'driver.string'                           => 'Driver must be a string.',
            'driver.max'                              => 'Driver cannot exceed 255 characters.',
            'driver_calls.string'                     => 'DriverCalls must be a string.',
            'driver_calls.max'                        => 'DriverCalls cannot exceed 255 characters.',
            'trade_platform.string'                   => 'TradePlatform must be a string.',
            'trade_platform.max'                      => 'TradePlatform cannot exceed 255 characters.',
            'trade_order.string'                      => 'TradeOrder must be a string.',
            'trade_order.max'                         => 'TradeOrder cannot exceed 255 characters.',
            'carrier_code.string'                     => 'CarrierCode must be a string.',
            'carrier_code.max'                        => 'CarrierCode cannot exceed 255 characters.',
            'need_clearance_doc.boolean'              => 'NeedClearanceDoc must be a boolean.',
            'vat.string'                              => 'Vat must be a string.',
            'vat.max'                                 => 'Vat cannot exceed 255 characters.',
            'international_type.string'               => 'InternationalType must be a string.',
            'international_type.max'                  => 'InternationalType cannot exceed 255 characters.',
        ];

        return [array_merge($rules, $userDefRules), $messages];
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
     * @desc 业务规则验证
     *
     * @param         $sfUser
     * @param  array  $validatedData
     *
     * @throws LogicException
     */
    private function check($sfUser, array $validatedData): void
    {
        $receiptId = $validatedData['receipt_id'] ?? '';

        // 入库单是否已被删除
        $inboundExit = SfInboundOrder::onlyTrashed()
            ->where('sf_user_id', $sfUser->id)
            ->where('receipt_id', $receiptId)
            ->first();
        if ($inboundExit) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_RECEIPT_ID_DELETED['message'] . $receiptId, SfExpressController::ERROR_RECEIPT_ID_DELETED['code']);
        }

        // 入库单是否已存在
        $inboundExit = SfInboundOrder::query()
            ->where('sf_user_id', $sfUser->id)
            ->where('receipt_id', $receiptId)
            ->first();

        if ($inboundExit) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_DUPLICATE_RECEIPT_ID['message'] . $receiptId, SfExpressController::ERROR_DUPLICATE_RECEIPT_ID['code']);
        }
    }

    /**
     * @desc 3.5 入库单取消下发接口 DOWNLOAD_CANCEL_RECEIPT_SERVICE
     * @throws LogicException|ValidationException
     */
    public function cancelInboundOrder($receipt): bool
    {
        $preData = Helper::arrayKeyToSnake($receipt);
        $rules = self::getValidateRules($this->getRulesCancel()['rules']);
        try {
            $validatedData = validator($preData, $rules, $this->getRulesCancel()['messages'])->validate();
        } catch (ValidationException $e) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException($e->validator->errors()->first(), SfExpressController::ERROR_SF_USER_NOT_FOUND['code']);
        }

        // 货主不存在
        $sfUser = SfUser::query()->where('company_code', $validatedData['company_code'])->first();
        if (!$sfUser) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_SF_USER_NOT_FOUND['message'], SfExpressController::ERROR_SF_USER_NOT_FOUND['code']);
        }

        // 订单已经取消
        $delSfInboundOrder = SfInboundOrder::onlyTrashed()
            ->where('sf_user_id', $sfUser->id)
            ->where('receipt_id', $validatedData['order_code'])
            ->exists();
        if ($delSfInboundOrder) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_INBOUND_ORDER_ALREADY_CANCELED['message'], SfExpressController::ERROR_INBOUND_ORDER_ALREADY_CANCELED['code']);
        }

        // 入库单不存在
        $sfInboundOrder = SfInboundOrder::query()
            ->where('sf_user_id', $sfUser->id)
            ->where('receipt_id', $validatedData['order_code'])
            ->first();
        if (!$sfInboundOrder) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_INBOUND_ORDER_NOT_FOUND['message'], SfExpressController::ERROR_INBOUND_ORDER_NOT_FOUND['code']);
        }

        // 至美通入库单未创建
        if ($sfInboundOrder->inboundOrder === null) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_INBOUND_ORDER_NOT_CREATED['message'], SfExpressController::ERROR_INBOUND_ORDER_NOT_CREATED['code']);
        }

        if ($sfInboundOrder->canRunEvent('cancel')) {
            $sfInboundOrder->runEvent('cancel');
        } else {
            /** @psalm-suppress InvalidArgument */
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
            'rules'    => [
                'company_code'   => ['required', 'string', 'max:255'],// 货主编码(由顺丰提供)
                'warehouse_code' => ['required', 'string', 'max:255'],// 仓库编码(由顺丰提供)
                'order_code'     => ['required', 'string', 'max:255'],// 入库单号
                'erp_order'      => ['required', 'string', 'max:255'],// ERP订单号
            ],
            'messages' => [
                'company_code.required'   => 'CompanyCode is required',
                'company_code.string'     => 'CompanyCode is string',
                'company_code.max'        => 'CompanyCode is max 255',
                'warehouse_code.required' => 'WarehouseCode is required',
                'warehouse_code.string'   => 'WarehouseCode is string',
                'warehouse_code.max'      => 'WarehouseCode is max 255',
                'order_code.required'     => 'OrderCode is required',
                'order_code.string'       => 'OrderCode is string',
                'order_code.max'          => 'OrderCode is max 255',
                'erp_order.required'      => 'ErpOrder is required',
                'erp_order.string'        => 'ErpOrder is string',
                'erp_order.max'           => 'ErpOrder is max 255',
            ],
        ];
    }

    /**
     * @desc 处理 decimal 类型字段
     *
     * @param  array  $validatedData
     *
     * @return array
     */
    private function handleDecimalField(array $validatedData): array
    {
        $decimalFields = [
            'total_weight',
            'total_volume',
            'tay_num',
            'box_num',
        ];

        foreach ($decimalFields as $field) {
            if (array_key_exists($field, $validatedData) && empty($validatedData[$field])) {
                $validatedData[$field] = 0;
            }
        }

        return $validatedData;
    }
}
