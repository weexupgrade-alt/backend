<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Logic;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\Tiktok\TiktokQueryOrder;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Exceptions\TiktokException;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Tools\TikTokTools;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Illuminate\Support\Collection;
use Throwable;

class ShippingChannelLogic
{
    // 一件代发支持的物流渠道迁移到配置文件
    public const SHIPPING_CHANNEL_KEY = [
        'DHL_EC_EXP_PLUS',
        'UPS_GRD',
        'ZIPTO_EXP_PLUS',
        'DHL_EC_EXP',
        'ZIPTO_EXP',
        'DHL_EC_MAX',
        'FedEx_GRD_LARGE'
    ];


    /**
     * @desc 获取可用的物流渠道
     *
     * @param  string  $warehouseCode
     *
     * @return array
     */
    public static function getAvailableShippingChannel(string $warehouseCode): array
    {
        $warehouseId = Warehouse::where('code', $warehouseCode)->value('id');
        return array_intersect(WarehouseShippingChannel::getWarehouseBindChannelList($warehouseId), array_keys(config('tiktok.carrier_map')));
    }

    /**
     * @desc 获取包裹最低运费的物流渠道
     *
     * @param  TkOriginalOrder  $order
     * @param  array            $address
     * @param  array            $package
     *
     * @return string
     * @throws TiktokException
     */
    public static function getShippingChannelKey(TkOriginalOrder $order, array $address, array $package): string
    {
        $feeList = self::computeShippingChannelFee($order, $address, $package);
        $lowestFeeItem = $feeList
            ->filter(fn ($item) => $item['canDelivery'])
            ->sortBy(fn ($item) => $item['totalFee'])
            ->first();

        if (!$lowestFeeItem) {
            throw new TiktokException(TiktokException::UN_CAN_USED_LOGISTICS_PRODUCT_CODE['msg'], TiktokException::UN_CAN_USED_LOGISTICS_PRODUCT_CODE['code']);
        }
        // 日志记录运费预估结果
        self::saveLog($feeList, $order, $address, $package);

        return $lowestFeeItem['logisticsProductCode'];
    }


    /**
     * @desc 保存包裹运费预估结果
     *
     * @param  Collection       $feeList
     * @param  TkOriginalOrder  $order
     * @param  array            $address
     * @param  array            $package
     *
     * @return void
     */
    private static function saveLog(Collection $feeList, TkOriginalOrder $order, array $address, array $package): void
    {
        Helper::writeLog('tiktok-compute-shipping-channel-fee', [
            'order'   => $order,
            'address' => $address,
            'package' => $package,
            'feeList' => $feeList
        ], Feishu::LEVEL_INFO);
    }


    /**
     * @desc 计算包裹不同物流渠道的费用
     *
     * @param  TkOriginalOrder  $order
     * @param  array            $address
     * @param  array            $package
     *
     * @return Collection
     */
    private static function computeShippingChannelFee(TkOriginalOrder $order, array $address, array $package): Collection
    {
        return collect(self::getAvailableShippingChannel($order->warehouse_code))
            ->map(function ($channel) use ($order, $address, $package) {
                $packageId = $package['package_id'];
                $userId = $order->user_id;
                $regionCode = $address['country'];
                $stateName = $address['state'];
                $cityName = $address['city'];
                $postCode = $address['postal_code'];
                $warehouseCode = $order->warehouse_code;
                $feeTemplate = self::getFeeTemplate();
                $logisticsProductCode = $channel;

                try {
                    $splitOrderFeeList = collect([$package])
                        ->map(function ($package) use ($regionCode, $stateName, $cityName, $postCode, $warehouseCode, $userId, $logisticsProductCode) {
                            $newPackage = $package['items']->values();

                            return self::createOrder($regionCode, $stateName, $cityName, $postCode, $warehouseCode, $logisticsProductCode, $newPackage, $userId);
                        })
                        ->reduce(function ($carry, $item) {
                            // 对这个批单下的所有包裹进行费用累加
                            foreach ($item['items'] as $chargeItem) {
                                $chargePrice = $chargeItem['price'];
                                $chargeName = $chargeItem['chargeName'];
                                // 高精度计算保留两位小数
                                $carry[$chargeName] = bcadd($carry[$chargeName], $chargePrice, 2);
                                $carry['total'] = bcadd($carry['total'], $chargePrice, 2);
                                $carry['currency'] = $chargeItem['currency'];
                            }

                            return $carry;
                        }, $feeTemplate);
                    $feeList = self::getFeeList($splitOrderFeeList);

                    return [
                        'packageId'            => $packageId,
                        'canDelivery'          => true,                                                 // 是否可派送
                        'canNotDeliveryReason' => '',                                                   // 不可派送原因
                        'currency'             => $splitOrderFeeList['currency'],                       // 币种仓库拿的
                        'cwWarehouseCode'      => $warehouseCode,
                        'logisticsProductCode' => $logisticsProductCode,
                        'totalFee'             => $splitOrderFeeList['total'],                          // 总费用
                        'feeList'              => $feeList
                    ];
                } catch (Throwable $e) {
                    return [
                        'packageId'            => $packageId,
                        'canDelivery'          => false,
                        'canNotDeliveryReason' => $e->getMessage(),
                        'currency'             => TemuTools::getWarehouse($warehouseCode)->currency,            // 如果异常返回下单仓库币种
                        'cwWarehouseCode'      => $warehouseCode,
                        'logisticsProductCode' => $logisticsProductCode,
                        'totalFee'             => "0",                                                          // 异常费用返回字符串
                        // 'feeList'              => []
                    ];
                }
            });
    }


    /**
     * @desc 生成tiktok的费用列表
     *
     * @param  mixed  $splitOrderFeeList
     *
     * @return array
     */
    private static function getFeeList(mixed $splitOrderFeeList): array
    {
        $mapping = TikTokTools::getChargeNamesMapping('name', 'chinese_name');

        $feeList = [];

        foreach ($splitOrderFeeList as $key => $value) {
            if ($key === 'total' || $key === 'currency' || $value === 0) {
                continue;
            }
            $feeList[] = [
                'currency' => $splitOrderFeeList['currency'],
                'fee'      => $value,
                'feeCode'  => $key,
                'feeDesc'  => $mapping[$key]
            ];
        }

        return $feeList;
    }

    /**
     * @desc 小包运费预估
     *
     * @param  string      $regionCode
     * @param  string      $stateName
     * @param  string      $cityName
     * @param  string      $postCode
     * @param  string      $warehouseCode
     * @param  string      $logisticsProductCode
     * @param  Collection  $package
     * @param              $userId
     *
     * @return array
     * @throws LogicException|TiktokException
     */
    private static function createOrder(string $regionCode, string $stateName, string $cityName, string $postCode, string $warehouseCode, string $logisticsProductCode, Collection $package, $userId): array
    {
        // 检查仓库是否支持
        if (!TikTokTools::checkSupportWarehouseCode($warehouseCode)) {
            throw new TiktokException(TiktokException::UN_SUPPORT_WAREHOUSES['msg'], TiktokException::UN_SUPPORT_WAREHOUSES['code']);
        }
        // 检查物流渠道是否支持
        if (!TikTokTools::checkSupportLogisticsProduct($warehouseCode, $logisticsProductCode)) {
            throw new TiktokException(TiktokException::UN_SUPPORT_SHIPPING_CHANNEL['msg'], TiktokException::UN_SUPPORT_SHIPPING_CHANNEL['code']);
        }

        $mapping = TikTokTools::getChargeNamesMapping('chinese_name', 'name');

        $warehouseId = Warehouse::where('code', $warehouseCode)->value('id');
        $orderData = [
            'shipping_channel_key'  => $logisticsProductCode,
            'warehouse_id'          => $warehouseId,
            'shipping_channel_meta' => null,
            'order_type'            => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'is_package'            => false,
            'is_sigcon'             => false,
            'user_id'               => $userId,
        ];

        // 创建模拟小包出库单
        $order = new TiktokQueryOrder($orderData);
        $addressData = [
            'country'      => $regionCode,
            'contact_name' => 'tiktok',
            'state'        => $stateName,
            'city'         => $cityName,
            'street1'      => 'street1',
            'postal_code'  => $postCode
        ];
        // 模拟地址
        $address = (object)$addressData;
        $items = [];
        foreach ($package->toArray() as $item) {
            $commodity = Commodity::where(['id' => $item['key'], 'user_id' => $userId])->first();
            if (!$commodity) {
                throw new TiktokException(TiktokException::UN_SUPPORT_COMMODITY['msg'], TiktokException::UN_SUPPORT_COMMODITY['code']);
            }
            $items[] = (object)[
                'commodity_id' => $commodity->id,
                'commodity'    => $commodity,
                'count'        => $item['count'],
            ];
        }

        $order->setMockOrderAddress($address);
        $order->setCurrency();
        $order->setItems(collect($items));
        // 检查验证当前物流渠道是否可用
        $order->validateShippingChannel();
        $priceTable = $order->getPriceTableAttribute();
        foreach ($priceTable['items'] as &$priceItem) {
            $priceItem['currency'] = $order->getCurrency();
            $priceItem['chargeName'] = $mapping[$priceItem['name']] ?? '';
        }

        return $priceTable;
    }


    /**
     * @desc 获取系统内费用模板
     * @return array
     */
    private static function getFeeTemplate(): array
    {
        $data = [
            'currency' => '',
            'total'    => 0,
        ];
        // 通过用户面板获取的价格，设置为模板
        $charges = (array)app('user_panel')->getChargeNames();
        foreach ($charges as $charge) {
            $data[$charge['name']] = 0;
        }

        return $data;
    }
}
