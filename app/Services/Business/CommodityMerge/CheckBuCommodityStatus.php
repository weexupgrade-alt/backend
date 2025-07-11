<?php

namespace App\Services\Business\CommodityMerge;

use App\Commodity;
use App\Helper;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Database\Eloquent\Model;

/**
 * @description 检测产品在系统内的状态，是否可以合并
 */
class CheckBuCommodityStatus
{
    public int|string $commodityId;
    public Commodity|Model|null $commodity;
    public array $log = [];
    public array $sendLog = [];
    public $result = [];
    private bool $isSendFeiShu = false;

    public function __construct($commodityId)
    {
        $this->commodityId = $commodityId;
        $this->commodity = Commodity::query()
            ->withTrashed()
            ->find($commodityId);

        // 初始化日志
        /** @psalm-suppress UndefinedMagicPropertyFetch */
        $this->sendLog = [
            "开始进行产品合并预检测业务冲突：SKU:{$this->commodity->SKU}，barCode：{$this->commodity->barCode}，产品ID：{$this->commodityId}",
            "开始查询时间：" . now()->format('Y-m-d H:i:s'),
        ];
    }

    public function setLogPush($modelName, $modelId, $modelState): void
    {
        $content = "{$modelName}, ID：{$modelId}, 状态：{$modelState}";
        $this->log[] = $content;
    }

    public function checkAll()
    {
        $modelList = BaseData::getModelList();
        // 同步查询
        $this->result = BaseData::queryData($modelList, $this->commodityId);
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
