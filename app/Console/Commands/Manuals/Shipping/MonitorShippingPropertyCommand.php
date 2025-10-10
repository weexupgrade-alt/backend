<?php

namespace App\Console\Commands\Manuals\Shipping;

use App\ChannelsConfig;
use App\Helper;
use App\Models\ChannelsRemoteExtraTable;
use App\Services\Business\ShippingChannels\Factories\ShippingChannelFactory;
use App\Services\Internal\Notify\Feishu;
use App\ShippingChannel;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

// @codingStandardsIgnoreStart
class MonitorShippingPropertyCommand extends Command
{
    protected $signature = 'manuals:shipping:monitor-shipping-property';

    /**
     * 此脚本 正常为1分钟运行一次，保证某些属性需要精确到分钟来进行数据修改，
     * 由于此脚本运行的时间间隔太短，在写逻辑的时候需要严格主要运行时间，尽可能的避免脚本运行时间过长
     * 在脚本内区分了 1分钟， 10分钟，1小时的不同监控级别， 根据需要运行不同的级别
     */
    protected $description = '监控渠道某些属性的变动，及时更新到数据库内，在某些情况下，某些渠道的属性是会变动的， 可能涉及到具体的时间来变更某条数据，所以此脚本监控这些属性的变动，及时修改数据库内数据';

    public function handle(): void
    {
        // 每分钟执行
        $this->minutely();

        // 每10分钟执行
        if ($this->shouldRun('10min')) {
            $this->everyTenMinutes();
        }

        // 每小时执行
        if ($this->shouldRun('hourly')) {
            $this->hourly();
        }
    }

    protected function shouldRun(string $interval): bool
    {
        return match ($interval) {
            '10min' => now()->minute % 10 === 0,
            'hourly' => now()->minute === 0,
            default => false
        };
    }

    protected function recordChange($project, $msgBody, $level): void
    {
        // 写入日志，发送飞书推送
        // 整理消息内容
        $msg = implode(PHP_EOL, $msgBody['msg']);
        $log = implode(PHP_EOL, $msgBody['log']);
        Feishu::sendNotifyText($msg);
        Helper::writeLog('monitor-shipping-property', "$level $project " . PHP_EOL . $log);
    }

    protected function minutely(): void
    {
        $level = 'minutely';
        // 此处监控偏远地区邮编表的变动，issues:https://github.com/zipto/backend-app/issues/3755
        $result = $this->monitorRemoteExtra();
        if ($result['status'] === 'change') {
            $this->recordChange('remote_extra_table_change', $result, $level);
        }
    }

    /**
     * 每10分钟执行
     */
    protected function everyTenMinutes(): void
    {
        // pass
    }

    /**
     * 每小时执行
     */
    protected function hourly(): void
    {
        // pass
    }


    // 此处监控偏远地区邮编表的变动，issues:https://github.com/zipto/backend-app/issues/3755
    protected function monitorRemoteExtra(): array
    {
        $result = [
            'status' => 'success',
            'log' => [],
            'msg' => [],
        ];

        $rawConfig = ChannelsConfig::query()->get()->toArray();
        $rawRemoteExtraTable = ChannelsRemoteExtraTable::query()->get()->keyBy('key');
        foreach ($rawConfig as $config) {
            // 如果没有设置, 则跳过 不进行处理
            if (!isset($config['remote_extra_table'])) {
                continue;
            }
            // 查看数据是否有变动
            $config['warehouse_id'] = 1;
            $key = $config['key'];

            $channel = ShippingChannelFactory::create($key);
            $channel->applyConfig($config);

            $zoneTableName = $channel->getRemoteExtraZoneTableName();
            $zoneTableFilePath = config_path() . '/shipping/zone_tables/remote_extra/' . $zoneTableName . '.csv';
            if (!file_exists($zoneTableFilePath)) {
                return [];
            }
            $fileCsv = ShippingChannel::readCsv($zoneTableFilePath);

            $sqlCsv = $rawRemoteExtraTable[$key]->remote_extra;

            if (Arr::sortRecursive($fileCsv) !== Arr::sortRecursive($sqlCsv)) {
                // 检测到数据有变动， 更新新的数据
                $sqlData = $rawRemoteExtraTable[$key];
                $sqlData->remote_extra = $fileCsv;
                $sqlData->save();

                // 记录相关日志
                $result['status'] = 'change';
                $result['log'][] = $key . ' 偏远地区邮编表数据有变动，原始数据为：' . json_encode($sqlCsv) . '， 新数据为：' . json_encode($fileCsv);
                $result['msg'][] = $key . ' 偏远地区邮编表数据有变动，已经同步更新数据库';
            }
        }
        return $result;
    }
}
// @codingStandardsIgnoreEnd
