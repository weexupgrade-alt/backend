<?php

namespace App\Services\Internal\Dispatch;

use App\Exceptions\InventoryException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Helper;
use Illuminate\Support\Arr;

/**
 * @deprecated
 */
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
     * 更新用户
     * data 数组元素，必填：user_id , 可选: email / mobile / mobile_country_code
     * 即： $data = ['user_id' => xxx, 'email' => xxx, 'mobile' => xxx, 'mobile_country_code' => xxx]
     * @deprecated
     */
    public function updateUser($data)
    {
        Helper::deprecatedLog('DispatchService::updateUser');
        return $this->request("User Update", "POST", "/user-version/update", [
            "json" => $data,
        ], 'data', 'throw');
    }
}
