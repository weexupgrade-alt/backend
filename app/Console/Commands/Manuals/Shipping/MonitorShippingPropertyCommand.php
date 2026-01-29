<?php

namespace App\Console\Commands\Manuals\Shipping;

use App\ChannelsConfig;
use App\Helper;
use App\Models\ChannelsPriceTable;
use App\Models\ChannelsBlockArea;
use App\Models\ChannelsRemoteExtraTable;
use App\Models\ChannelsZoneTable;
use App\Models\WarehouseShippingChannel;
use App\Services\Business\ShippingChannels\Factories\ShippingChannelFactory;
use App\Services\Business\ShippingChannels\ShippingChannels\FedExGrdLargeChannel;
use App\Services\Internal\Notify\Feishu;
use App\ShippingChannel;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

// @codingStandardsIgnoreStart
class MonitorShippingPropertyCommand extends Command
{
    protected $signature = 'manuals:shipping:monitor-shipping-property {--type=default} {--isRepair=0}';

    /**
     * 此脚本 正常为1分钟运行一次，保证某些属性需要精确到分钟来进行数据修改，
     * 由于此脚本运行的时间间隔太短，在写逻辑的时候需要严格主要运行时间，尽可能的避免脚本运行时间过长
     * 在脚本内区分了 1分钟， 10分钟，1小时的不同监控级别， 根据需要运行不同的级别
     */
    protected $description = '监控渠道某些属性的变动，及时更新到数据库内，在某些情况下，某些渠道的属性是会变动的， 可能涉及到具体的时间来变更某条数据，所以此脚本监控这些属性的变动，及时修改数据库内数据';

    public $isRepair = false;

    public function handle(): void
    {
        $type = $this->option('type');
        $this->line('type：' . $type);
        $this->isRepair = (int)$this->option('isRepair') == 1;

        $is10Min = $this->shouldRun('10min');
        $isHourly = $this->shouldRun('hourly');

        $rawConfig = ChannelsConfig::query()->get()->toArray();
        // 每分钟执行
        $this->minutely($rawConfig);
        // 强制执行 所有时间段的检查或操作
        if ($type == 'force') {
            $this->everyTenMinutes($rawConfig);
            $this->hourly($rawConfig);
            return;
        }

        // 每10分钟执行
        if ($is10Min) {
            $this->everyTenMinutes($rawConfig);
        }

        // 每小时执行
        if ($isHourly) {
            $this->hourly($rawConfig);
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

    protected function recordChange($project, $msgBodys, $level): void
    {
        // 飞书不同错误整合推送
        $feiShuMsg = [
            'info' => [],
            'error' => [],
        ];
        foreach ($msgBodys as $msgBody) {
            // 检测通过跳过。
            if ($msgBody['status'] == 'success') {
                return;
            }
            // 指定错误级别
            $feiShuLevel = match ($msgBody['status']) {
                'error' => 'error',
                'change' => 'info',
                default => 'info'
            };
            // 写入日志，发送飞书推送
            $feiShuMsg[$feiShuLevel][] = $msgBody['msg'];
            Helper::writeLog('monitor-shipping-property', "$level $project " . PHP_EOL . $msgBody['log']);
        }
        // 整合推送飞书
        foreach ($feiShuMsg as $feiShuLevel => $msgArr) {
            if (count($msgArr) == 0) {
                continue;
            }
            $msg = implode(PHP_EOL, $msgArr);
            Feishu::sendNotifyText($msg, $feiShuLevel);
            // 输出命令行显示
            $this->line($feiShuLevel . '：');
            $this->line($msg);
            $this->line(PHP_EOL);
        }
    }

    protected function minutely($rawConfig): void
    {
        $level = 'minutely';
        // 此处监控偏远地区邮编表的变动，issues:https://github.com/zipto/backend-app/issues/3755
        $result = self::monitorRemoteExtra($rawConfig);
        $this->recordChange('remote_extra_table_change', $result, $level);
    }

    /**
     * 每10分钟执行
     */
    protected function everyTenMinutes($rawConfig): void
    {
        // pass
    }

    /**
     * 每小时执行
     */
    protected function hourly($rawConfig): void
    {
        // 在这里进行一个检测，检测系统内的数据是否和配置文件一致，不一致则先进行报错，待处理
        $level = 'hourly';
        $result = self::checkPriceTableData($rawConfig, $this->isRepair);
        $this->recordChange('check_price_table_data', $result, $level);

        $result = self::checkZoneTableData($rawConfig, $this->isRepair);
        $this->recordChange('check_zone_table_data', $result, $level);

        $result = self::checkBlockAreaData($rawConfig, $this->isRepair);
        $this->recordChange('check_remote_area_data', $result, $level);
    }

    // 检测系统内所有的不发货地区邮编表本地文件是否和数据库数据不一致
    public static function checkBlockAreaData($rawConfig, $isRepair = false): array
    {
        $result = [];
        $blockAreaSqlData = ChannelsBlockArea::query()->get()->keyBy('key');

        // 检查不发货地区邮编表
        $blockAreaFile = config('shipping.block_area') ?? [];
        $blockAreaTables = collect($rawConfig)->reduce(function ($carry, $config) {
            $table = $config['block_area_table'] ?? null;
            if ($table) {
                $channelKey = $config['key'] ?? '';
                if (!isset($carry[$table])) {
                    $carry[$table] = [];
                }
                $carry[$table][] = $channelKey;
            }
            return $carry;
        }, []);

        foreach ($blockAreaTables as $blockAreaTable => $channelKeys) {
            $channelLabel = implode(',', array_filter($channelKeys));
            if (!array_key_exists($blockAreaTable, $blockAreaFile)) {
                $result[] = [
                    'status' => 'error',
                    'log' => $channelLabel . ' 渠道；不发货地区表 ' . $blockAreaTable . ' 未在配置文件中找到',
                    'msg' => $channelLabel . ' 渠道；不发货地区表 ' . $blockAreaTable . ' 未在配置文件中找到',
                ];
                continue;
            }

            $blockAreaFileData = $blockAreaFile[$blockAreaTable];
            $blockAreaSql = $blockAreaSqlData->get($blockAreaTable);
            if (!$blockAreaSql) {
                $result[] = [
                    'status' => 'error',
                    'log' => $channelLabel . ' 渠道；不发货地区表 ' . $blockAreaTable . ' 未写入数据库，请检查',
                    'msg' => $channelLabel . ' 渠道；不发货地区表 ' . $blockAreaTable . ' 未写入数据库，请检查',
                ];
                continue;
            }

            $blockAreaSqlDataArr = $blockAreaSql->block_area ?? [];
            if (Arr::sortRecursive($blockAreaFileData) !== Arr::sortRecursive($blockAreaSqlDataArr)) {
                if ($isRepair) {
                    $blockAreaSql->block_area = $blockAreaFileData;
                    $blockAreaSql->save();
                }
                // 记录相关日志
                $result[] = [
                    'status' => 'error',
                    'log' => $channelLabel . ' 渠道；不发货地区表 ' . $blockAreaTable . '，文件和数据库内数据不一致，文件数据为：' . json_encode($blockAreaFileData) . '， 数据库数据为：' . json_encode($blockAreaSqlDataArr),
                    'msg' => $channelLabel . ' 渠道；不发货地区表 ' . $blockAreaTable . '，文件和数据库内数据不一致，请进行检查',
                ];
            }
        }
        return $result;
    }

    // 检测一下系统内所有的分区表本地文件是否和数据库数据不一致
    public static function checkZoneTableData($rawConfig, $isRepair = false): array
    {
        $result = [];
        $zoneTableSqlData = ChannelsZoneTable::query()->get();

        // 这里去拿下仓库渠道绑定关系数据，看下渠道都有哪些仓库开通了，如果渠道使用仓库来进行分区表的情况下， 对应文件要存在
        // 返回启用的渠道数据
        $warehouseShippingChannel = WarehouseShippingChannel::query()
            ->where('status', true)
            ->get();
        // 检查分区表
        foreach ($rawConfig as $config) {
            $key = $config['key'];
            // 检查分区表
            if (!isset($config['zone_table']) || $config['disabled']) {
                continue;
            }
            // 直接去查所有的分区表，去数据库中去找对应，找不到则报错
            $path = config_path() . '/shipping/zone_tables/';
            $files = array_diff(scandir($path), ['.', '..']);
            // 区分仓库获取分区表， 那么查看下对应仓库的分区表文件是否存在
            if ($config['use_warehouse_zone']) {
                $channelWarehouseIds = $warehouseShippingChannel->filter(function ($item) use ($key) {
                    return $item->channel_key == $key;
                })
                    ->pluck('warehouse_id')
                    ->toArray();
                foreach ($channelWarehouseIds as $channelWarehouseId) {
                    $channelWarehouseZoneFileName = $config['zone_table'] . $channelWarehouseId . '.csv';
                    if (!in_array($channelWarehouseZoneFileName, $files)) {
                        $result[] = [
                            'status' => 'error',
                            'log' => $key . ' 渠道；仓库：' . $channelWarehouseId . '；设置的有分区表属性 ' . $config['zone_table'] . '，但是没有在系统内文件中没有找到对应文件',
                            'msg' => $key . ' 渠道；仓库：' . $channelWarehouseId . '；设置的有分区表属性 ' . $config['zone_table'] . '，但是没有在系统内文件中没有找到对应文件',
                        ];
                    }
                }
            }
            foreach ($files as $filename) {
                if (preg_match("/^{$config['zone_table']}(\d*)\.csv$/i", $filename, $matches)) {
                    $field = [
                        'key' => $config['key'],
                        'warehouse_id' => $matches[1] === '' ? null : $matches[1],
                        'filename' => $filename,
                    ];
                    $zoneFileData = ShippingChannel::readCsv($path . $field['filename']);
                    $zoneSqlData = $zoneTableSqlData->where('key', $field['key']);
                    if ($field['warehouse_id'] === null) {
                        $zoneSqlData = $zoneSqlData->whereNull('warehouse_id');
                    } else {
                        $zoneSqlData = $zoneSqlData->where('warehouse_id', $field['warehouse_id']);
                    }
                    $zoneSqlData = $zoneSqlData->first();
                    if (!isset($zoneSqlData->zone_table)) {
                        $result[] = [
                            'status' => 'error',
                            'log' => $key . ' 渠道；仓库：' . $field['warehouse_id'] . '；设置的有分区表属性 ' . $config['zone_table'] . '，但是没有在数据库内找到对应数据，请检查',
                            'msg' => $key . ' 渠道；仓库：' . $field['warehouse_id'] . '；设置的有分区表属性 ' . $config['zone_table'] . '，但是没有在数据库内找到对应数据，请检查',
                        ];
                        continue;
                    }
                    // 开始进行比对
                    $zoneSqlDataFileContent = $zoneSqlData->zone_table;
                    if (Arr::sortRecursive($zoneFileData) !== Arr::sortRecursive($zoneSqlDataFileContent)) {
                        // 记录相关日志
                        $result[] = [
                            'status' => 'error',
                            'log' => $key . ' 渠道；仓库：' . $field['warehouse_id'] . '；渠道分区表数据有变动，文件和数据库内数据不一致，文件数据为：' . json_encode($zoneFileData) . '， 数据库数据为：' . json_encode($zoneSqlDataFileContent),
                            'msg' => $key . ' 渠道；仓库：' . $field['warehouse_id'] . '；渠道分区表数据有变动，文件和数据库内数据不一致，请进行检查',
                        ];
                        if ($isRepair) {
                            $zoneSqlData->zone_table = $zoneFileData;
                            $zoneSqlData->save();

                            // 记录相关日志
                            $result[] = [
                                'status' => 'error',
                                'log' => $key . ' 渠道；仓库：' . $field['warehouse_id'] . '；渠道分区表数据有变动，文件和数据库内数据不一致，修复完毕，以文件数据为主，已经更新了数据库数据，文件数据为：' . json_encode($zoneFileData) . '， 数据库数据为：' . json_encode($zoneSqlDataFileContent),
                                'msg' => $key . ' 渠道；仓库：' . $field['warehouse_id'] . '；渠道分区表数据有变动，文件和数据库内数据不一致，修复完毕，以文件数据为主，已经更新了数据库数据'
                            ];
                        }
                    }
                }
            }

        }
        return $result;
    }

    // 检测一下系统内所有的价格表本地文件是否和数据库数据不一致
    public static function checkPriceTableData($rawConfig, $isRepair): array
    {
        $result = [];
        $priceTableSqlData = ChannelsPriceTable::query()->get()->keyBy('key');

        // 检查价格表
        $fedexGrdLargeChannelKey = (new FedExGrdLargeChannel())->key;
        foreach ($rawConfig as $config) {
            $key = $config['key'];
            if (!isset($config['price_table']) || $config['disabled']) {
                continue;
            }
            $priceTableSqlKey = $key;
            $checkResult = self::checkPriceTableShippingChannel($key, $config['price_table'], $priceTableSqlKey, $priceTableSqlData, $isRepair);
            if (!empty($checkResult)) {
                $result = array_merge($result, $checkResult);
            }

            //FedEx_GRD_LARGE 退件价格表
            if ($key == $fedexGrdLargeChannelKey) {
                $priceTableSqlKey = $key . strtoupper(FedExGrdLargeChannel::RETURN_ORDER_PRICE_TABLE_SUFFIX);
                $priceTable = $config['price_table'] .FedExGrdLargeChannel::RETURN_ORDER_PRICE_TABLE_SUFFIX;
                $checkResult = self::checkPriceTableShippingChannel($key, $priceTable, $priceTableSqlKey, $priceTableSqlData, $isRepair);
                if (!empty($checkResult)) {
                    $result = array_merge($result, $checkResult);
                }
            }
        }

        return $result;
    }


    /**
     * @param $key string 渠道 key
     * @param $priceTable string 渠道里定义price_table字段值
     * @param $priceTableSqlKey string ChannelsPriceTable 的KEY
     * @param $priceTableSqlData array ChannelsPriceTable 以KEY分组的所有数据
     * @param $isRepair bool 是否修复
     * @return array
     */
    private static function checkPriceTableShippingChannel($key, $priceTable, $priceTableSqlKey, $priceTableSqlData, $isRepair)
    {
        $result = [];
        $priceTableFilePath = config_path() . '/shipping/price_tables/' . $priceTable . '.csv';
        if (!file_exists($priceTableFilePath)) {
            $result[] = [
                'status' => 'error',
                'log' => $key . ' 渠道设置的有价格表属性 ' . $priceTable . '，但是没有在系统内找到对应文件，请检查',
                'msg' => $key . ' 渠道设置的有价格表属性 ' . $priceTable . '，但是没有在系统内找到对应文件，请检查'
            ];
            return $result;
        }
        $priceFileData = ShippingChannel::readCsv($priceTableFilePath);
        if (!isset($priceTableSqlData[$priceTableSqlKey]->price_table)) {
            $result[] = [
                'status' => 'error',
                'log' => $key . ' 渠道设置的有价格表属性 ' . $priceTable . '，但是没有在数据库内找到对应数据，请检查',
                'msg' => $key . ' 渠道设置的有价格表属性 ' . $priceTable . '，但是没有在数据库内找到对应数据，请检查'
            ];
            if ($isRepair) {
                $repairSqlData = new ChannelsPriceTable();
                $repairSqlData->key = $priceTableSqlKey;
                $repairSqlData->price_table = $priceFileData;
                $repairSqlData->save();
                //记录日志
                $result[] = [
                    'status' => 'error',
                    'log' => $priceTableSqlKey . ' 渠道设置的有价格表属性，但是没有在数据库内找到对应数据，修复完毕，新增了数据库数据，文件数据为：' . json_encode($priceFileData),
                    'msg' => $priceTableSqlKey . ' 渠道设置的有价格表属性，但是没有在数据库内找到对应数据，修复完毕，新增了数据库数据'
                ];
            }
            return $result;
        }
        $priceSqlData = $priceTableSqlData[$priceTableSqlKey]->price_table;

        if (Arr::sortRecursive($priceFileData) !== Arr::sortRecursive($priceSqlData)) {
            // 记录相关日志
            $result[] = [
                'status' => 'error',
                'log' => $priceTableSqlKey . ' 渠道价格表数据有变动，文件和数据库内数据不一致，文件数据为：' . json_encode($priceFileData) . '， 数据库数据为：' . json_encode($priceSqlData),
                'msg' => $priceTableSqlKey . ' 渠道价格表数据有变动，文件和数据库内数据不一致，请进行检查'
            ];

            if ($isRepair) {
                // 执行修复
                $repairSqlData = ChannelsPriceTable::query()->where('key', $priceTableSqlKey)->first();
                $repairSqlData->price_table = $priceFileData;
                $repairSqlData->save();
                // 记录相关日志
                $result[] = [
                    'status' => 'error',
                    'log' => $priceTableSqlKey . ' 渠道价格表数据有变动，文件和数据库内数据不一致，修复完毕，以文件数据为主，已经更新了数据库数据，文件数据为：' . json_encode($priceFileData) . '， 数据库数据为：' . json_encode($priceSqlData),
                    'msg' => $priceTableSqlKey . ' 渠道价格表数据有变动，文件和数据库内数据不一致，修复完毕，以文件数据为主，已经更新了数据库数据'
                ];
            }
            return $result;
        }
        return $result;
    }


    // 此处监控偏远地区邮编分区表的变动，issues:https://github.com/zipto/backend-app/issues/3755
    public static function monitorRemoteExtra($rawConfig): array
    {
        $result = [];

        $rawRemoteExtraTable = ChannelsRemoteExtraTable::query()->get()->keyBy('key');
        foreach ($rawConfig as $config) {
            // 如果没有设置，或者渠道已经被禁用, 则跳过 不进行处理
            if (!isset($config['remote_extra_table']) || $config['disabled']) {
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
                $result[] = [
                    'status' => 'change',
                    'log' => $key . ' 偏远地区邮编分区表数据有变动，数据库数据为：' . json_encode($sqlCsv) . '， 文件数据为：' . json_encode($fileCsv),
                    'msg' => $key . ' 偏远地区邮编分区表数据有变动，已经同步更新数据库',
                ];
            }
        }
        return $result;
    }
}
// @codingStandardsIgnoreEnd
