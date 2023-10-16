<?php

namespace App\Services\Robot;

use App\Exceptions\LogicException;
use App\Helper;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\ServerException;
use Illuminate\Support\Facades\Cache;
use Spatie\ArrayToXml\ArrayToXml;

class RobotService
{
    protected Client $client;
    protected $apiRequestLogFileName = 'robot-server-api';
    protected $serviceRequestLogFileName = 'robot-service-request';

    public function __construct(Client $client = null)
    {
        if ($client) {
            $this->client = $client;
        } else {
            $this->client = new Client([
                'base_uri' => config('services.robot.server_uri'),
                'Accept'        => 'text/xml',
                'Content-type'  => 'application/xml',
            ]);
        }
    }

    /**
     * 发送请求到机器人 server
     * @param string $name
     * @param string $method
     * @param string $url
     * @param array $data
     * @param string $xmlRoot xml 根节点名称
     * @return mixed
     * @throws GuzzleException
     * @throws LogicException
     */
    public function request(
        string $name,
        string $method,
        string $url,
        array $data = [],
        $xmlRoot = 'root',
        $authType = 'Bearer'
    ): mixed {
        $accessToken = null;
        if ('Bearer' == $authType) {
            $accessToken = Cache::get('robot_access_token');
            if (!$accessToken) {
                $accessToken = $this->getAccessToken();
            }
            $authorzation = 'Bearer ' . $accessToken;
        } else {
            $authorzation = 'Basic ' . config('services.robot.basic_token');
        }

        try {
            // 记录请求动作
            $this->recordRequestAction();
            Helper::WriteLog(
                $this->apiRequestLogFileName,
                "Request Authentic-{$name}: " . json_encode([$name, $method, $url, $data])
            );

            $data = ArrayToXml::convert($data, $xmlRoot);
            $response = $this->client->request($method, $url, [
                'body' => $data,
                'headers' => [
                    'Authorization' => $authorzation,
                ],
            ]);

            $body = (string)$response->getBody();
            Helper::WriteLog($this->apiRequestLogFileName, "Response Authentic-{$name}: " . $body);

            return \json_decode(\json_encode(simplexml_load_string($body)), true);
        } catch (ClientException $exception) {
            $exceptionMessage = $exception->getResponse()->getBody()->getContents();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = (string)$exception->getResponse()->getBody();
            Helper::WriteLog(
                $this->apiRequestLogFileName,
                "Authentic-Error: {$exceptionMessage}, Request: {$requestBody}, Response: {$responseBody}"
            );

            throw new LogicException($exceptionMessage, $exception->getCode(), $exception);
        } catch (ServerException $exception) {
            $message = $exception->getResponse()->getBody()->getContents();
            $requestBody = json_encode($exception->getRequest());
            Helper::WriteLog($this->apiRequestLogFileName, "Authentic-Error: {$message}, Request: {$requestBody}");
            // 返回错误
            throw new LogicException($message, 500, $exception);
        }
    }

    /**
     * 拣货/打包作业
     * @param array $data 作业数据
     * @return mixed
     * @throws GuzzleException
     * @throws LogicException
     */
    public function orderJob(array $data): mixed
    {
        return $this->request('orderJob', 'POST', 'tolocus', $data, 'OrderJob');
    }

    /**
     * 上架/补货作业
     * @param array $data 作业数据
     * @return mixed
     * @throws GuzzleException
     * @throws LogicException
     */
    public function putawayJob(array $data): mixed
    {
        return $this->request('putawayJob', 'POST', 'tolocus', $data, 'PutawayJob');
    }

    /**
     * 获取 access_token
     * @return mixed
     * @throws GuzzleException
     * @throws LogicException
     */
    public function getAccessToken(): mixed
    {
        $res = $this->request('getAccessToken', 'POST', 'login', [], 'root', 'Basic');
        Cache::put('robot_access_token', $res['Token'], $res['Expiry'] - 1);
        return $res['Token'];
    }

    /**
     * 请求日志
     * @return void
     */
    public function recordRequestAction(): void
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 4);

        $message = '';

        // 记录三级的请求链路
        if (!empty($trace[1])) {
            $class0 = $trace[1]['class'];
            $method0 = $trace[1]['function'];
            $message .= '当前请求类：' . $class0 . '：' . $method0 . '()；';

            if (!empty($trace[2])) {
                $class1 = $trace[2]['class'];
                $method1 = $trace[2]['function'];
                $message .= '上一级请求类：' . $class1 . '：' . $method1 . '()；';
            }

            if (!empty($trace[3])) {
                $class2 = $trace[3]['class'];
                $method2 = $trace[3]['function'];
                $message .= '上一级请求类：' . $class2 . '：' . $method2 . '()；';
            }

            Helper::writeLog($this->serviceRequestLogFileName, $message);
        }
    }
}
