<?php

namespace App\Services;

use App\Exceptions\InventoryException;
use Helper;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Arr;

class DispatchService
{
    protected $client;

    public function __construct()
    {
        $this->client = new Client(["base_uri" => config("services.dispatch_service.server_uri")]);
    }

    public function request($name, $method, $url, $data, $key = "data", $default = null)
    {
        try {
            Helper::WriteLog("dispatch-service-api", "Request {$name}: " . json_encode([$name, $method, $url, $data, $key, $default]));
            $response = $this->client->request($method, $url, $data);
            $body = (string)$response->getBody();
            Helper::WriteLog("dispatch-service-api", "Response {$name}: " . $body);

            $res = json_decode($body, true);
            return Arr::get($res, $key, $default);
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = (string)$exception->getResponse()->getBody();
            Helper::WriteLog("dispatch-service-api", "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");

            if ($default == "throw") {
                $res = json_decode($responseBody, true);
                if (isset($res['message'])) {
                    $message = $res['message'];
                }
                throw new InventoryException($message);
            }

            return $default;
        }
    }



    /**
     * 储位查询
     */
    public function getCommodityStorage($warehouseId)
    {
        return $this->request("Get Commodity Storage", "GET", "/commodity-storage/query?warehouse_id={$warehouseId}", [], "data", []);
    }


    /**
     * 小包储位占用
     *
     * @param [type] $warehouseId
     * @param [type] $commodityId
     * @param [type] $containerId
     * @return void
     */
    public function commodityStorageHold($warehouseId, $commodityId, $containerId)
    {
        return $this->request("Commodity Storage Hold", "POST", "/commodity-storage/hold", [
            "json" => [
                "warehouse_id" => $warehouseId,
                "commodity_id" => $commodityId,
                "container_id" => $containerId
            ],
        ], 'data', 'throw');
    }


    /**
     * 小包储位释放
     *
     * @param [type] $warehouseId
     * @param [type] $containerId
     * @return void
     */
    public function commodityStorageRelease($warehouseId, $containerId)
    {
        return $this->request("Commodity Storage Release", "POST", "/commodity-storage/release", [
            "json" => [
                "warehouse_id" => $warehouseId,
                "container_id" => $containerId
            ],
        ], 'data', 'throw');
    }


    /**
     * 大宗储位查询
     * @param [type] $warehouseId
     * @param [type] $type
     * @return void
     */
    public function getBulkStorage($warehouseId, $type)
    {
        return $this->request("Get Bulk Storage", "GET", "/bulk-storage/query?warehouse_id={$warehouseId}&type={$type}", [], "data", []);
    }


    /**
     * 大宗储位占用
     *
     * @param [type] $warehouseId
     * @param [type] $commodityId
     * @param [type] $containerId
     * @return void
     */
    public function bulkStorageHold($warehouseId, $type, $containerId, $userId)
    {
        return $this->request("Bulk Storage Hold", "POST", "/bulk-storage/hold", [
            "json" => [
                "warehouse_id" => $warehouseId,
                'type'         => $type,
                "container_id" => $containerId,
                "user_id"      => $userId,
            ],
        ], 'data', 'throw');
    }


    /**
     * 大宗储位释放
     *
     * @param [type] $warehouseId
     * @param [type] $containerId
     * @return void
     */
    public function bulkStorageRelease($warehouseId, $containerId, $type)
    {
        return $this->request("Bulk Storage Release", "POST", "/bulk-storage/release", [
            "json" => [
                "warehouse_id" => $warehouseId,
                "container_id" => $containerId,
                'type'         => $type
            ],
        ], 'data', 'throw');
    }


    /**
     * 大宗储位复检
     *
     * @param [type] $data
     * @return void
     */
    public function bulkStorageCheck($data)
    {

        return $this->request("Bulk Storage Check", "POST", "/bulk-storage/check", [
            "json" => [
                "containers" => $data
            ],
        ], 'data', 'throw');
    }

    /**
     *小包储位复检
     */
    public function commodityStorageCheck($data)
    {
        return $this->request("Commodity Storage Check", "POST", "/commodity-storage/check", [
            "json" => [
                "containers" => $data
            ],
        ], 'data', 'throw');
    }


    /**
     *大宗储位touch
     */
    public function bulkStorageTouch($id, $warehouse_id, $container_id)
    {
        return $this->request("Bulk Storage Touch", "POST", "/bulk-storage/touch", [
            "json" => [
                "id" => $id,
                "warehouse_id" => $warehouse_id,
                "container_id" => $container_id,
            ],
        ], 'data', 'throw');
    }


    /**
     *小包储位touch
     */
    public function commodityStorageTouch($id, $warehouse_id, $container_id)
    {
        return $this->request("Commodity Storage Touch", "POST", "/commodity-storage/touch", [
            "json" => [
                "id" => $id,
                "warehouse_id" => $warehouse_id,
                "container_id" => $container_id,
            ],
        ], 'data', 'throw');
    }


    /**
     * 更新用户
     * data 数组元素，必填：user_id , 可选: email / mobile / mobile_country_code
     * 即： $data = ['user_id' => xxx, 'email' => xxx, 'mobile' => xxx, 'mobile_country_code' => xxx]
     */
    public function updateUser($data)
    {
        return $this->request("User Update", "POST", "/user-version/update", [
            "json" => $data,
        ], 'data', 'throw');
    }


    /**
     * 通知 dispatch 同步储位
     */
    public function syncStorage()
    {
        return $this->request("Sync Storage", "GET", "/storage/sync", [], 'data', 'throw');
    }
}
