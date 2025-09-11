<?php

namespace App\Console\Commands\Ones\Release\Shipping;

use App\ChannelsConfig;
use App\Exceptions\LogicException;
use App\Models\ChannelsPriceTable;
use App\Models\ChannelsZoneTable;
use App\ShippingChannel;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class InitShippingZoneAndPriceTable extends Command
{
    protected $signature = 'one:release:shipping:init-shipping-zone-and-price-table {--type=check}';

    protected $description = '初始化渠道分区表以及价格表存入数据库';

    private $log = 'temp';

    public function handle()
    {
        $type = $this->option('type');
        // 拿取所有渠道配置
        $rawConfig = ChannelsConfig::query()->get();
        $rawConfig = $rawConfig->keyBy('key')->toArray();
        // 进行一个校验，看下是否有遗漏的分区表没有进行写入
        if ($type == 'check') {
            return $this->check($rawConfig);
        }
        // 开始进行数据的插入
        $this->check($rawConfig);
        return $this->createTable($rawConfig);
    }

    public function check($rawConfig): int
    {
        // 拿取所有分区表，并且去除空值
        $zoneList = collect($rawConfig)->pluck('zone_table')->unique()->filter()->toArray();
        // 确保系统内的分区表都至少有一个仓库存在
        // 拿取仓库内的分区表文件
        $path = config_path() . '/shipping/zone_tables/';
        // 获取目录内的所有文件名, 并去除.和..
        $files = array_diff(scandir($path), ['.', '..']);
        foreach ($zoneList as $zoneTable) {
            // 这里要进行一个正则判断，$files文件列表内的文件，要么包含 $zoneTable.csv , 要么包含 $zoneTable后面跟上任意一个数字.csv
            $pattern = '/^' . $zoneTable . '(\d+)?.csv$/';
            $match = preg_grep($pattern, $files);
            if (empty($match)) {
                throw new LogicException($zoneTable . '渠道分区表在系统文件内不存在');
            }
        }
        $this->echoInfo('检查成功，所有渠道分区表都存在');

        // 开始检查价格表
        $priceList = collect($rawConfig)->pluck('price_table')->unique()->filter()->toArray();
        $path = config_path() . '/shipping/price_tables/';
        $file = array_diff(scandir($path), ['.', '..']);
        foreach ($priceList as $priceTable) {
            if (!in_array($priceTable . '.csv', $file)) {
                throw new LogicException($priceTable . '渠道价格表在系统文件内不存在');
            }
        }
        $this->echoInfo('检查成功，所有渠道价格表都存在');

        return 1;
    }

    public function createTable($rawConfig): int
    {
        // 开始将分区表写入到数据库内
        $path = config_path() . '/shipping/zone_tables/';
        $files = array_diff(scandir($path), ['.', '..']);
        $matchedField = [];
        foreach ($rawConfig as $config) {
            if (empty($config['zone_table'])) {
                continue;
            }
            foreach ($files as $filename) {
                if (preg_match("/^{$config['zone_table']}(\d*)\.csv$/i", $filename, $matches)) {
                    $matchedField[] = [
                        'key' => $config['key'],
                        'warehouse_id' => $matches[1] === '' ? null : $matches[1],
                        'zone_name' => $config['zone_table'],
                        'filename' => $filename,
                    ];
                }
            }
        }
        // 开始准备读取文件并且插入数据库
        foreach ($matchedField as $field) {
            $warehouseId = $field['warehouse_id'];
            // 查看分区表是否已经存在了，如果存在则跳过处理，方便幂等执行脚本
            $exists = $warehouseId === null ?
                ChannelsZoneTable::query()->where([
                    'key' => $field['key'],
                ])->whereNull('warehouse_id')
                    ->exists() :
                ChannelsZoneTable::query()->where([
                    'key' => $field['key'],
                    'warehouse_id' => $field['warehouse_id'],
                ])->exists();

            // 如果已经存在了，则跳过。
            if ($exists) {
                continue;
            }
            $zoneTableModel = new ChannelsZoneTable([
                'key' => $field['key'],
                'warehouse_id' => $field['warehouse_id'],
                'zone_table' => ShippingChannel::readCsv($path . $field['filename'])
            ]);
            $zoneTableModel->save();
        }

        // 开始将价格表写入到数据库内
        $path = config_path() . '/shipping/price_tables/';
        foreach ($rawConfig as $config) {
            if (empty($config['price_table'])) {
                continue;
            }
            $priceTableFileName = $config['price_table'] . '.csv';
            $key = $config['key'];
            $warehouse_id = null;
            // 如果存在则跳过
            if (
                ChannelsPriceTable::query()
                    ->where([
                        'key' => $key,
                    ])
                    ->whereNull('warehouse_id')
                    ->exists()
            ) {
                continue;
            }
            // 开始插入数据
            $priceTableModel = new ChannelsPriceTable([
                'key' => $key,
                'warehouse_id' => $warehouse_id,
                'price_table' => ShippingChannel::readCsv($path . $priceTableFileName),
            ]);
            $priceTableModel->save();
        }
        return 1;
    }

    public function echoInfo($msg)
    {
        echo $msg . PHP_EOL;
    }
}
// @codingStandardsIgnoreEnd
