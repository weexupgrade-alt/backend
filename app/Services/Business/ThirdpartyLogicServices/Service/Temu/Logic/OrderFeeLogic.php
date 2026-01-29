<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Logic;

use App\Exceptions\LogicException;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\ShippingOrder;

class OrderFeeLogic
{
    public const PLATFORM_FEE_TYPE = [
        0 => ['SHIPPING'],                                              //基础物流费
        1 => ['OVER_LONG', 'OVER_WEIGHT', 'OVER_LARGE'],                //常规附加费
        2 => ['BUSY_SEASON'],                                           //常规附加费-旺季附加费
        3 => ['ADDRESS_REMOTE', 'CALSUR'],                              //偏远地区附加费
        4 => ['RESIDENCE'],                                             //住址附加费
        5 => [],                                                        //住址附加费-旺季附加费
        6 => ['FUEL'],                                                  //燃油附加费
        7 => ['SIGCON', 'HANDLE', 'PACKING', 'SERVICE']                 //其它
    ];

    /**
     * 1 => '库内',
     * 2 => '尾程派送',
     * 3 => '尾程退货',
     * 4 => '尾程其它'
     */
    public const INNER_WAREHOUSE_FEE_CODE = 1;

    public const TAIL_DELIVERY_FEE_CODE = 2;

    public const TAIL_RETURN_FEE_CODE = 3;

    public const TAIL_OTHER_FEE_CODE = 4;


    // 总费用 = 库内费用 + 尾程退货费 + 尾程派送费 + 尾程其它费
    public const TOTAL_FEE = [
        'SHIPPING', 'HANDLE', 'PACKING', 'SERVICE', 'FUEL', 'RESIDENCE', 'ADDRESS_REMOTE',
        'OVER_LONG', 'OVER_WEIGHT', 'OVER_LARGE', 'BUSY_SEASON', 'SIGCON', 'CALSUR'
    ];

    // 库内费用
    public const INNER_WAREHOUSE_FEE = [
        'HANDLE', 'PACKING', 'SERVICE'
    ];

    // 尾程退货费
    public const TAIL_RETURN_FEE = [];

    // 尾程派送费
    public const TAIL_DELIVERY_FEE = [
        'SHIPPING', 'FUEL', 'RESIDENCE', 'ADDRESS_REMOTE', 'OVER_LONG', 'OVER_WEIGHT', 'OVER_LARGE','BUSY_SEASON'
    ];

    // 尾程其它费
    public const TAIL_OTHER_FEE = [
        'SIGCON', 'CALSUR'
    ];


    /**
     * 获取平台费用类型
     * @param string $name
     * @return int
     */
    public static function getPlatformFeeType(string $name): int
    {
        // 找不到费用类型时返回 7(其他)
        return collect(self::PLATFORM_FEE_TYPE)
            ->filter(fn ($subArray) => in_array($name, $subArray))
            ->keys()
            ->first() ?? 7;
    }

    /**
     * 获取费用模板
     * @return array
     */
    public static function getTemplate(): array
    {
        return [
            'weight' => 0,                      // 总重量 mg
            'length' => 0,                      // 总长 mm
            'width' => 0,                       // 总宽 mm
            'height' => 0,                      // 总高 mm
            'volume' => 0,                      // 总体积 mm3
            'volumeWeight' => 0,                // 体积重量 mm3
            'chargeWeight' => 0,                // 计费重量 mg
            'currency' => 'USD',                // 币种
            'totalFee' => 0,                    // 总费用
            'innerWarehouseFee' => 0,           // 库内费用
            'tailReturnFee' => 0,               // 尾程退货费  尾程派送失败收取的费用，若不存在该费用项返回 0
            'tailDeliveryFee' => 0,             // 尾程派送费  派送费、超长超重、燃油费等
            'tailOtherFee' => 0,                // 尾程其它费  保险、成人签收等
            'feeList' => []
        ];
    }


    /**
     * 计算小包出库单费用
     * @param TemuQueryBatchOrder $temuQueryBatchOrder
     * @return array
     * @throws LogicException
     */
    public static function getOutboundOrderFeeResult(TemuQueryBatchOrder $temuQueryBatchOrder): array
    {
        $codeMapping = TemuTools::getChargeNamesMapping('chinese_name', 'name');
        $orders = $temuQueryBatchOrder->orderList->load('outboundOrder');
        $returnData = self::getTemplate();

        /**
         * @var TemuQueryBatchOrderList $order
         */
        foreach ($orders as $order) {
            $currentCurrency             = $order->outboundOrder->currency;                                         // 当前订单币种
            $shippingChannel             = $order->outboundOrder->getShippingChannel();                             // 获取渠道
            $volumeWeight                = $shippingChannel->volumeWeight($order->outboundOrder, 'g');          // 体积重量
            $chargeWeight                = $shippingChannel->shippingWeight($order->outboundOrder, 'g');        // 计费重量
            $priceTable                  = $order->outboundOrder->price_table;                                      // 单个订单的价格表
            $actualLength                = $order->outboundOrder->length;                                           // 单个订单的实际长
            $actualWidth                 = $order->outboundOrder->width;                                            // 单个订单的实际宽
            $actualHeight                = $order->outboundOrder->height;                                           // 单个订单的实际长高
            $actualWeight                = $order->outboundOrder->weight;                                           // 单个订单的实际重量
            $actualVolume                = $order->outboundOrder->calcVolume();                                     // 单个订单的实际体积
            $returnData['length']        = max($returnData['length'], $actualLength * 10);                   // 总长 mm 取最大值
            $returnData['width']         = max($returnData['width'], $actualWidth * 10);                    // 总宽 mm 取最大值
            $returnData['height']        = max($returnData['height'], $actualHeight * 10);                  // 总高 mm 取最大值
            $returnData['volume']        = max($returnData['volume'], $actualVolume * 1000);                // 总体积 mm3
            $returnData['volumeWeight']  = max($returnData['volumeWeight'], $volumeWeight * 1000);          // 体积重量 mm3
            $returnData['chargeWeight'] += $chargeWeight * 1000;                                                    // 计费重量 mg
            $returnData['weight']       += $actualWeight * 1000;                                                    // 总重量 mg
            $returnData['currency']      = $currentCurrency;                                                        // 币种
            $returnData['totalFee']      = bcadd($returnData['totalFee'], $priceTable['sum'], 2);              // 总费用

            foreach ($priceTable['items'] as $item) {
                $feeCode = $codeMapping[$item['name']];
                $feeData = [
                    'fee' => $item['price'],
                    'currency' => $currentCurrency,
                    'feeDesc' => $item['name'],
                    'feeCode' => $feeCode,
                    'platformFeeType' => self::getPlatformFeeType($feeCode)
                ];

                if (in_array($feeCode, self::INNER_WAREHOUSE_FEE)) {
                    $returnData['innerWarehouseFee'] = bcadd($returnData['innerWarehouseFee'], $item['price'], 2);
                    $feeData['feeType'] = self::INNER_WAREHOUSE_FEE_CODE;
                } elseif (in_array($feeCode, self::TAIL_DELIVERY_FEE)) {
                    $returnData['tailDeliveryFee'] = bcadd($returnData['tailDeliveryFee'], $item['price'], 2);
                    $feeData['feeType'] = self::TAIL_DELIVERY_FEE_CODE;
                } elseif (in_array($feeCode, self::TAIL_OTHER_FEE)) {
                    $returnData['tailOtherFee'] = bcadd($returnData['tailOtherFee'], $item['price'], 2);
                    $feeData['feeType'] = self::TAIL_OTHER_FEE_CODE;
                } elseif (in_array($feeCode, self::TAIL_RETURN_FEE)) {
                    $returnData['tailReturnFee'] = bcadd($returnData['tailReturnFee'], $item['price'], 2);
                    $feeData['feeType'] = self::TAIL_RETURN_FEE_CODE;
                }

                $returnData['feeList'][] = $feeData;
            }
        }
        // TODO:后续做统一精度处理
        $returnData['volumeWeight'] = (int) $returnData['volumeWeight'];
        $returnData['chargeWeight'] = (int) $returnData['chargeWeight'];
        $returnData['weight'] = (int) $returnData['weight'];
        return $returnData;
    }

    /**
     * 计算大宗带面单费用 - 不包含运费
     * @param TemuQueryCustomerLabelBatchOrder $temuQueryBulkBatchOrder
     * @return array
     * @throws LogicException
     */
    public static function getBulkOutboundOrderFeeResult(TemuQueryCustomerLabelBatchOrder $temuQueryBulkBatchOrder): array
    {
        $codeMapping = TemuTools::getChargeNamesMapping('chinese_name', 'name');
        $orders = $temuQueryBulkBatchOrder->bulkOrderList->load('bulkOutboundOrder');
        $returnData = self::getTemplate();
        foreach ($orders as $order) {
            $dimensions                  = ShippingOrder::getDimensions($order->bulkOutboundOrder);
            $actualWeight                = ShippingOrder::itemsSumWeight($order->bulkOutboundOrder->items);  // 单个订单的实际重量
            $currentCurrency             = $order->bulkOutboundOrder->currency;                              // 当前订单币种
            $priceTable                  = $order->bulkOutboundOrder->price_table;                           // 单个订单的价格表
            $actualLength                = $dimensions['length'];                                            // 单个订单的实际长
            $actualWidth                 = $dimensions['width'];                                             // 单个订单的实际长
            $actualHeight                = $dimensions['height'];                                            // 单个订单的实际长
            $actualVolume                = $order->bulkOutboundOrder->calculateTotalVolume();                // 单个订单的实际体积
            $volumeWeight                = 0;                                                                // 体积重量
            $chargeWeight                = max($actualWeight, $volumeWeight);                                // 计费重量
            $returnData['length']        = max($returnData['length'], $actualLength * 10);                   // 总长 mm 取最大值
            $returnData['width']         = max($returnData['width'], $actualWidth * 10);                     // 总宽 mm 取最大值
            $returnData['height']        = max($returnData['height'], $actualHeight * 10);                   // 总高 mm 取最大值
            $returnData['volume']        = max($returnData['volume'], $actualVolume * 1000);                 // 总体积 mm3
            $returnData['volumeWeight']  = max($returnData['volumeWeight'], $volumeWeight * 1000);           // 体积重量 mm3
            $returnData['chargeWeight'] += $chargeWeight * 1000;                                             // 计费重量 mg
            $returnData['weight']       += $actualWeight * 1000;                                             // 总重量 mg
            $returnData['currency']      = $currentCurrency;                                                 // 币种
            $returnData['totalFee']      = bcadd($returnData['totalFee'], $priceTable['sum'], 2);            // 总费用

            foreach ($priceTable['items'] as $item) {
                $feeCode = $codeMapping[$item['name']];
                $feeData = [
                    'fee' => $item['price'],
                    'currency' => $currentCurrency,
                    'feeDesc' => $item['name'],
                    'feeCode' => $feeCode,
                    'platformFeeType' => self::getPlatformFeeType($feeCode)
                ];

                if (in_array($feeCode, self::INNER_WAREHOUSE_FEE)) {
                    $returnData['innerWarehouseFee'] = bcadd($returnData['innerWarehouseFee'], $item['price'], 2);
                    $feeData['feeType'] = self::INNER_WAREHOUSE_FEE_CODE;
                } elseif (in_array($feeCode, self::TAIL_DELIVERY_FEE)) {
                    $returnData['tailDeliveryFee'] = bcadd($returnData['tailDeliveryFee'], $item['price'], 2);
                    $feeData['feeType'] = self::TAIL_DELIVERY_FEE_CODE;
                } elseif (in_array($feeCode, self::TAIL_OTHER_FEE)) {
                    $returnData['tailOtherFee'] = bcadd($returnData['tailOtherFee'], $item['price'], 2);
                    $feeData['feeType'] = self::TAIL_OTHER_FEE_CODE;
                } elseif (in_array($feeCode, self::TAIL_RETURN_FEE)) {
                    $returnData['tailReturnFee'] = bcadd($returnData['tailReturnFee'], $item['price'], 2);
                    $feeData['feeType'] = self::TAIL_RETURN_FEE_CODE;
                }

                $returnData['feeList'][] = $feeData;
            }
        }
        // TODO:后续做统一精度处理
        $returnData['volumeWeight'] = (int) $returnData['volumeWeight'];
        $returnData['chargeWeight'] = (int) $returnData['chargeWeight'];
        $returnData['weight'] = (int) $returnData['weight'];
        return $returnData;
    }
}
