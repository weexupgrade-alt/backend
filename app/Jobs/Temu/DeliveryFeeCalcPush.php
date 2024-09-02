<?php

namespace App\Jobs\Temu;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryDeliveryFeeCalc;
use App\Models\Temu\TemuQueryDeliveryFeeCalcBatch;
use App\Models\Temu\TemuQueryOrder;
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

class DeliveryFeeCalcPush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    private TemuQueryDeliveryFeeCalc $feeCalc;  // 处理后的接口请求数据

    /**
     * 预估派送费用推送接口
     * @param  TemuQueryDeliveryFeeCalc  $feeCalc
     * @return void
     *  6.2 预估派送费用推送接口
     *  bg.certified.warehouse.delivery.fee.calc.push
     */
    public function __construct(TemuQueryDeliveryFeeCalc $feeCalc)
    {
        $this->feeCalc = $feeCalc;
    }

    /**
     * @desc 拆单数据保存到子表
     *  主表关联子表 一对多
     * @return Collection
     */
    public function splitOrder(): Collection
    {
        return $this->feeCalc->splitOrders;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        $businessData = $this->feeCalc();

        $uri = config('temu.common_uri.delivery-fee-calc-push');
        $request = TemuTools::addRequestCommonParams($businessData, $uri);

        $this->sendRequest($uri, $request, [
            'user_id' => $this->feeCalc->user_id,
            'batch_group_id' => $this->feeCalc->batch_group_id,
            'split_order' => $this->splitOrder()
        ], 'delivery_fee_calc_push');
    }


    /**
     * @desc 计算运费
     * @return array
     */
    public function feeCalc(): array
    {
        $splitOrder = $this->splitOrder();

        $deliveryFeeList = $splitOrder->map(function (TemuQueryDeliveryFeeCalcBatch $item) {
            // 每个批单
            $batchId = $item->batch_id;
            $userId = $item->user_id;
            $regionCode = $this->feeCalc->region_code;
            $stateName = $this->feeCalc->state_name;
            $cityName = $this->feeCalc->city_name;
            $postCode = $this->feeCalc->post_code;
            $warehouseCode = $item->cw_warehouse_code;
            $logisticsProductCode = $item->logistics_product_code;
            $feeTemplate = $this->getFeeTemplate();

            // 一个批单可能被拆分成多个包裹
            $splitOrderFeeList = collect($item['order_list'])
                ->map(function (array $orderList) use ($regionCode, $stateName, $cityName, $postCode, $warehouseCode, $logisticsProductCode, $userId, $item) {
                    // 分包结果
                    // 循环处理 一个orderList 对应系统中的 一个小包出库订单, 可能有多个 orderSn
                    $orderList = collect($orderList);
                    // 合并相同 sku
                    $package = $this->getPackage($orderList);
                    // 对每个 package 进行运费预估
                    $priceList = $this->createOrder($regionCode, $stateName, $cityName, $postCode, $warehouseCode, $logisticsProductCode, $package, $userId);
                    // 保存费用列表到抽象层
                    $item->price_list = $priceList;
                    $item->save();
                    return $priceList;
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

            // 保存费用列表到抽象层
            $this->feeCalc->fee_list = $feeList;
            $this->feeCalc->save();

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
            'batchGroupId' => $this->feeCalc->batch_group_id,
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_code'),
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
        $mapping = TemuTools::getChargeNamesMapping('chinese_name', 'name');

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
            'street1' => 'street1',     // TODO:没有详细地址
            'postal_code' => $postCode
        ];
        // 模拟地址
        $address = (object)$addressData;
        $items = [];

        foreach ($package->toArray() as $key => $item) {
            $commodity = Commodity::where(['SKU' => $key, 'user_id' => $userId, 'data_type' => 'commodity'])->first();
            $items[] = (object)[
                'commodity_id' => $commodity->id,
                'commodity' => $commodity,
                'count' => $item['qty'],
            ];
        }

        $order->setMockOrderAddress($address);
        $order->setCurrency();
        $order->setItems(collect($items));
        $priceTable = $order->getPriceTableAttribute();

        foreach ($priceTable['items'] as &$priceItem) {
            $priceItem['currency'] = $order->getCurrency();
            $priceItem['chargeName'] = $mapping[$priceItem['name']] ?? '';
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
        $mapping = TemuTools::getChargeNamesMapping('name', 'chinese_name');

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
        $data = [
            'currency' => '',
            'total' => 0,
        ];
        // 通过用户面板获取的价格，设置为模板
        $charges = (array)app('user_panel')->getChargeNames();
        foreach ($charges as $charge) {
            $data[$charge['name']] = 0;
        }
        return $data;
    }
}
