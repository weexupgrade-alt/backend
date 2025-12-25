<?php

namespace App\Services\Internal\Logistics;

use App\Exceptions\LogicException;
use App\Helper;
use App\Incrementer;
use App\OutboundOrder;
use App\ShippingChannel;
use App\WeightConverter;

/**
 * @property OutboundOrder $order
 */
class Dhl extends LogisticsService
{
    public const CHANNEL_NAME = 'dhl';

    public function getMeta()
    {
        $meta = [
            'default' => [
                "distributionCenter" => "USORD1",
                "orderedProductId" => $this->params['orderedProduct'],
                "warehouse_id" => $this->order->getWarehouseId(),
                "orderId" => $this->order->getOrderId(),
            ],
            'shipFrom' => [],
            'shipTo' => [],
            'package' => [
                "service" => $this->getPackageService(),
                "serviceEndorsement" => "1",
            ],
        ];

        $meta['package'] = array_merge(
            $meta['package'],
            $this->getReferences()
        );

        return $meta;
    }

    private function getPackageService()
    {
        $services = ShippingChannel::services();
        $meta = $this->order->getShippingChannelMeta();

        if (!isset($meta['service']) || !in_array($meta['service'], $services)) {
            return ShippingChannel::SERVICE_DELCON;
        }

        return $meta['service'];
    }

    protected function getPackageItems()
    {
        $items = [];
        foreach ($this->order->shipItems() as $item) {
            $value = [
                "sku" => $item->commodity->SKU,
                "itemDescription" => str_pad($item->commodity->declareEnglishName, 3, '0', STR_PAD_RIGHT),
                "unitPrice" => $item->commodity->declareValue,
                "count" => intval($item->count),
            ];
            if ($this->isInternationalShipping()) {
                $value['countryOfOrigin'] = 'US';
                if (!$item->commodity->hsCode) {
                    throw new LogicException(Helper::trans('internal.logistics.dhl.hs-code-required', [
                        'SKU' => $item->commodity->SKU
                    ]));
                }
                $value['hsCode'] = $item->commodity->hsCode;
            }
            $items[] = $value;
        }

        return $items;
    }

    protected function getPackageWeightUnits()
    {
        return 'kg';
    }

    protected function getPackageWeight(bool $saveOrder = true)
    {
        $labelWeight = $this->order->weight * self::LABEL_WEIGHT_COEFFICIENT;
        //三方直连的订单 0.9那个系数变成1 也就是没系数 所有渠道都生效
        /** @psalm-suppress NoInterfaceProperties */
        if ($this->order->order_type == \App\OutboundOrder::TYPE_BILL_TO_THIRD) {
            $labelWeight = $this->order->weight;
        }
        $weight = $this->getWeightConverter($labelWeight, 'g')->getWeightInUnit($this->getPackageWeightUnits());
        // @wangdeer 校验 label 一致性时，不保存订单「因为获取 label 时已经保存过了，如果再保存会导致 updating 事件循环调用，造成死循环」
        if ($saveOrder) {
            $this->saveLabelWeight($labelWeight);
        }
        return [
            "units" => $this->getPackageWeightUnits(),
            "value" => $weight,
        ];
    }

    protected function getPackageId(bool $saveOrder = true)
    {
        $packingId = $this->order->dhl_packing_id;
        $requestId = 'R' . rand(100, 999);

        if (is_null($packingId)) {
            $today = date('Ymd');
            $namespace = 'DHL_PACKING' . $today;
            $padLength = Incrementer::padLength(4);
            $id = str_pad(Incrementer::nextVal($namespace), $padLength, '0', STR_PAD_LEFT);
            $packingId = 'PAGM' . $today . $id;
            $this->order->dhl_packing_id = $packingId;
        }

        // @wangdeer 校验 label 一致性时，不保存订单「因为获取 label 时已经保存过了，如果再保存会导致 updating 事件循环调用，造成死循环」
        if ($saveOrder) {
            $this->order->dhl_packing_request_id = $requestId;
            $this->order->dhl_packing_is_closeout = false;
            $this->order->save();
        }

        return $packingId . $requestId;
    }

    public static function getManifests($packageIds, $isInternational = false)
    {
        $postUrl = config('services.logistics.server_uri') . '/v1/dhl/post-manifest';
        $postData = ['manifests' => [['packageIds' => array_values($packageIds->all())]]];

        $international = $isInternational ? 'International' : 'Domestic';
        Helper::WriteLog('zipto_sales', "[DHL] Request URL: " . $postUrl . ", Type: " . $international . ", PostData: " . json_encode($postData));

        $response = static::postRequest(
            $postUrl,
            ['Content-Type: application/json'],
            json_encode($postData)
        );
        Helper::WriteLog('zipto_sales', "[DHL] Response: " . $response);

        $responseJson = json_decode($response, true);

        if (isset($responseJson['errors'])) {
            throw new LogicException(Helper::trans('internal.logistics.dhl.api-errors', [
                'errors' => $responseJson['errors']
            ]));
        }

        if (!isset($responseJson['url'])) {
            throw new LogicException(Helper::trans('internal.logistics.dhl.manifest-url-not-found'));
        }

        if (!isset($responseJson['failed'])) {
            throw new LogicException(Helper::trans('internal.logistics.dhl.failed-list-not-found'));
        }

        if (empty($responseJson['url']) && $responseJson['failed']) {
            throw new LogicException(Helper::trans('internal.logistics.dhl.all-orders-failed'));
        }

        return (array)$responseJson;
    }
}
