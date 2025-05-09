<?php

namespace App\Services\External\Ali;

use App\Services\Internal\Notify\Feishu;
use Exception;
use Illuminate\Support\Facades\App;
use Zipto\AliyunLogSdk\Client;
use Zipto\AliyunLogSdk\ProtoBuf\Log as LogItem;
use Zipto\AliyunLogSdk\ProtoBuf\Log\Content;

class AliLog
{
    protected array $cache = [];

    protected int $timestamp = 0;
    protected int $size = 0;

    public function __construct()
    {
        $this->timestamp = time();
    }

    /**
     * @return bool
     * 判断能否推送
     */
    public function canPush()
    {
        $config = config('aliyun_log');
        if (
            App::environment("local") ||
            App::environment("testing") || !$config['push']
        ) { //local 和 testing 不推送、明确配置了不推送也不推送
            return false;
        }
        return true;
    }

    /**
     * @return int
     * 获得当前 cache 里有多少条日志
     */
    public function count()
    {
        $count = 0;
        foreach ($this->cache as $logstore => $logs) {
            $count += count($logs);
        }
        return $count;
    }

    /**
     * @return Client
     */
    protected function getAliClient()
    {
        $config = config('aliyun_log');
        return new Client($config['access_key_id'], $config['access_key_secret'], $config['endpoint'], $config['project']);
    }

    public function appendLog(string $logstore, string $message, string $level)
    {
        if (!$this->canPush()) {  //如果无需推送，就返回，避免写如数组，浪费甚至耗尽内存
            return ;
        }
        $item = [
            'message' => $message,
            'level' => $level,
            'created_at' => date("Y-m-d H:i:s"),
            'timestamp' => microtime(true),
        ];
        if (isset($this->cache[$logstore])) {
            $this->cache[$logstore][] = $item;
        } else {
            $this->cache[$logstore] = [$item];
        }

        // 统计大小
        $this->size += strlen($message);

        if ($this->count() > config('aliyun_log.async_max_cache')) {
            $this->sendBatch();
        }

        if ($this->size >= config('aliyun_log.async_max_length')) {
            $this->sendBatch();
            $this->size = 0;
        }

        // 如果超过了最大缓存时间，也推送一次，避免有些日志长时间积压在 cache 里
        if (time() - $this->timestamp > config('aliyun_log.async_max_second')) {
            $this->sendBatch();
            $this->timestamp = time();
        }
    }

    /**
     * @return void
     * 把当前积压在 cache 里的日志，推送一次
     */
    public function sendBatch()
    {
        $array = [];
        if (!$this->canPush()) {
            return;
        }
        $client = $this->getAliClient();
        try {
            foreach ($this->cache as $logstore => $items) {
                $client->setLogStore($logstore);
                $logs = [];
                foreach ($items as $item) {
                    $log = new LogItem();
                    $log->setTime(time());
                    $contents = [];
                    foreach ($item as $key => $value) {
                        $content = new Content();
                        $content->setKey($key);
                        $content->setValue($value);
                        $contents[] = $content;
                        $array[] = [
                            'key' => $key,
                            'value' => $value
                        ];
                    }

                    $log->setContents($contents);
                    $logs[] = $log;
                }
                unset($this->cache[$logstore]);

                $client->log($logs);
            }
        } catch (Exception $e) {
            if (env('APP_ENV') == 'testing') { // 测试的异常，不发飞书
                return ;
            }
            Feishu::sendNotifyText("日志推送阿里云报错" . $e->getMessage(), Feishu::LEVEL_ERROR, [
                Feishu::TAG_ALIYUN
            ]);
            file_put_contents("/var/www/webapp/storage/logs/ali_error.log", "日志推送阿里云报错:" . json_encode($array) . PHP_EOL, FILE_APPEND);
        }
    }
    /**
     * 实时推送一次
     * @return void
     */
    public function sendOnce(string $logstore, string $message, string $level)
    {
        if (!$this->canPush()) {
            return ;
        }
        $client = $this->getAliClient();
        $client->setLogStore($logstore);
        $item = [
            'message' => $message,
            'level' => $level,
            'created_at' => date("Y-m-d H:i:s"),
            'timestamp' => microtime(true),
        ];
        try {
            $log = new LogItem();
            $log->setTime(time());
            $contents = [];
            foreach ($item as $key => $value) {
                $content = new Content();
                $content->setKey($key);
                $content->setValue($value);
                $contents[] = $content;
            }
            $log->setContents($contents);
            $client->log([$log]);
        } catch (Exception $e) {
            Feishu::sendNotifyText("日志推送阿里云报错" . $e->getMessage(), Feishu::LEVEL_ERROR, [
                Feishu::TAG_ALIYUN
            ]);
        }
    }
}
