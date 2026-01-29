<?php

namespace App\Console\Commands\Ones\Release\Shipping;

use App\ChannelsConfig;
use App\Exceptions\LogicException;
use App\Models\ChannelsPriceTable;
use App\Models\ChannelsBlockArea;
use App\Models\ChannelsRemoteExtraTable;
use App\Models\ChannelsZoneTable;
use App\ShippingChannel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

// @codingStandardsIgnoreStart
class InitShippingRemoteExtraTable extends Command
{
    protected $signature = 'one:release:shipping:init-shipping-remote-extra-table {--type=check}';

    protected $description = '初始化偏远地区附加费表存入数据库';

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
        // 开始检查
        $channels = collect($rawConfig)->toArray();
        $path = config_path() . '/shipping/zone_tables/remote_extra/';
        $file = array_diff(scandir($path), ['.', '..']);
        foreach ($channels as $channel) {
            if (empty($channel['remote_extra_table'])) {
                continue;
            }
            $channelKey = $channel['key'];
            $channel = ShippingChannel::get($channelKey);
            $priceTable = $channel->getRemoteExtraZoneTableName();
            if (!in_array($priceTable . '.csv', $file)) {
                throw new LogicException($priceTable . '偏远地区附加费表在系统文件内不存在');
            }
        }

        return 1;
    }

    public function createTable($rawConfig): int
    {
        // 开始将价格表写入到数据库内
        $path = config_path() . '/shipping/zone_tables/remote_extra/';
        foreach ($rawConfig as $config) {
            if (empty($config['remote_extra_table'])) {
                continue;
            }
            $key = $config['key'];
            $channel = ShippingChannel::get($key);
            $priceTableFileName = $channel->getRemoteExtraZoneTableName() . '.csv';

            $warehouse_id = null;
            // 如果存在则跳过
            if (
                ChannelsRemoteExtraTable::query()
                    ->where([
                        'key' => $key,
                    ])
                    ->whereNull('warehouse_id')
                    ->exists()
            ) {
                continue;
            }
            // 开始插入数据
            $priceTableModel = new ChannelsRemoteExtraTable([
                'key' => $key,
                'warehouse_id' => $warehouse_id,
                'remote_extra' => ShippingChannel::readCsv($path . $priceTableFileName),
            ]);
            $priceTableModel->save();
        }

        // 将偏远地区表写入数据库内
        $blockAreaConfig = config('shipping.block_area') ?? [];
        $remoteArea = new ChannelsBlockArea([
            'key' => 'default',
            'block_area' => $blockAreaConfig['default'] ?? []
        ]);
        $remoteArea->save();
        $remoteArea = new ChannelsBlockArea([
            'key' => 'ups_cad_ground',
            'block_area' => []
        ]);
        $remoteArea->save();
        return 1;
    }
}
// @codingStandardsIgnoreEnd
