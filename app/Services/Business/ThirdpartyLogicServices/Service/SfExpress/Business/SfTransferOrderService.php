<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfTransferOrder;
use App\Models\SfExpress\SfUser;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Repository\Abstract\InternalService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\TransferOrderService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\ShippingOrder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Throwable;

class SfTransferOrderService extends SfCustomerLabelOrderService
{
    /**
     * 存储顺丰三方上传订单数据
     *
     * @param  array  $saleOrder  销售订单数据
     * @param  int    $userId     用户ID
     *
     * @return SfTransferOrder 顺丰三方上传订单数据模型
     *
     * @throws LogicException 业务异常
     * @throws Throwable 其他异常
     */
    public function storeSfTransferOrder(array $saleOrder, int $userId): SfTransferOrder
    {
        // 预处理数据，验证数据
        $preData = Helper::arrayKeyToSnake($saleOrder);
        $rules = self::getValidateRules($this->getRules());

        try {
            $validatedData = validator($preData, $rules, $this->getMessages())->validate();
        } catch (ValidationException $e) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException($e->validator->errors()->first(), SfExpressController::ERROR_VALIDATION_FAILED['code']);
        }

        // 查询这个公司编码是否存在
        $sfUser = SfUser::where('company_code', $validatedData['company_code'])->first();
        if (!$sfUser) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_SF_USER_NOT_FOUND['message'], SfExpressController::ERROR_SF_USER_NOT_FOUND['code']);
        }

        // 业务检查
        $this->check($validatedData);

        /** @var TransferOrderService $service */
        $service = InternalService::getService(InternalService::TYPE_TRANSFER);

        // 构建至美通批量中转订单数据
        $data = $this->buildTransferOrder($validatedData, $sfUser, $userId);
        // 保存至美通批量中转订单数据
        $transferOrder = $service::store($data);

        // 构建顺丰抽象层订单数据
        $validatedData = $this->buildTransferOrderData($validatedData, $transferOrder, $sfUser, $userId);
        // 保存顺丰批量中转订单数据
        $sfTransferOrder = new SfTransferOrder($validatedData);
        $sfTransferOrder->save();

        return $sfTransferOrder;
    }

    /**
     * 业务检查
     *
     * @param  array  $validatedData
     *
     * @throws LogicException
     * @throws Throwable
     */
    private function check(array $validatedData): void
    {
        // 重复下单检测是否已经创建过订单  保证幂等性 重试的时候，transaction_id 不会变化 以shipment_id为准
        $sfTransferOrder = SfTransferOrder::where([
            'shipment_id' => $validatedData['shipment_id']
        ])->exists();
        if ($sfTransferOrder) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_ORDER_ALREADY_EXISTS['message'], SfExpressController::ERROR_ORDER_ALREADY_EXISTS['code']);
        }

        // 检查相同订单号是不是已经被取消过
        $canceledSfCustomerLabelOrder = SfTransferOrder::onlyTrashed()->where([
            'shipment_id' => $validatedData['shipment_id']
        ])->exists();
        if ($canceledSfCustomerLabelOrder) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_ORDER_ALREADY_CANCELED['message'], SfExpressController::ERROR_ORDER_ALREADY_CANCELED['code']);
        }

        // 检查仓库是否支持
        if (!SfTools::checkSupportWarehouseCode(SfTools::mapWarehouseCode($validatedData['warehouse_code']))) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_WAREHOUSE_CODE_NOT_SUPPORTED['message'], SfExpressController::ERROR_WAREHOUSE_CODE_NOT_SUPPORTED['code']);
        }

        // 检查物流渠道是否支持 顺丰这边同意会传 carrier & carrier_product 字段
        // if ($validatedData['carrier_product'] && !SfTools::checkBulkSupportLogisticsProduct(SfTools::mapWarehouseCode($validatedData['warehouse_code']), $validatedData['carrier_product'])) {
        //     /** @psalm-suppress InvalidArgument */
        //     throw new LogicException(SfExpressController::ERROR_CARRIER_NOT_SUPPORTED['message'], SfExpressController::ERROR_CARRIER_NOT_SUPPORTED['code']);
        // }
    }


    /**
     * 构建至美通批量中转订单数据
     *
     * @param  array   $validatedData  顺丰订单数据
     * @param  SfUser  $sfUser         顺丰用户模型
     * @param  int     $userId         用户ID
     *
     * @return array       构建好的批量中转订单数据
     *
     * @throws LogicException|Throwable 业务异常
     */
    private function buildTransferOrder(array $validatedData, SfUser $sfUser, int $userId): array
    {
        // 拿出顺丰订单中的订单明细
        $orderDetails = $validatedData['order_details']['OrderDetail'] ?? [];

        // 提取顺丰订单明细中所有的SkuNo
        $allSkus = collect($orderDetails)->pluck('SkuNo')->unique()->toArray();

        // 如果有不存在的SkuNo报错
        $existingSkus = SfCommodity::whereIn('sku_no', $allSkus)->where('sf_user_id', $sfUser->id)->get();
        $missingSkus = array_diff($allSkus, $existingSkus->pluck('sku_no')->toArray());
        if (!empty($missingSkus)) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_SF_SKU_NOT_FOUND['message'] . implode(', ', $missingSkus), SfExpressController::ERROR_SF_SKU_NOT_FOUND['code']);
        }

        // 按 SkuNo 聚合数量，并映射为至美通商品ID + 数量
        $commodities = $this->getItems($orderDetails, $existingSkus);


        $formData = [
            'consigneeAddress'    => [
                'company_name' => 'SF', // 由于后面会检查这个必填所以这里写一个固定值
                'city'         => $validatedData['receiver_city'] ?? '',
                'country'      => $validatedData['receiver_country'] ?? '',
                'postal_code'  => $validatedData['receiver_zip_code'] ?? '',
                'street1'      => $validatedData['receiver_address'] ?? '',
                'state'        => $validatedData['receiver_province'] ?? ''
            ],
            'reference_1'         => 'sf_order_' . $validatedData['erp_order'],
            'sub_box_type'        => false, // 固定为不混合分装sku
            'third_part_order_id' => $validatedData['shipment_id'],
        ];


        return [
            'is_transport' => false, // 非转运固定
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => SfTools::getWarehouse($validatedData['warehouse_code'])->id,
            'user_id'      => $userId,
            'ref_no'       => $validatedData['erp_order'],
            'commodities'  => $commodities,
            'boxes'        => [],
            'form_data'    => $formData
        ];
    }


    /**
     * 按 SkuNo 聚合数量，并映射为系统商品ID + 数量
     *
     * @param  array       $orderDetails
     * @param  Collection  $existingSkus
     *
     * @return array
     */
    protected function getItems(array $orderDetails, Collection $existingSkus): array
    {
        // sku => SfCommodity
        $sfCommodityMap = collect($existingSkus)->keyBy('sku_no');

        // 转换函数：将原始数量校验并转为正整数
        $toIntQty = function ($rawQty): int {
            $numQty = is_numeric($rawQty) ? (float)$rawQty : 0.0;
            if (fmod($numQty, 1.0) != 0.0) {
                /** @psalm-suppress InvalidArgument */
                throw new LogicException(SfExpressController::ERROR_ITEM_QUANTITY_INVALID['message'], SfExpressController::ERROR_ITEM_QUANTITY_INVALID['code']);
            }
            // 已在上方确保 $numQty 为整数值，因此无需 round，直接强转为 int
            $intQty = (int)$numQty;
            if ($intQty <= 0) {
                /** @psalm-suppress InvalidArgument */
                throw new LogicException(SfExpressController::ERROR_ITEM_QUANTITY_NOT_POSITIVE['message'], SfExpressController::ERROR_ITEM_QUANTITY_NOT_POSITIVE['code']);
            }
            return $intQty;
        };

        // 链式 + 箭头函数：按 SkuNo 聚合为整数数量
        return collect($orderDetails)
            ->groupBy('SkuNo')
            ->map(fn($rows, $sku) => [
                'SkuNo' => $sku,
                'Qty'   => (int)collect($rows)->reduce(fn($carry, $row) => $carry + $toIntQty($row['ItemQuantity'] ?? 0), 0),
            ])->map(fn($g) => [
                'id'          => $sfCommodityMap->get($g['SkuNo'])->commodity_id,
                'count'       => (int)$g['Qty'],
                'newBarcodes' => []
            ])->values()->toArray();
    }


    /**
     * @desc 构建顺丰抽象层订单数据
     *
     * @param  array               $validatedData
     * @param  OutboundOrder|null  $transferOrder
     * @param  SfUser              $sfUser
     * @param  int                 $userId
     *
     * @return array
     */
    private function buildTransferOrderData(array $validatedData, ?OutboundOrder $transferOrder, SfUser $sfUser, int $userId): array
    {
        // 将顺丰抽象成数据中的 user_def1 ~ user_def50 提取到一个单独的数组中
        $userDefs = [];
        for ($i = 1; $i <= 50; $i++) {
            $key = "user_def$i";
            if (isset($validatedData[$key])) {
                $userDefs[$key] = $validatedData[$key];
                unset($validatedData[$key]); // 从主数据中移除
            }
        }

        // 特殊处理 decimal 字段 顺丰这边有可能传的是 空字符串
        $validatedData = $this->handleDecimalField($validatedData);

        // 关联至美通批量中转订单数据和顺丰抽象层订单数据
        $validatedData['outbound_order_id'] = $transferOrder->id;
        $validatedData['user_defs'] = $userDefs;
        // 归属的顺丰用户ID应来自 company_code 匹配到的 SfUser
        $validatedData['sf_user_id'] = $sfUser->id;
        // 归属的系统用户ID
        $validatedData['user_id'] = $userId;

        return $validatedData;
    }
}
