<?php

namespace App\Services\CommodityMerge;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\Commodity;
use App\Exceptions\PublishCancelException;
use App\Helper;
use App\Jobs\CommodityMerge\QueryBuCommodityJob;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\Feishu;
use App\WarehouseEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Redis;

/**
 * @description 检测产品在系统内的状态，是否可以合并
 */
class CheckBuCommodityStatus
{
    public int|string $commodityId;
    public Commodity|BulkCommodity|Model|null $commodity;
    public array $log = [];
    public array $sendLog = [];
    public $result = [];
    private string $publishKey;
    private bool $isSendFeiShu = false;
    // 查询订单数量过多，是否使用异步查询
    private bool $async = false;

    public function __construct($commodityId)
    {
        $this->commodityId = $commodityId;
        $this->commodity = Commodity::query()
            ->withoutGlobalScope(DataTypeScope::class) // 取消全局作用域
            ->withTrashed()
            ->find($commodityId);

        // 初始化日志
        /** @psalm-suppress UndefinedMagicPropertyFetch */
        $this->sendLog = [
            "开始进行产品合并预检测业务冲突：SKU:{$this->commodity->SKU}，barCode：{$this->commodity->barCode}，产品ID：{$this->commodityId}",
            "开始查询时间：" . now()->format('Y-m-d H:i:s'),
        ];
        // 初始化redis监听key
        $this->publishKey = $this->commodityId . strval(random_int(10000, 99999));
    }

    public function setNotFeishu()
    {
        $this->isSendFeiShu = false;
    }

    public function setAsync(bool $async)
    {
        $this->async = $async;
    }

    public function getAsync()
    {
        return $this->async;
    }

    public function setLogPush($modelName, $modelId, $modelState): void
    {
        $content = "{$modelName}, ID：{$modelId}, 状态：{$modelState}";
        $this->log[] = $content;
    }

    public function checkAll()
    {
        $modelList = BaseData::getModelList();
        if ($this->getAsync() === true) {
            // 异步查询
            $this->result = BaseData::asyncQueryData($modelList, $this->publishKey, $this->commodityId);
        } else {
            // 同步查询
            $this->result = BaseData::queryData($modelList, $this->commodityId);
        }
        // 清楚查询为空的数据
        foreach ($this->result as $modelName => $result) {
            if (count($result) == 0) {
                unset($this->result[$modelName]);
            }
        }
        // 整理日志
        $this->keepLog();
        return count($this->result) != 0;
    }

    public function checkMultiple($modelList)
    {
        if ($this->getAsync() === true) {
            // 异步查询
            $this->result = BaseData::asyncQueryData($modelList, $this->publishKey, $this->commodityId);
        } else {
            // 同步查询
            $this->result = BaseData::queryData($modelList, $this->commodityId);
        }
        // 整理日志
        $this->keepLog();
        return count($this->result) != 0;
    }

    private function keepLog()
    {
        if (count($this->result) == 0) {
            // 业务没有冲突
            $this->log[] = '没有冲突';
        }
        foreach ($this->result as $results) {
            foreach ($results as $result) {
                $this->setLogPush($result['modelName'], $result['modelId'], $result['state']);
            }
        }

        $log = array_merge($this->sendLog, $this->log);
        // 记录日志
        Helper::writeLog('commodity-merge-bu-check', json_encode($log));

        if ($this->isSendFeiShu) {
            // 合并正常日志
            $this->sendLog = $log;
            $this->sendLog[] = '结束查询时间：' . now()->format('Y-m-d H:i:s');
            Feishu::sendNotifyText(implode("\n", $this->sendLog));
        }
    }
}
