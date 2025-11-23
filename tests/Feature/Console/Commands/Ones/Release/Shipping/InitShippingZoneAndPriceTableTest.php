<?php

namespace Tests\Feature\Console\Commands\Ones\Release\Shipping;

use App\ChannelsConfig;
use App\Commodity;
use App\Models\ChannelsPriceTable;
use App\Models\ChannelsZoneTable;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\ShippingChannel;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class InitShippingZoneAndPriceTableTest extends FeatureTestCase
{
    public function testHandle()
    {
        // 拿取所有渠道配置
        $rawConfig = ChannelsConfig::query()->get();
        $rawConfig = $rawConfig->keyBy('key')->toArray();
        // 查看下数据是否插入进来了, 并且验证下准确度
        $path = config_path() . '/shipping/zone_tables/';
        $files = array_diff(scandir($path), ['.', '..']);
        foreach ($rawConfig as $config) {
            if (empty($config['zone_table'])) {
                continue;
            }
            foreach ($files as $filename) {
                if (preg_match("/^{$config['zone_table']}(\d*)\.csv$/i", $filename, $matches)) {
                    $key = $config['key'];
                    $warehouse_id = $matches[1] ?? '';
                    $useWarehosueZone = $config['use_warehouse_zone'];

                    $channelsZoneTable = ChannelsZoneTable::query()
                        ->where([
                            'key' => $key,
                        ]);
                    if ($useWarehosueZone) {
                        $channelsZoneTable = $channelsZoneTable->where('warehouse_id', $warehouse_id);
                    } else {
                        $channelsZoneTable = $channelsZoneTable->whereNull('warehouse_id');
                    }

                    $channelsZoneTable = $channelsZoneTable->first();
                    if (!$channelsZoneTable) {
                        $this->fail($key . '.' . $config['zone_table'] . '；渠道分区表不存在');
                    }

                    // 验证下分区表内容是否一致
                    $zoneData = ShippingChannel::readCsv($path . $filename);
                    if (Arr::sortRecursive($zoneData) !== Arr::sortRecursive($channelsZoneTable->zone_table)) {
                        $this->fail($key . '.' . $config['zone_table'] . '；渠道分区表文件内容与数据库内容不一致');
                    }
                }
            }
        }
        // 验证下价格表写入是否成功
        $priceCount = collect($rawConfig)->pluck('price_table')->filter()->count();
        // 查看一下总共多少价格表写入到了数据库内
        $channelPriceCount = ChannelsPriceTable::query()->count();
        if ($priceCount !== $channelPriceCount) {
            $this->fail('价格表写入到数据库数量不一致，应该写入的数量为：' . $priceCount . '，实际写入的数量为：' . $channelPriceCount);
        }

        // 检查一下写入的内容
        $path = config_path() . '/shipping/price_tables/';
        $files = array_diff(scandir($path), ['.', '..']);
        foreach ($rawConfig as $config) {
            if (empty($config['price_table'])) {
                continue;
            }
            $priceFileName = $config['price_table'] . '.csv';
            if (in_array($priceFileName, $files)) {
                $key = $config['key'];

                $channelsPriceTable = ChannelsPriceTable::query()
                    ->where([
                        'key' => $key,
                    ])
                    ->whereNull('warehouse_id')
                    ->first();

                if (!$channelsPriceTable) {
                    $this->fail($key . '.' . $config['zone_table'] . '；渠道分区表不存在');
                }

                // 验证下分区表内容是否一致
                $priceData = ShippingChannel::readCsv($path . $priceFileName);
                if (Arr::sortRecursive($priceData) !== Arr::sortRecursive($channelsPriceTable->price_table)) {
                    $this->fail($key . '.' . $config['zone_table'] . '；渠道价格表文件内容与数据库内容不一致');
                }
            } else {
                $this->fail($key . '.' . $config['price_table'] . '；渠道价格表文件不存在与price_tables目录内');
            }
        }

        // 走到这里没有报错， 则说明测试成功
        $this->assertTrue(true);
    }
}
// @codingStandardsIgnoreEnd
