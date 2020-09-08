<?php

namespace App\Services;

use GuzzleHttp\Client;
use App\AdminUser;
use Log;

class StatisticsService
{
    private $serverURL;
    private $statusURL;

    public function __construct()
    {
        $this->serverURL = trim(config('services.statistics.server_uri'), "/") . "/api/v1/";
        $this->statusURL = trim(config('services.statistics.server_uri'), "/") . "/status";
    }

    public function getStatus()
    {
        try {
            $client = new Client();
            $response = $client->request('GET', $this->statusURL);

            $body = (string) $response->getBody();
            \Log::info('Status: ' . $body);
            $jo = json_decode($body, true);

            return $jo;
        } catch (\Exception $ex) {
            Log::error(str_limit($ex, 3000));
            return [];
        }
    }

    public function getData($path, $params, $all = false)
    {
        try {
            $userIDs = AdminUser::ownUsers();
            if ($userIDs && !$params['user_id']) {
                $params = array_merge($params, ["user_id" => implode(",", $userIDs)]);
            }

            $client = new Client();
            $response = $client->request('GET', $this->serverURL . $path, [
                'query' => $params
            ]);

            $body = (string) $response->getBody();
            \Log::info("Path: " . json_encode($path) . " Params: " . json_encode($params));
            \Log::info('Data: ' . $body);

            $jo = json_decode($body);

            if ($all) {
                return $jo;
            }

            return $jo->data->result;
        } catch (\Exception $ex) {
            Log::error(str_limit($ex, 3000));
            return [];
        }
    }
}
