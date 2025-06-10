<?php

namespace App\Console\Commands\Sys\Check;

use Aliyun_Log_Client;
use Aliyun_Log_Models_GetLogsRequest;
use Aliyun_Log_Models_ListLogstoresRequest;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class AliyunLogCheck extends Command
{
    protected $signature = 'sys:check:aliyun-log-check';

    // @codingStandardsIgnoreLine
    protected $description = '定时检查阿里云日志的各种情况';

    private $client;

    private array $log = [];

    public function handle()
    {
        $config = config('aliyun_log');

        $endpoint = "http://" . $config['endpoint'];
        $accessKeyId = strval($config['access_key_id']);
        $accessKeySecret = strval($config['access_key_secret']);
        // 不进行半年日志检测的日志列表
        $whiteList = $config['white_list'];
        // 现有日志列表
        $logList = $config['log_list'];

        $this->client = new Aliyun_Log_Client(
            $endpoint,
            $accessKeyId,
            $accessKeySecret
        );

        $project = $config['project'];
        $logstores = $this->listLogstores($project);
        if (empty($logstores) || count($logstores) == 0) {
            // @codingStandardsIgnoreLine
            throw new \Exception('未获取到阿里云日志库数据，请检查配置');
        }
        // 这里检测一下，如果 $logstores 内存在现有列表之外的日志，则进行一个飞书推送
        $logstoresDiff = array_diff($logstores, $logList);
        if (count($logstoresDiff) > 0) {
            // @codingStandardsIgnoreLine
            $this->log[] = "### 😢 项目 {$project} 以下日志库不在现有日志列表内！请检查日志存在的必要！：" . PHP_EOL . PHP_EOL;
            $this->log[] = PHP_EOL . implode(', ', $logstoresDiff) . PHP_EOL;
        }
        $this->log[] = "---" . PHP_EOL;
        // @codingStandardsIgnoreLine
        $this->log[] = "### 项目：{$project} 以下日志超过6个月未写入数据，请注意 🚦" . PHP_EOL . PHP_EOL;
        // 检测日志库最后写入时间
        foreach ($logstores as $logstore) {
            // 跳过白名单
            if (in_array($logstore, $whiteList)) {
                continue;
            }
            $lastWriteTime = $this->getLastWriteTime($project, $logstore);

            if ($lastWriteTime && $lastWriteTime->diffInMonths(now()) >= 6) {
                $this->log[] = sprintf(
                    // @codingStandardsIgnoreLine
                    "%s, 最后写入时间：%s",
                    $logstore,
                    $lastWriteTime->format('Y-m-d H:i:s')
                );
            }
        }
        print_r($this->log);
        /** @psalm-suppress RedundantCondition */
        if (count($this->log) > 0) { /** @phpstan-ignore-line */
            // @codingStandardsIgnoreLine
            $sendMessage = '## 【每日阿里云日志库检测】👀' . PHP_EOL . PHP_EOL;
            $sendMessage .= implode(PHP_EOL, $this->log);
            Feishu::sendNotifyText($sendMessage, Feishu::LEVEL_INFO);
        }
    }

    /**
     * 获取日志库的最后写入时间
     */
    private function getLastWriteTime($project, $logstore)
    {
        try {
            $request = new Aliyun_Log_Models_GetLogsRequest(
                $project,
                $logstore,
                strtotime('-1 year'), // 查询1年内日志
                time(),
                '',
                '', // 不设查询条件
                1,  // 只查最后1条
                0,
                true // 按时间倒序
            );

            $response = $this->client->getLogs($request);
            $logs = $response->getLogs();

            return $logs ? Carbon::createFromTimestamp($logs[0]->getTime()) : null;
        } catch (\Exception $e) {
            // 捕获空日志库异常
            return null;
        }
    }

    /**
     * 获取项目下的所有日志库列表
     */
    private function listLogstores($project)
    {
        $request = new Aliyun_Log_Models_ListLogStoresRequest($project);
        $response = $this->client->listLogStores($request);

        return $response->getLogstores() ?? [];
    }
}
