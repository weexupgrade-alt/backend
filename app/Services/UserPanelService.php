<?php

namespace App\Services;

use Exception;
use Helper;
use Carbon\Carbon;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;

class UserPanelService
{
    protected $client;

    public function __construct()
    {
        $this->client = new Client([
            'base_uri' => config('services.userpanel.server_uri')
        ]);
    }

    public function createUser($user)
    {
        try {
            Helper::WriteLog('user-service-api', "Request: " . json_encode($user));

            $response = $this->client->request('POST', '/users', [
                'json' => [
                    'username' => $user->username,
                    'email' => $user->email,
                    'latest_billed_at' => Carbon::now()->setTimezone('UTC')->startOfDay(),
                    'bill_term' => 0,
                    'bill_term_type' => 'cycled',
                    'status' => $user->state == 'disabled' ? $user->state : 'active',
                ],
            ]);
            $body = (string) $response->getBody();

            Helper::WriteLog('user-service-api', "Response: " . $body);
            return $body;
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('user-service-api', "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
    }
}
