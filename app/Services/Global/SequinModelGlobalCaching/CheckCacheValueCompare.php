<?php

namespace App\Services\Global\SequinModelGlobalCaching;

use App\Helper;
use App\Services\Internal\Notify\Feishu;

trait CheckCacheValueCompare
{
    protected function compareMoreCacheValue(array $cacheValues, array $dbValues): mixed
    {
        $id = $this->model->getKeyName();
        $cacheIdsValues = [];
        foreach ($cacheValues as $cacheValue) {
            $cacheId = $cacheValue[$id] ?? null;
            if (!$cacheId) {
                continue;
            }
            $cacheIdsValues[$cacheId] = $cacheValue;
        }
        foreach ($dbValues as $dbValue) {
            $dbId = $dbValue[$id] ?? null;
            if (!$dbId) {
                continue;
            }
            if (isset($cacheIdsValues[$dbId])) {
                $this->compareOneCacheValue($cacheIdsValues[$dbId], $dbValue);
            }
        }
        return null;
    }

    /**
     * @param array $cacheValue
     * @param array $dbValue
     * @return mixed
     */
    protected function compareOneCacheValue(array $cacheValue, array|null $dbValue): mixed
    {
        // @codingStandardsIgnoreStart
        $title = "【检测到缓存数据与数据库数据不一致，请检查】" . PHP_EOL;
        $retWaringMessage = null;
        $id = $this->model->getKeyName();
        $table = $this->model->getTable();
        $cacheIdValue = $cacheValue[$id] ?? null;
        $dbIdValue = $dbValue[$id] ?? null;
        if ($cacheIdValue != $dbIdValue) {
            $retWaringMessage = $title;
            $retWaringMessage .= "异常原因：{$table}主键不一致" . PHP_EOL;
            $retWaringMessage .= "---------------------------" . PHP_EOL;;
            $retWaringMessage .= "cache id：{$cacheIdValue}" . PHP_EOL;
            $retWaringMessage .= "db id：{$dbIdValue}" . PHP_EOL;
            $this->sendWarningNotify($retWaringMessage);
            $message = "{$retWaringMessage} cache:" . json_encode($cacheValue) . ',db:' . json_encode($dbValue);
            Helper::writeLog('sequin_model_global_cache', $message, "error", -1);
            return $retWaringMessage;
        }
        $cacheUpdateVale = $cacheValue['updated_at'] ?? null;
        $dbUpdateVale = $dbValue['updated_at'] ?? null;
        if ($cacheUpdateVale != $dbUpdateVale) {
            $retWaringMessage = $title;
            $retWaringMessage .= "异常原因：{$table}-{$dbIdValue}更新时间不一致" . PHP_EOL;
            $retWaringMessage .= "---------------------------" . PHP_EOL;;
            $retWaringMessage .= "id：{$dbIdValue}" . PHP_EOL;
            $retWaringMessage .= "cache updated_at：{$cacheUpdateVale}" . PHP_EOL;
            $retWaringMessage .= "db updated_at：{$dbUpdateVale}" . PHP_EOL;
            $message = "{$retWaringMessage} cache:" . json_encode($cacheValue) . ',db:' . json_encode($dbValue);
            Helper::writeLog('sequin_model_global_cache', $message, "error", -1);
            $this->sendWarningNotify($retWaringMessage);
            return $retWaringMessage;
        }
        return null;
        // @codingStandardsIgnoreEnd
    }

    protected function sendWarningNotify($sendMessage)
    {
        Feishu::sendNotifyText($sendMessage, Feishu::LEVEL_WARN, []);
    }
}
