<?php

namespace App\Jobs\Temu;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\Temu\TemuQueryOrder;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Temu\Tools\TemuTools;
use App\Warehouse;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class DeliveryFeeCalcPush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private Collection $splitOrder; // 拆分后的订单
    private array $requestData;  // 处理后的接口请求数据

    /**
     * 预估派送费用推送接口
     * @param  Collection  $splitOrder
     * @param  array  $requestData
     * @return void
     *  6.2 预估派送费用推送接口
     *  bg.certified.warehouse.delivery.fee.calc.push
     */
    public function __construct(Collection $splitOrder, array $requestData)
    {
        $this->splitOrder = $splitOrder;
        $this->requestData = $requestData;
    }



    /**
     * Execute the job.
     *
     * @return void
     */
    public function handel(): void
    {
        $businessData = $this->feeCalc();

        $url = config('temu.test.us.url');
        $uri = config('temu.common_uri.delivery-fee-calc-push');
        $request = TemuTools::addRequestCommonParams($businessData, $uri);

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post($url . '/' . $uri, $request);

        // 记录日志or飞书通知
        $response->onError(function ($response) use ($request) {
            Helper::writeLog('delivery_fee_calc_push_error', [
                'batchGroupId' => $this->requestData['batchGroupId'],
                'user_id' => $this->requestData['userId'],
                'split_order' => $this->splitOrder,
                'request' => $request,
                'response' => $response->body()->getContents(),
            ], 'error');
        });
    }


    /**
     * @desc 计算运费
     * @return array
     */
    public function feeCalc(): array
    {
        $splitOrder = $this->splitOrder;
        $userId = $this->requestData['userId'];

        $deliveryFeeList = $splitOrder->map(function (array $item, string $batchId) use ($userId) {
  // 每个批单
            //TODO: 参数抽离，这里尽量全是逻辑
            $regionCode = $item['orderInfo']['regionCode'];
            $stateName = $item['orderInfo']['stateName'];
            $cityName = $item['orderInfo']['cityName'];
            $postCode = $item['orderInfo']['postCode'];
            $warehouseCode = $item['orderInfo']['cwWarehouseCode'];
            $logisticsProductCode = $item['orderInfo']['logisticsProductCode'];
            $feeTemplate = $this->getFeeTemplate();

            // 一个批单可能被拆分成多个包裹
            $splitOrderFeeList = collect($item['splitOrder'])
                ->map(function (array $orderList) use ($regionCode, $stateName, $cityName, $postCode, $warehouseCode, $logisticsProductCode, $userId) {
  // 分包结果
                    // 循环处理 一个orderList 对应系统中的 一个小包出库订单, 可能有多个 orderSn
                    $orderList = collect($orderList);
                    // 合并相同 sku
                    $package = $this->getPackage($orderList);
                    // 对每个 package 进行运费预估
                    return $this->createOrder($regionCode, $stateName, $cityName, $postCode, $warehouseCode, $logisticsProductCode, $package, $userId);
                })
                ->reduce(function ($carry, $item) {
                    // 对这个批单下的所有包裹进行费用累加
                    foreach ($item['items'] as $chargeItem) {
                        $chargePrice = $chargeItem['price'];
                        $chargeName = $chargeItem['chargeName'];
                        $carry[$chargeName] += $chargePrice;
                        $carry['total'] += $chargePrice;
                        $carry['currency'] = $chargeItem['currency'];
                    }
                    return $carry;
                }, $feeTemplate);

            // 根据合并后的费用细项生成temu的费用列表
            $feeList = $this->getFeeList($splitOrderFeeList);

            return [
                'batchId' => $batchId,
                'canDelivery' => true,                                              // 是否可派送
                'currency' => $splitOrderFeeList['currency'],                       // 币种仓库拿的
                'cwWarehouseCode' => $warehouseCode,
                'logisticsProductCode' => $logisticsProductCode,
                'totalFee' => $splitOrderFeeList['total'],                          // 总费用
                'feeList' => $feeList
            ];
        })
        ->toArray();

        return [
            'batchGroupId' => $this->requestData['batchGroupId'],
            'cwProviderCode' => config('temu.cwProviderCode'),
            'cwProviderName' => config('temu.cwProviderName'),
            'deliveryFeeList' => $deliveryFeeList
        ];
    }


    /**
     * @desc 模拟小包出库单
     * @param  string  $regionCode
     * @param  string  $stateName
     * @param  string  $cityName
     * @param  string  $postCode
     * @param  string  $warehouseCode
     * @param  string  $logisticsProductCode
     * @param  Collection  $package
     * @param $userId
     * @return array
     * @throws LogicException
     */
    private function createOrder(string $regionCode, string $stateName, string $cityName, string $postCode, string $warehouseCode, string $logisticsProductCode, Collection $package, $userId): array
    {
        //TODO: 名称需要确认这里随便映射的 && 这里可能会有异常需要处理！！！
        $mapping = [
            '附加费' => 'charge_name_calsur',
            '运费' => 'charge_name_shipping',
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

        $warehouseId = Warehouse::where('code', $warehouseCode)->value('id');
        $orderData = [
            'shipping_channel_key' => $logisticsProductCode,
            'warehouse_id' => $warehouseId,
            'shipping_channel_meta' => null,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'is_package' => false,
            'is_sigcon' => false,
            'user_id' => $userId,
        ];

        // 创建模拟小包出库单
        $order = new TemuQueryOrder($orderData);
        $addressData = [
            'country' => $regionCode,
            'contact_name' => 'temu',   // TODO:没有联系人
            'state' => $stateName,
            'city' => $cityName,
            'street1' => 'street1',   // TODO:没有详细地址
            'postal_code' => $postCode
        ];
        // 模拟地址
        $address = new OrderAddress($addressData);
        $items = [];

        foreach ($package->toArray() as $key => $item) {
            $commodity = Commodity::where(['SKU' => $key, 'user_id' => $userId, 'data_type' => 'commodity'])->first();
            $orderItem = new OrderItem();
            $orderItem->commodity_id = $commodity->id;
            $orderItem->count = $item['qty'];
            $items[] = $orderItem;
        }

        $order->setMockOrderAddress($address);
        $order->setCurrency();
        $order->setItems(collect($items));
        $priceTable = $order->getPriceTableAttribute();

        foreach ($priceTable['items'] as &$priceItem) {
            $priceItem['currency'] = $order->getCurrency();
            $priceItem['chargeName'] = $mapping[$priceItem['name']];
        }

        return $priceTable;
    }

    /**
     * @desc 生成temu的费用列表
     * @param  mixed  $splitOrderFeeList
     * @return array
     */
    private function getFeeList(mixed $splitOrderFeeList): array
    {
        $mapping = [
            'charge_name_calsur' => '附加费',
            'charge_name_shipping' => '运费',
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

        $feeList = [];

        foreach ($splitOrderFeeList as $key => $value) {
            if ($key === 'total' || $key === 'currency' || $value === 0) {
                continue;
            }
            $feeList[] = [
                'currency' => $splitOrderFeeList['currency'],
                'fee' => $value,
                'feeCode' => $key,
                'feeDesc' => $mapping[$key]
            ];
        }

        return $feeList;
    }

    /**
     * @desc 合并相同sku
     * 同包裹按sku进行合并累加组成一个 package（box） 可能是一个或多个orderSn
     * @param  Collection  $orderList
     * @return Collection
     */
    private function getPackage(Collection $orderList): Collection
    {
        return $orderList->collapse()->groupBy('cwSkuCode')->map(function (Collection $order) {
            return $order->reduce(function (array|null $carry, $item) {
                if ($carry) {
                    $item['qty'] = ($carry['qty'] ?? 0) + $item['qty'];
                }
                return $item;
            });
        });
    }

    /**
     * @desc 获取系统内费用模板
     * @return array
     */
    private function getFeeTemplate(): array
    {
        return [
            'currency' => '',
            'total' => 0,
            'charge_name_calsur' => 0,
            'charge_name_shipping' => 0,
            'charge_name_sigcon' => 0,
            'charge_name_handle' => 0,
            'charge_name_packing' => 0,
            'charge_name_service' => 0,
            'charge_name_fuel' => 0,
            'charge_name_residence' => 0,
            'charge_name_address_remote' => 0,
            'charge_name_over_long' => 0,
            'charge_name_over_weight' => 0,
            'charge_name_over_large' => 0,
            'charge_name_busy_season' => 0
        ];
    }
}
