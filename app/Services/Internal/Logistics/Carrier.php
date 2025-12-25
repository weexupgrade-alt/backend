<?php

namespace App\Services\Internal\Logistics;

use App\Exceptions\LogicException;
use App\Helper;
use App\ShippingChannel;
use App\ShippingOrderInterface;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\ResponseInterface;

abstract class Carrier
{
    /**
     * @var \App\ShippingOrderInterface $order order using to find shipping address and weight
     */
    protected $order;

    /**
     * @var array using to indicate api params like witch server using to ship
     */
    protected $params;

    /**
     * @var ShippingChannel 渠道类
     */
    protected $shippingChannel;

    /**
     * Carrier constructor.
     * @param $order
     * @param array $params
     */
    public function __construct($shippingChannel, ShippingOrderInterface $order, $params = [])
    {
        $this->order = $order;
        $this->params = $params;
        $this->shippingChannel = $shippingChannel;
    }

    abstract public function getLabelInfoForMd5();

    abstract public function getLabel();

    abstract public function setBillThirdPartyInApi($key = null);

    abstract public function getLabelAsync();

    abstract public function getChargeAsync();

    abstract public function voidShipping();

    /**
     * 计算渠道额外的价格
     * @param array $params
     * @param bool $withOverResults
     * @return mixed
     */
    public function extraPrice($params, $withOverResults = false)
    {
        if ($withOverResults) {
            return self::getDefaultExtraPrice();
        }
        return null;
    }

    public static function getDefaultExtraPrice()
    {
        return [
            "extra_price" => 0,
            "over_long_price" => 0,
            "over_weight_price" => 0,
            "over_large_price" => 0,
            "over_long_weight" => 0,
            "over_long" => false,
            "over_weight" => false,
        ];
    }

    /**
     * save base64 image to OSS server
     *
     * @param $b64Content
     * @return mixed
     * @throws LogicException
     */
    public function uploadBase64Image($b64Content)
    {
        $year = date('Y');
        $month = date('m');
        $key = "label-of-images/{$year}/{$month}/label-image-of-" . rand(1000, 9999) . '-' . $this->order->orderId;
        return Helper::uploadBase64Image($b64Content, $key);
    }

    public function sendPostRequestAsync($url, $headers, $content)
    {
        $randomRequestId = substr(md5(rand()), 0, 7);

        $logArray = [
            'requestId' => $randomRequestId,
            'url' => $url,
            'headers' => $headers,
            'content' => $content
        ];

        Log::info('send logistics api request async.' . print_r($logArray, true));

        $client = new Client();
        return $client->postAsync($url, [
            'headers' => $headers,
            'body' => $content
        ])->then(function (ResponseInterface $res) use ($randomRequestId) {
            $content = $res->getBody()->getContents();
            $responseLogArray = [
                'requestId' => $randomRequestId,
                'result' => $content
            ];

            Log::info('get logistics api response.' . print_r($responseLogArray, true));

            return $content;
        });
    }

    /**
     * send post request to url
     *
     * @param $url string url
     * @param $headers array head of request
     * @param $content mixed body of request
     * @return string
     */
    public function sendPostRequest($url, $headers, $content)
    {
        return static::postRequest($url, $headers, $content);
    }

    public static function postRequest($url, $headers, $content)
    {
        $randomRequestId = substr(md5(rand()), 0, 7);

        $logArray = [
            'requestId' => $randomRequestId,
            'url' => $url,
            'headers' => $headers,
            'content' => $content
        ];

        Helper::WriteLog('zipto_sales', "[" . static::class . "] Get Label Request: " . json_encode($logArray));

        try {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $content);
            curl_setopt($ch, CURLOPT_TIMEOUT, env('CURL_HTTP_REQUEST_TIMEOUT', 60));

            $result = curl_exec($ch);

            if ($result === false) {
                $curlErrNo = curl_errno($ch);
                $curlError = curl_error($ch);
                $curlInfo = curl_getinfo($ch);
                Helper::WriteLog('zipto_sales', "[" . static::class . "] " . $randomRequestId . "CURL ERROR [{$curlErrNo}]: {$curlError}");
                Helper::WriteLog('zipto_sales', "[" . static::class . "] " . $randomRequestId . "CURL INFO: " . json_encode($curlInfo));
            }

            curl_close($ch);

            $responseLogArray = [
                'requestId' => $randomRequestId,
                'result' => $result
            ];

            Helper::WriteLog('zipto_sales', "[" . static::class . "] Get Label Response: " . json_encode($responseLogArray));

            return $result;
        } catch (\Throwable $e) {
            Helper::WriteLog('zipto_sales', "[" . static::class . "] " . $randomRequestId . " EXCEPTION: " . $e->getMessage());
            return null;
        }
    }

    protected function isInternationalShipping()
    {
        return $this->order->getShippingChannel()->isInternationalChannel();
    }

    protected function getMeta()
    {
        return [
            'default' => [],
            'shipFrom' => [],
            'shipTo' => [],
            'package' => [],
        ];
    }

    protected function getPackageId(bool $saveOrder = true)
    {
        return null;
    }

    protected function getPackageCount()
    {
        return $this->order->shipItems()->reduce(function ($carry, $item) {
            return $item->count + $carry;
        }, 0);
    }

    protected function getPackageItems()
    {
        $items = [];
        foreach ($this->order->shipItems() as $item) {
            $items[] = [
                "sku" => $item->commodity->SKU,
                "itemDescription" => $item->commodity->declareEnglishName,
                "unitPrice" => $item->commodity->declareValue,
                "count" => intval($item->count),
            ];
        }

        return $items;
    }

    protected function getPackageDescription()
    {
        return $this->order->shipItems()->map(function ($item) {
            return $item->commodity->SKU;
        })->implode(',');
    }

    protected function getWeightConverter($weight, $unit): ShippingChannel
    {
        return $this->shippingChannel->setFromWeightAndUnit($weight, $unit);
    }
}
