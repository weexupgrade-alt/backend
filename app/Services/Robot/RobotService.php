<?php

namespace App\Services\Robot;

use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Notify\Feishu;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\ServerException;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Facades\Cache;
use Psr\Log\InvalidArgumentException;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Container\ContainerExceptionInterface;
use Spatie\ArrayToXml\ArrayToXml;
use Throwable;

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
     * @return array
     * @throws GuzzleException
     * @throws LogicException
     */
    public function request(string $name, string $method, string $url, array $data = [], $xmlRoot = 'root', $authType = 'Bearer'): array
    {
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
                [
                    'request_name' => $name,
                    'method' => $method,
                    'url' => $url,
                    'data' => $data,
                ]
            );

            $dataXml = ArrayToXml::convert($data, $xmlRoot);
            $response = $this->client->request($method, $url, [
                'body' => $dataXml,
                'headers' => [
                    'Authorization' => $authorzation,
                ],
            ]);

            $body = (string)$response->getBody();
            $responseData = \json_decode(\json_encode(simplexml_load_string($body)), true);
            Helper::WriteLog(
                $this->apiRequestLogFileName,
                [
                    'request_name' => $name,
                    'response_raw' => $body,
                    'response_json' => $responseData,
                ]
            );

            return $responseData;
        } catch (ClientException $exception) {
            $this->handleException($exception, $name, $method, $url, $data);
        } catch (ServerException $exception) {
            $this->handleException($exception, $name, $method, $url, $data);
        } catch (ConnectException $exception) {
            $this->handleException($exception, $name, $method, $url, $data);
        }

        return [];
    }

    /**
     * 拣货/打包作业
     * @param array $data 作业数据
     * @return array
     * @throws GuzzleException
     * @throws LogicException
     */
    public function orderJob(array $data): array
    {
        return $this->request('orderJob', 'POST', 'tolocus', $data, 'OrderJob');
    }

    /**
     * 上架/补货作业
     * @param array $data 作业数据
     * @return array
     * @throws GuzzleException
     * @throws LogicException
     */
    public function putawayJob(array $data): array
    {
        return $this->request('putawayJob', 'POST', 'tolocus', $data, 'PutawayJob');
    }

    /**
     * 获取 access_token
     * @return String
     * @throws GuzzleException
     * @throws LogicException
     */
    public function getAccessToken(): String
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

        $logMsg = [];

        // 记录三级的请求链路
        if (!empty($trace[1])) {
            $class0 = $trace[1]['class'];
            $method0 = $trace[1]['function'];
            $logMsg = [
                '当前请求类' => $class0 . '：' . $method0 . '()',
            ];

            if (!empty($trace[2])) {
                $class1 = $trace[2]['class'];
                $method1 = $trace[2]['function'];
                $logMsg['上一级请求类：'] = $class1 . '：' . $method1 . '()';
            }

            if (!empty($trace[3])) {
                $class2 = $trace[3]['class'];
                $method2 = $trace[3]['function'];
                $logMsg['上上一级请求类：'] = $class2 . '：' . $method2 . '()';
            }

            Helper::writeLog($this->serviceRequestLogFileName, $logMsg);
        }
    }

    /**
     * 异常处理
     * @param mixed $exception
     * @param string $name
     * @param string $method
     * @param string $url
     * @param array $data
     * @return mixed
     * @throws BindingResolutionException
     * @throws InvalidArgumentException
     * @throws Throwable
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws GuzzleException
     * @throws LogicException
     */
    public function handleException($exception, String $name, String $method, String $url, array $data): mixed
    {
        $exceptionMessage = $exception->getMessage();
        if ($exception instanceof ConnectException) {
            $responseBody = '';
        } else {
            $responseBody = (string)$exception->getResponse()->getBody();
        }

        $logMsg =  [
            'request_name' => $name,
            'method' => $method,
            'url' => $url,
            'data' => $data,
            'response_raw' => $responseBody,
            'exception_message' => $exceptionMessage,
            'http_code' => $exception->getCode(),
        ];
        Helper::WriteLog(
            $this->apiRequestLogFileName,
            $logMsg,
            'error'
        );

        Feishu::sendNotifyText("机器人服务异常： " . \PHP_EOL . str_limit(\json_encode($logMsg, \JSON_PRETTY_PRINT), 3000));

        throw new LogicException($exceptionMessage, 400);
    }
}
