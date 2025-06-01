<?php

namespace App\Services\External;

use App\Exceptions\LogicException;
use App\Helper;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;

class GoogleGeoService
{
    private static $base = 'https://maps.googleapis.com';
    private static $key = 'AIzaSyCFCTtyw7obmFgNiWmzlrfjy44DFGtlwnI';
    private static $components_list = ['postal_code','country'];
    private static $query_list = ['address','language'];
    private static $connect_timeout = 2;

    public static $empty_results = [
        "results" => [],
        "status" => "ZERO_RESULTS"
    ];


    public static function getPostalCode($code)
    {
        $ret = [
            "city" => "",
            "state" => "",
            "country" => "",
        ];
        try {
            Helper::WriteLog('GoogleGeoService', 'postal_code:' . $code);
            $client = new Client([
                'base_uri' => self::$base,
            ]);
            $response = $client->request('GET', "/maps/api/geocode/json", self::formQueryParameter(['postal_code' => $code]));

            $res = json_decode((string)$response->getBody(), true);
            if (!empty($res['results'])) {
                // 数据结构: {results:[{address_components:[{short_name:'',types:[]}]}]}
                $arr = current(array_values(current($res['results'])));
                foreach ($arr as $components) {
                    if (in_array('locality', $components['types'])) {
                        $ret['city'] = $components['short_name'];
                    }
                    if (in_array('administrative_area_level_1', $components['types'])) {
                        $ret['state'] = $components['short_name'];
                    }
                    if (in_array('country', $components['types'])) {
                        $ret['country'] = $components['short_name'];
                    }
                }
            }
            return $ret;
        } catch (Exception $e) {
            Helper::WriteLog('GoogleGeoService', $e->getMessage());
            // throw new LogicException($e->getMessage());
            return $ret;
        }
    }

    public static function getGeocoding($params)
    {
        if (empty($params) || !is_array($params) || empty($params['address'])) {
            return  self::$empty_results;
        }
        try {
            Helper::WriteLog('GoogleGeoService', $params);
            $client = new Client([
                'base_uri' => self::$base,
            ]);
            $response = $client->request('GET', "/maps/api/geocode/json", self::formQueryParameter($params));
            return json_decode($response->getBody(), true);
        } catch (ClientException $e) {
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        }
    }

    private static function formQueryParameter($params)
    {
        $query = [];
        $components = '';
        foreach ($params as $key => $value) {
            // 只接受 query_list 中的参数
            if (in_array($key, self::$query_list)) {
                $query[$key] = $value;
            }
            // components_list 中的参数作为辅助拼接
            if (in_array($key, self::$components_list)) {
                $components .= "|{$key}:{$value}";
            }
        }
        if (!empty($components)) {
            $query['components'] = ltrim($components, '|');
        }
        $query['key'] = self::$key;
        return [
            'query' => $query,
            'connect_timeout' => self::$connect_timeout,
        ];
    }
}
