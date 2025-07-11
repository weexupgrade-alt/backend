<?php

namespace App\Services\Internal\Sender;

use App\Exceptions\LogicException;
use App\Helper;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Arr;

class SenderService
{
    protected $client;

    public function __construct()
    {
        $this->client = new Client([
            "base_uri" => config("services.sender.server_uri")
        ]);
    }

    public function request($name, $method, $url, $data, $key = "data", $default = null)
    {
        try {
            Helper::WriteLog("sender-service", "Request {$name}: " . json_encode([$name, $method, $url, $data, $key, $default]));
            $response = $this->client->request($method, $url, $data);
            $body = (string)$response->getBody();
            Helper::WriteLog("sender-service", "Response {$name}: " . $body);

            $res = json_decode($body, true);

            return Arr::get($res, $key, $default);
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = (string)$exception->getResponse()->getBody();
            Helper::WriteLog("sender-service", "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");

            if ($default == "throw") {
                $res = json_decode($responseBody, true);
                if (isset($res['message'])) {
                    $message = $res['message'];
                }
                throw new LogicException(
                    Helper::trans("exceptions.common.message", [
                        'message' => $message
                    ])
                );
            }

            return $default;
        }
    }

    public function email($mail_address, $template_id, $reciever_name, $subject, $data)
    {
        return $this->request("Send Email", "POST", "/message/email", [
            "json" => [
                "to" => $mail_address,
                "type" => $template_id,
                "name" => $reciever_name,
                "subject" => $subject,
                "data" => $data,
            ],
        ]);
    }

    public function feishu($data)
    {
        return $this->request("Send Feishu", "POST", "/message/feishu", $data);
    }
}
