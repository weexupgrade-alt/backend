<?php

namespace App\Http\Controllers\Api\Temu;

use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryOrderLists;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class OutboundOrderFeeController extends TemuController
{
    const PLATFORM_FEE_TYPE = [
        0 => ['运费'],                                 //基础物流费
        1 => ['附加费'],                               //常规附加费
        2 => ['季节费'],                               //常规附加费-旺季附加费
        3 => ['偏远费'],                               //偏远地区附加费
        4 => ['住宅费'],                               //住址附加费
        5 => [],                                      //住址附加费-旺季附加费
        6 => ['燃油费'],                               //燃油附加费
        7 => ['签收费', '处理费', '包材费', '服务费', '超长费', '超重费', '超大件附加费'] //其它
    ];


    const  MAPPING_EN = [
        'charge_name_shipping' => '运费',
        'charge_name_calsur' => '附加费',
        'charge_name_sigcon' => '签收费',
        'charge_name_handle' => '处理费',
        'charge_name_packing' => '包材费',
        'charge_name_service' => '服务费',
        'charge_name_fuel' => '燃油费',
        'charge_name_residence' => '住宅费',
        'charge_name_address_remote' => '偏远费',
        'charge_name_over_long' => '超长费',
        'charge_name_over_weight' => '超重费',
        'charge_name_over_large' => '超大件附加费',
        'charge_name_busy_season' => '季节费'
    ];

    const MAPPING_CH = [
        '运费' => 'charge_name_shipping',
        '附加费' => 'charge_name_calsur',
        '签收费' => 'charge_name_sigcon',
        '处理费' => 'charge_name_handle',
        '包材费' => 'charge_name_packing',
        '服务费' => 'charge_name_service',
        '燃油费' => 'charge_name_fuel',
        '住宅费' => 'charge_name_residence',
        '偏远费' => 'charge_name_address_remote',
        '超长费' => 'charge_name_over_long',
        '超重费' => 'charge_name_over_weight',
        '超大件附加费' => 'charge_name_over_large',
        '季节费' => 'charge_name_busy_season'
    ];

    /**
     * 1 => '库内',
     * 2 => '尾程派送',
     * 3 => '尾程退货',
     * 4 => '尾程其它'
     */
    const INNER_WAREHOUSE_FEE_CODE = 1;

    const TAIL_DELIVERY_FEE_CODE = 2;

    const TAIL_RETURN_FEE_CODE = 3;

    const TAIL_OTHER_FEE_CODE = 4;


    // 总费用 = 库内费用 + 尾程退货费 + 尾程派送费 + 尾程其它费
    const TOTAL_FEE = [
        '运费', '附加费', '签收费', '处理费', '包材费', '服务费', '燃油费', '住宅费', '偏远费', '超长费', '超重费', '超大件附加费', '季节费'
    ];
    // 库内费用
    const INNER_WAREHOUSE_FEE = [
        '运费', '处理费', '包材费', '服务费'
    ];
    // 尾程退货费
    const TAIL_RETURN_FEE = [];
    // 尾程派送费
    const TAIL_DELIVERY_FEE = [
        '燃油费', '住宅费', '偏远费', '超长费', '超重费', '超大件附加费', '季节费'
    ];
    // 尾程其它费
    const TAIL_OTHER_FEE = [
        '签收费', '附加费'
    ];


    /**
     * @desc   4.2 获取出库订单费用
     * bg.certified.warehouse.order.getOutboundOrderFee
     * @param Request $request
     * @return array
     */
    public function getOutboundOrderFee(Request $request): array
    {
        $preData = $this->preRequest($request);
        $batchOrderNo = $preData['batchOrderNo'];
        $userId = $preData['userId'];

        $temuQueryBatchOrder = TemuQueryBatchOrder::where('batch_order_no', $batchOrderNo)
            ->where('user_id', $userId)
            ->first();

        if (!$temuQueryBatchOrder) {
            return [
                'success' => false,
                'errorCode' => 1001,
                'errorMsg' => '批单不存在',
                'result' => [],
                'serverTime' => time(),
            ];
        }

        // 从批单查询子订单
        $orders = $temuQueryBatchOrder->orderList->load('outboundOder');

        // 获取费用
        $result = $this->feeResult($orders, $this->getTemplate());

        return [
            'success' => true,
            'errorCode' => 0,
            'errorMsg' => '',
            'result' => $result,
            'serverTime' => time(),
        ];
    }

    /**
     * 预处理请求数据
     * @param $request
     * @return array
     */
    private function preRequest($request): array
    {
        // TODO 是否要保存 @肖铭
        $cwAccessToken = $request->json('cwAccessToken');
        $cwCustomCode = $request->json('cwCustomCode');
        $cwProviderCode = $request->json('cwProviderCode');
        $cwProviderName = $request->json('cwProviderName');
        $platform = $request->json('platform');
        $batchOrderNo = $request->json('batchOrderNo');
        $userId = auth()->id ?? 80000;

        return compact(
            'cwAccessToken',
            'cwCustomCode',
            'cwProviderCode',
            'cwProviderName',
            'platform',
            'batchOrderNo',
            'userId'
        );
    }

    /**
     * 获取平台费用类型
     * @param string $name
     * @return int
     */
    private function getPlatformFeeType(string $name): int
    {
        return collect(self::PLATFORM_FEE_TYPE)
            ->filter(fn($subArray) => in_array($name, $subArray))
            ->keys()
            ->first();
    }


    /**
     * 获取费用模板
     * @return array
     */
    private function getTemplate(): array
    {
        return [
            'weight' => 0,                     // 总重量 mg
            'length' => 0,                     // 总长 mm
            'width' => 0,                      // 总宽 mm
            'height' => 0,                     // 总高 mm
            'volume' => 0,                     // 总体积 mm3
            'volumeWeight' => 0,               // 体积重量 mm3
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
     * 计算费用
     * @param Collection $orders
     * @param array $returnData
     * @return array
     */
    private function feeResult(Collection $orders, array $returnData): array
    {
        // TODO:确认一个批单拆成两单或多单的情况下，费用如何计算&长宽高重量体积重计算方式

        /**
         * @var $order TemuQueryOrderLists
         */
        foreach ($orders as $order) {
            $priceTable = $order->outboundOder->price_table;                                            // 单个订单的价格表
            $actualLength = $order->outboundOder->actual_length;                                        // 单个订单的实际长
            $actualWidth = $order->outboundOder->actual_width;                                          // 单个订单的实际宽
            $actualHeight = $order->outboundOder->actual_height;                                        // 单个订单的实际长高
            $actualWeight = $order->outboundOder->actual_weight;                                        // 单个订单的实际重量
            $returnData['weight'] += $actualWeight * 1000;                                              // 总重量 mg
            $returnData['length'] = max($returnData['length'], $actualLength * 10);                       // 总长 mm 取最大值
            $returnData['width'] = max($returnData['width'], $actualWidth * 10);                         // 总宽 mm 取最大值
            $returnData['height'] = max($returnData['height'], $actualHeight * 10);                       // 总高 mm 取最大值
            $returnData['volume'] = max($returnData['length'] * $returnData['width'] * $returnData['height'], $actualLength * $actualWidth * $actualHeight * 1000);   // 总体积 mm3
            $returnData['volumeWeight'] = max($returnData['volume'] / 5000, $actualWeight * 1000);  // 体积重量 mm3
            $returnData['chargeWeight'] += $actualHeight * 1000;            // 计费重量 mg
            $currentCurrency = $order->outboundOder->currency;              // 当前订单币种
            $returnData['currency'] = $currentCurrency;                     // 币种
            $returnData['totalFee'] = bcadd($returnData['totalFee'], $priceTable['sum'], 2);                  // 总费用

            foreach ($priceTable['items'] as $item) {
                $feeData = [
                    'fee' => $item['price'],
                    'currency' => $currentCurrency,
                    'feeDesc' => self::MAPPING_EN[self::MAPPING_CH[$item['name']]],
                    'feeCode' => self::MAPPING_CH[$item['name']],
                    'platformFeeType' => $this->getPlatformFeeType($item['name']),
                ];

                if (in_array($item['name'], self::INNER_WAREHOUSE_FEE)) {
                    $returnData['innerWarehouseFee'] = bcadd($returnData['innerWarehouseFee'], $item['price'], 2);
                    $feeData['feeType'] = self::INNER_WAREHOUSE_FEE_CODE;
                } elseif (in_array($item['name'], self::TAIL_DELIVERY_FEE)) {
                    $returnData['tailDeliveryFee'] = bcadd($returnData['tailDeliveryFee'], $item['price'], 2);
                    $feeData['feeType'] = self::TAIL_DELIVERY_FEE_CODE;
                } elseif (in_array($item['name'], self::TAIL_OTHER_FEE)) {
                    $returnData['tailOtherFee'] = bcadd($returnData['tailOtherFee'], $item['price'], 2);
                    $feeData['feeType'] = self::TAIL_OTHER_FEE_CODE;
                } elseif (in_array($item['name'], self::TAIL_RETURN_FEE)) {
                    $returnData['tailReturnFee'] = bcadd($returnData['tailReturnFee'], $item['price'], 2);
                    $feeData['feeType'] = self::TAIL_RETURN_FEE_CODE;
                }

                $returnData['feeList'][] = $feeData;
            }
        }

        return $returnData;
    }
}
