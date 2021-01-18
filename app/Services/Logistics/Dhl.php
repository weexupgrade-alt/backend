<?php

namespace App\Services\Logistics;

use App\DimensionConverter;
use App\Exceptions\LogicException;
use App\Incrementer;
use App\WeightConverter;
use App\Helper;
use Cache;

class Dhl extends MicroService
{
    const CHANNEL_NAME = 'dhl';

    public function getPackageMeta()
    {
        return;
    }

    public function getMeta()
    {
        return [
            'default' => [
                "distributionCenter" => "USRDU1",
                "orderedProductId" => $this->params['orderedProduct'],
                "orderId" => $this->order->getOrderId(),
            ],
            'shipFrom' => [],
            'shipTo' => [],
            'package' => [
                "service" => $this->getPackageService(),
                "serviceEndorsement" => "1",
            ],
        ];
    }

    private function getPackageService()
    {
        $services = ['DELCON', 'SIGCON'];
        $meta = $this->order->getShippingChannelMeta();

        if (!isset($meta['service']) || !in_array($meta['service'], $services)) {
            throw new LogicException("Unknown service. ['DELCON', 'SIGCON']");
        }

        return $meta['service'];
    }

    protected function getPackageItemUnits()
    {
        return 'kg';
    }

    protected function getPackageWeight()
    {
        $weight = (new WeightConverter($this->order->weight, 'g'))->getWeightInUnit($this->getPackageItemUnits());

        return [
            "units" => $this->getPackageItemUnits(),
            "value" => $weight,
        ];
    }

    protected function getPackageId()
    {
        $packingId = $this->order->dhl_packing_id;
        $requestId = 'R' . rand(100, 999);

        if (is_null($packingId)) {
            $today = date('Ymd');
            $orderedProduct = $this->params['orderedProduct'];
            $namespace = 'DHL_PACKING' . $today;
            $id = str_pad(Incrementer::nextVal($namespace), 4, '0', STR_PAD_LEFT);
            $packingId = 'PAGM' . $orderedProduct . $today . $id;
            $this->order->dhl_packing_id = $packingId;
        }

        $this->order->dhl_packing_request_id = $requestId;
        $this->order->dhl_packing_is_closeout = false;
        $this->order->save();

        return $packingId . $requestId;
    }

    public static function getManifests($packageIds, $json = false)
    {
        $postUrl = config('services.logistics.server_uri') . '/v1/dhl/post-manifest';
        $postData = ['manifests' => [['packageIds' => array_values($packageIds->all())]]];
        Helper::WriteLog('zipto_sales', "[DHL] Request URL: " . $postUrl . ", PostData: " . json_encode($postData));

        $response = static::postRequest(
            $postUrl,
            ['Content-Type: application/json'],
            json_encode($postData)
        );
        Helper::WriteLog('zipto_sales', "[DHL] Response: " . $response);

        if ($json) {
            return $response;
        }

        $responseJson = json_decode($response, true);

        if (isset($responseJson['errors'])) {
            throw new LogicException($responseJson['errors']);
        }

        return $responseJson;
    }
}
