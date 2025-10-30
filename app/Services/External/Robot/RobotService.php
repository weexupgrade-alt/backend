<?php

namespace App\Services\External\Robot;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\RobotEventLog;
use App\Models\RobotOrderJob;
use App\Models\RobotPutawayJob;
use App\Services\Internal\Notify\Feishu;
use ErrorException;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\ServerException;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Facades\Cache;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\InvalidArgumentException;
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
                'Content-Length'  => 0,
                'timeout' => 20,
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

            // 转换为 xml 格式
            $dataXml = ArrayToXml::convert($data, $xmlRoot);

            // 往日志文件写入请求日志
            Helper::WriteLog(
                $this->apiRequestLogFileName,
                [
                    'request_name' => $name,
                    'method' => $method,
                    'url' => $url,
                    'request_id' => $data['RequestId'] ?? '',
                    'event_name' => $data['EventType'] ?? '',
                    'data' => $data,
                    'dataXml' => $dataXml,
                ]
            );

            $response = $this->client->request($method, $url, [
                'body' => $dataXml,
                'headers' => [
                    'Authorization' => $authorzation,
                ],
            ]);

            $body = (string)$response->getBody();
            $responseData = \json_decode(str_replace('{}', '""', \json_encode(simplexml_load_string($body))), true);
            Helper::WriteLog(
                $this->apiRequestLogFileName,
                [
                    'request_name' => $name,
                    'request_id' => $data['RequestId'] ?? '',
                    'response_raw' => $body,
                    'response_json' => $responseData,
                ]
            );
            $responseData['RequestId'] = $data['RequestId'] ?? '';

            return $responseData;
        } catch (ClientException $exception) {
            $this->handleException($exception, $name, $method, $url, $data);
        } catch (ServerException $exception) {
            $this->handleException($exception, $name, $method, $url, $data);
        } catch (ConnectException $exception) {
            $this->handleException($exception, $name, $method, $url, $data);
        } catch (ErrorException $exception) {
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
     * @return string
     * @throws GuzzleException
     * @throws LogicException
     */
    public function getAccessToken(): string
    {
        $res = $this->request('getAccessToken', 'POST', 'login', [], 'root', 'Basic');
        Cache::put('robot_access_token', $res['Token'], $res['Expiry'] - 1);
        return $res['Token'];
    }

    /**
     * 请求链路日志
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
                // @codingStandardsIgnoreLine
                '当前请求类' => $class0 . '：' . $method0 . '()',
            ];

            if (!empty($trace[2])) {
                $class1 = $trace[2]['class'];
                $method1 = $trace[2]['function'];
                // @codingStandardsIgnoreLine
                $logMsg['上一级请求类：'] = $class1 . '：' . $method1 . '()';
            }

            if (!empty($trace[3])) {
                $class2 = $trace[3]['class'];
                $method2 = $trace[3]['function'];
                // @codingStandardsIgnoreLine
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
    public function handleException($exception, string $name, string $method, string $url, array $data): mixed
    {
        $exceptionMessage = $exception->getMessage();
        if ($exception instanceof ConnectException || $exception instanceof ErrorException) {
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

        // @codingStandardsIgnoreLine
        Feishu::sendNotifyText("机器人服务异常： " . \PHP_EOL . str_limit(\json_encode($logMsg, \JSON_PRETTY_PRINT), 3000), Feishu::LEVEL_ERROR, [
            Feishu::TAG_ROBOT
        ]);

        throw new LogicException(Helper::trans("exceptions.common.message", [
            'message' => $exceptionMessage
        ]), 400);
    }

    /**
     * 写入机器人回调日志
     * @param array $callbackData
     * @param string $jobType
     * @param string $eventResult
     * @return mixed
     * @throws BindingResolutionException
     * @throws InvalidArgumentException
     * @throws Throwable
     */
    public static function callBackLog(array $callbackData, string $jobType, string $eventResult = '')
    {
        // 往日志文件写入请求日志
        Helper::WriteLog(
            'robot-server-callback',
            [
                'request_name' => $jobType,
                'data' => $callbackData,
            ]
        );

        // 往数据库写入请求日志，因为请求 access_token 跟实际业务不相关（不存在 jobable_id 等信息），所以插入日志表
        if (\in_array($jobType, [RobotOrderJob::class , RobotPutawayJob::class])) {
            $robotEventLog = RobotEventLog::create([
                'jobable_id'       => $callbackData['JobId'] ?? 0,
                'jobable_type'     => $jobType,
                'event_name'       => $callbackData['EventType'] ?? '',
                'event_info'       => $callbackData['EventInfo'] ?? '',
                'request_id'       => $callbackData['RequestId'] ?? null,
                'originator'       => 'LOCUS',
                'meta'             => $callbackData,
                'event_result'     => $eventResult,
                'is_exception'     => $callbackData['IsException'] ?? false,
                'exception_code'   => $callbackData['ExceptionCode'] ?? '',
                'exception_reason' => $callbackData['ExceptionReason'] ?? '',
            ]);
        }
        return $robotEventLog ?? null;
    }

    /**
     * 生成请求ID
     * @return string
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public static function createRequestId()
    {
        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
        return $snowflake->id();
    }

    /**
     * 创建 RobotEventLog
     * @param array $data
     * @param string $name
     * @return mixed robotEventLogId
     */
    public static function createEventLog(array $data, string $name)
    {
        $robotEventLog = RobotEventLog::create([
            'jobable_id'    => $data['JobId'],
            'jobable_type'  => 'orderJob' == $name ? RobotOrderJob::class : RobotPutawayJob::class,
            'event_name'    => $data['EventType'],
            'event_info'    => '',
            'request_id'    => $data['RequestId'],
            'originator'    => 'ZIPTO',
            'meta'          => $data,
        ]);

        return $robotEventLog->id;
    }
}
