<?php

namespace App\Services\ERP;

use App\Helper;
use GuzzleHttp\Client;

class YiCangService
{
    const WAREHOUSE_URL = 'http://viciley.eccang.com/default/svc-open/web-service-api';
    const WMS_URL = 'http://viciley.eccang.com/default/svc-open/web-service-v2';
    const USERNAME = 'Test01';
    const PASSWORD = '123ZMT';
    const SUPPLIER_CODE = 'ZMTECOPENAPI';
    const SERVICE_TYPE_CODE = 'ZMTECOPENAPI';
    const SERVICE_TOKEN = 'ZMTECOPENAPI';
    const API_TYPE = 2;

    protected $client;
    protected $user;

    public function __construct()
    {
        $this->client = new Client();
    }

    public static function commonRequest($service, $params, $warehouseApi = true)
    {
        $params = [
            'userName' => static::USERNAME,
            'userPass' => static::PASSWORD,
            'service' => $service,
            'paramsJson' => json_encode($params),
        ];

        if ($warehouseApi) {
            $params = array_merge($params, [
                'serviceTypeCode' => static::SERVICE_TYPE_CODE,
                'apiType' => static::API_TYPE,
                'serviceToken' => static::SERVICE_TOKEN
            ]);
        }

        return $params;
    }

    public function getProductInfo()
    {
        $params = static::commonRequest('getProductList', []);

        $client = new \SoapClient(static::WAREHOUSE_URL);

        Helper::custom_logs('yicang_get_product_info', json_encode($params));
        $res = $client->__soapCall('callService', ['parameters' => $params]);
        Helper::custom_logs('yicang_get_product_info', $res->response);

        $response = $res->response;
        return json_decode($response, 1);
    }

    public function sendProductInfo($item, $action = "ADD")
    {

        $product = [
            'actionType' => $action,
            'productSku' => $item->SKU,
            'productTitle' => $item->declareChineseName,
            'productTitleEn' => $item->declareEnglishName,
            'pdOverseaTypeCn' => $item->declareChineseName,
            'pdOverseaTypeEn' => $item->declareEnglishName,
            'productDeclaredValue' => $item->declareValue,
            'pdDeclareCurrencyCode' => 'USD',
            'currencyCode' => 'USD',
            'productWeight' => $item->weight,
            'defaultSupplierCode' => static::SUPPLIER_CODE,
            'hsCode' => $item->hsCode,
            'productLength' => $item->length,
            'productWidth' => $item->width,
            'productHeight' => $item->height,
        ];

        $params = static::commonRequest('syncProduct', $product, false);

        $client = new \SoapClient(static::WMS_URL);

        Helper::custom_logs('yicang_send_product_info', json_encode($params));
        $res = $client->__soapCall('callService', ['parameters' => $params]);
        Helper::custom_logs('yicang_send_product_info', $res->response);

        $response = $res->response;
        return json_decode($response, 1);
    }

    public function translationOrderInfo($user, $items)
    { }

    public function changedErrorOrder($user, $items)
    { }

    public function getOrderInfo()
    {
        $params = static::commonRequest('getPreShippingOrder', [
            // 'order_status' => 4,
            // 'dateFor' => date('Y-m-d', time() - 86400 * 24),
        ]);

        $client = new \SoapClient(static::WAREHOUSE_URL);

        Helper::custom_logs('yicang_get_order_info', json_encode($params));
        $res = $client->__soapCall('callService', ['parameters' => $params]);
        Helper::custom_logs('yicang_get_order_info', $res->response);

        $response = $res->response;
        return json_decode($response, 1);
    }
}
