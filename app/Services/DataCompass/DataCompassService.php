<?php

namespace App\Services\DataCompass;

use App\Exceptions\LogicException;
use App\Helper;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Arr;

class DataCompassService
{
    protected $client;

    public function __construct()
    {
        $this->client = new Client([
            "base_uri" => config("services.data_compass.server_uri")
        ]);
    }

    public function request($name, $method, $url, $data, $key = "data", $default = null)
    {
        try {
            Helper::WriteLog("data_compass-service", "Request {$name}: " . json_encode([$name, $method, $url, $data, $key, $default]));
            $response = $this->client->request($method, $url, $data);
            $body = (string)$response->getBody();
            Helper::WriteLog("data_compass-service", "Response {$name}: " . $body);

            $res = json_decode($body, true);

            return Arr::get($res, $key, $default);
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = (string)$exception->getResponse()->getBody();
            Helper::WriteLog("data_compass-service", "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");

            if ($default == "throw") {
                $res = json_decode($responseBody, true);
                if (isset($res['message'])) {
                    $message = $res['message'];
                }
                throw new LogicException($message);
            }

            return $default;
        }
    }

    public function activityLogList($logName, $identifier, $subjectType, $page = 1, $perPage = 20, $causerType = '', $causerId = 0)
    {
        return $this->request("activity Log List", "GET", "/activity-log/list", [
            "query" => [
                "log_name" => $logName,
                'identifier' => $identifier,
                'subject_type' => $subjectType,
                'causer_type' => $causerType,
                'causer_id' => $causerId,
                'page' => $page,
                'perPage' => $perPage,
            ],
        ]);
    }

    public function batchUuidList($batchUUid, $causerType = '', $causerId = 0)
    {
        return $this->request("batch Uuid List", "GET", "/activity-log/batch-uuid-list/" . $batchUUid, [
            'query' => [
                'causer_type' => $causerType,
                'causer_id' => $causerId,
            ],
        ]);
    }

    public function parentBatchUuidList($identifier, $causerType = '', $causerId = 0)
    {
        return $this->request("parent Batch Uuid List", "GET", "/activity-log/parent-batch-uuid-list/" . $identifier, [
            'query' => [
                'causer_type' => $causerType,
                'causer_id' => $causerId,
            ],
        ]);
    }
}
