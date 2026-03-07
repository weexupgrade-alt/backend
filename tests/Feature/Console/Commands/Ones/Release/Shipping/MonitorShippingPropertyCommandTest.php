<?php

namespace Tests\Feature\Console\Commands\Ones\Release\Shipping;

use App\ChannelsConfig;
use App\Console\Commands\Manuals\Shipping\MonitorShippingPropertyCommand;
use App\Models\ChannelsBlockArea;
use App\Models\ChannelsPriceTable;
use App\Models\ChannelsRemoteExtraTable;
use App\Models\ChannelsZoneTable;
use App\Models\WarehouseShippingChannel;
use App\ShippingChannel;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Tests\FeatureTestCase;
use Illuminate\Support\Facades\File;

// @codingStandardsIgnoreStart
class MonitorShippingPropertyCommandTest extends FeatureTestCase
{
    public function testHandleWhenMonitorRemoteExtra()
    {
        // 测试监控偏远地区附加表的表现情况
        $channels = [
            'ZIPTO_EXP',
            'ZIPTO_EXP_PLUS',
        ];

        $dates = [
            // 模拟1月1日，应该返回 osm_zone_250101000000-25030719595
            ["2025-01-01", "osm_zone_250101000000-250307195959"],
            // 模拟 2025-03-07 19:59:59，应该返回 osm_zone_250101000000-25030719595
            ['2025-03-07 19:59:59', 'osm_zone_250101000000-250307195959'],
        ];

        foreach ($channels as $channelKey) {
            $channel = ShippingChannel::get($channelKey);
            foreach ($dates as $date) {
                // 使用监控脚本更新当前时间线数据
                $this->artisan('manuals:shipping:monitor-shipping-property');

                // 先拿取当前数据
                $nowRemoteExtraZoneTableName = $channel->getRemoteExtraZoneTableName();
                $nowSqlData = ChannelsRemoteExtraTable::query()
                    ->where('key', $channelKey)
                    ->whereNull('warehouse_id')
                    ->first();
                $nowFileData = ShippingChannel::readCsv(
                    config_path() . '/shipping/zone_tables/remote_extra/' . $nowRemoteExtraZoneTableName . '.csv'
                );

                // 设置模拟的当前时间
                Carbon::setTestNow(Carbon::parse($date[0]));

                // 不同的时间线，运行监控脚本，查看数据是否会更改
                $this->assertEquals($date[1], $channel->getRemoteExtraZoneTableName());
                // 拿取这个时间线的数据，挑选出来的时间线数据必定不相同。
                $timeRemoteExtraZoneTableName = $channel->getRemoteExtraZoneTableName();
                $timeFileData = ShippingChannel::readCsv(
                    config_path() . '/shipping/zone_tables/remote_extra/' . $timeRemoteExtraZoneTableName . '.csv'
                );
                if (Arr::sortRecursive($timeFileData) === Arr::sortRecursive($nowFileData)) {
                    $this->fail($channelKey . '；两条时间线偏远地区附加表数据相同，测试时间线:' . $date[0]);
                }
                if (Arr::sortRecursive($timeFileData) === Arr::sortRecursive($nowSqlData->remote_extra)) {
                    $this->fail($channelKey . '；两条时间线偏远地区附加表数据相同，测试时间线:' . $date[0]);
                }

                // 使用监控脚本
                $this->artisan('manuals:shipping:monitor-shipping-property');

                $nowSqlData->refresh();
                if (Arr::sortRecursive($timeFileData) !== Arr::sortRecursive($nowSqlData->remote_extra)) {
                    $this->fail($channelKey . '；两条时间线偏远地区附加表数据更新后仍然不相同，测试时间线:' . $date[0]);
                }

                // 清除模拟时间
                Carbon::setTestNow();
            }
        }
    }

    public function testHandleWhenCheckZoneTableData()
    {
        //WarehouseShippingChannel 表还原 清空
        WarehouseShippingChannel::query()->delete();

        $shippingConfigs = ChannelsConfig::query()
            ->where('disabled', false)
            ->get();
        $path = config_path() . '/shipping/zone_tables/';
        $files = array_diff(scandir($path), ['.', '..']);

        foreach ($shippingConfigs as $config) {
            foreach ($files as $filename) {
                if (preg_match("/^{$config['zone_table']}(\d*)\.csv$/i", $filename, $matches)) {
                    $field = [
                        'key' => $config['key'],
                        'warehouse_id' => $matches[1] === '' ? null : $matches[1],
                        'filename' => $filename,
                    ];
                    // 找到数据库对应字段，给删除掉数据，查看检查结果
                    $zoneSqlData = ChannelsZoneTable::query()
                        ->where('key', $field['key']);
                    if ($field['warehouse_id'] === null) {
                        $zoneSqlData = $zoneSqlData->whereNull('warehouse_id');
                    } else {
                        $zoneSqlData = $zoneSqlData->where('warehouse_id', $field['warehouse_id']);
                    }
                    $zoneSqlData = $zoneSqlData->first();
                    $zoneSqlData->delete();
                    $result = MonitorShippingPropertyCommand::checkZoneTableData($shippingConfigs);
                    $this->assertEquals('error', $result[0]['status']);
                    $this->assertEquals("{$field['key']} 渠道；仓库：{$field['warehouse_id']}；设置的有分区表属性 {$config->zone_table}，但是没有在数据库内找到对应数据，请检查", $result[0]['msg']);

                    // 回复数据
                    $zoneSqlData->deleted_at = null;
                    $zoneSqlData->save();
                }
            }
        }
    }

    public function testHandleWhenCheckPriceTableData()
    {
        // 临时目录和原目录
        $tempDir = config_path('shipping/test_price_tmp');
        $priceDir = config_path('shipping/price_tables');
        // 为了方便测试，将一些文件可以临时挪到临时目录中，方便测试
        File::makeDirectory($tempDir, 0755, true, true);

        $shippingConfigs = ChannelsConfig::query()
            ->where('disabled', false)
            ->get();
        foreach ($shippingConfigs as $config) {
            if (!isset($config->price_table)) {
                continue;
            }
            $priceFileName = $config->price_table . '.csv';
            try {
                File::move("{$priceDir}/{$priceFileName}", "{$tempDir}/{$priceFileName}");
                // 挪出去之后，进行一个检测，看下是否能够查出来错误
                $result = MonitorShippingPropertyCommand::checkPriceTableData($shippingConfigs->toArray());
                $this->assertEquals('error', $result[0]['status']);
                $this->assertEquals("{$config->key} 渠道设置的有价格表属性 {$config->price_table}，但是没有在系统内找到对应文件，请检查", $result[0]['msg']);


                // 在文件放进来之前，写一个假的文件进来，看看是否能够检测出错误
                file_put_contents("{$priceDir}/{$priceFileName}", implode(PHP_EOL, [
                    'weight,zonea,zoneb,price',
                    '1,1,1,1'
                ]));
                $result = MonitorShippingPropertyCommand::checkPriceTableData($shippingConfigs->toArray());
                $result = collect($result)->map(function ($item) {
                    $item['log'] = '';
                    return $item;
                })->toArray();
                $this->assertEquals('error', $result[0]['status']);
                $this->assertEquals("{$config->key} 渠道价格表数据有变动，文件和数据库内数据不一致，请进行检查", $result[0]['msg']);

                File::delete("{$priceDir}/{$priceFileName}");
                File::move("{$tempDir}/{$priceFileName}", "{$priceDir}/{$priceFileName}");

                // 文件回归之后，测试下如果数据库对应数据不存在，看下是否会正常报错
                $channelPriceTable = ChannelsPriceTable::query()->where('key', $config->key)->whereNull('warehouse_id')->first();
                $channelPriceTable->delete();
                $channelPriceTable->save();

                $result = MonitorShippingPropertyCommand::checkPriceTableData($shippingConfigs->toArray());
                $this->assertEquals('error', $result[0]['status']);
                $this->assertEquals("{$config->key} 渠道设置的有价格表属性 {$config->price_table}，但是没有在数据库内找到对应数据，请检查", $result[0]['msg']);
                $channelPriceTable->deleted_at = null;
                $channelPriceTable->save();
            } catch (\Throwable $e) {
                File::move("{$tempDir}/{$priceFileName}", "{$priceDir}/{$priceFileName}");
            }
        }
        File::deleteDirectory($tempDir);
    }

    public function testHandleWhenCheckBlockAreaDataWhenTableMissingInConfig()
    {
        $originBlockArea = config('shipping.block_area');
        Config::set('shipping.block_area', []);

        try {
            $result = MonitorShippingPropertyCommand::checkBlockAreaData([
                ['key' => 'BLOCK_AREA_A', 'block_area_table' => 'table_missing'],
                ['key' => 'BLOCK_AREA_B', 'block_area_table' => 'table_missing'],
            ]);

            $this->assertCount(1, $result);
            $this->assertEquals('error', $result[0]['status']);
            $this->assertEquals('BLOCK_AREA_A,BLOCK_AREA_B 渠道；不发货地区表 table_missing 未在配置文件中找到', $result[0]['msg']);
        } finally {
            Config::set('shipping.block_area', $originBlockArea);
        }
    }

    public function testHandleWhenCheckBlockAreaDataWhenTableMissingInDatabase()
    {
        $originBlockArea = config('shipping.block_area');
        $tableName = 'block_area_table_missing_db';
        Config::set('shipping.block_area', [
            $tableName => ['10001'],
        ]);

        try {
            $result = MonitorShippingPropertyCommand::checkBlockAreaData([
                ['key' => 'BLOCK_AREA_DB', 'block_area_table' => $tableName],
            ]);

            $this->assertCount(1, $result);
            $this->assertEquals('error', $result[0]['status']);
            $this->assertEquals('BLOCK_AREA_DB 渠道；不发货地区表 ' . $tableName . ' 未写入数据库，请检查', $result[0]['msg']);
        } finally {
            Config::set('shipping.block_area', $originBlockArea);
        }
    }

    public function testHandleWhenCheckBlockAreaDataWhenDataMismatch()
    {
        $originBlockArea = config('shipping.block_area');
        $tableName = 'block_area_table_mismatch';
        Config::set('shipping.block_area', [
            $tableName => ['10001'],
        ]);
        ChannelsBlockArea::query()->create([
            'key' => $tableName,
            'block_area' => ['99999'],
        ]);

        try {
            $result = MonitorShippingPropertyCommand::checkBlockAreaData([
                ['key' => 'BLOCK_AREA_DIFF', 'block_area_table' => $tableName],
            ]);

            $this->assertCount(1, $result);
            $this->assertEquals('error', $result[0]['status']);
            $this->assertEquals('BLOCK_AREA_DIFF 渠道；不发货地区表 ' . $tableName . '，文件和数据库内数据不一致，请进行检查', $result[0]['msg']);
        } finally {
            Config::set('shipping.block_area', $originBlockArea);
        }
    }

    public function testHandleWhenSyncRemoteExtraWhenNewFileArrives()
    {
        $channelKey = 'ZIPTO_EXP_PLUS';
        $channel = ShippingChannel::get($channelKey);

        // 先拿取当前数据
        $nowRemoteExtraZoneTableName = $channel->getRemoteExtraZoneTableName();
        $nowSqlData = ChannelsRemoteExtraTable::query()
            ->where('key', $channelKey)
            ->whereNull('warehouse_id')
            ->first();
        $nowFileData = ShippingChannel::readCsv(
            config_path() . '/shipping/zone_tables/remote_extra/' . $nowRemoteExtraZoneTableName . '.csv'
        );

        // region 移动偏远地区邮编文件
        // 临时目录和原目录
        $tempDir = config_path('shipping/zone_tables/remote_extra_tmp');
        $originalDir = config_path('shipping/zone_tables/remote_extra');

        // 创建临时目录
        File::makeDirectory($tempDir, 0755, true, true);

        $files = File::allFiles(config_path('shipping/zone_tables/remote_extra'));

        // 过滤出以 "osm_zone_" 为前缀的文件
        $osmZoneFiles = collect($files)->filter(function ($file) {
            return strpos($file->getFilename(), 'osm_zone_') === 0;
        })->map(function ($file) {
            return $file->getFilename();
        })->all();

        // 移动文件到临时目录
        foreach ($osmZoneFiles as $osmZoneFile) {
            File::move("{$originalDir}/{$osmZoneFile}", "{$tempDir}/{$osmZoneFile}");
        }
        // endregion

        // 这个时候新进来了一个区间性质的csv，
        $fileName = 'osm_zone_201010000000-201111195959';
        $path = config_path() . '/shipping/zone_tables/remote_extra/' . $fileName . '.csv';
        try {
            file_put_contents($path, 'a,b' . PHP_EOL . '1,2' . PHP_EOL);

            $remoteZoneTableName = $channel->getRemoteExtraZoneTableName();
            $this->assertEquals($fileName, $remoteZoneTableName);

            // 现在文件获取到的最新的数据 肯定和数据库不同
            $timeFileData = ShippingChannel::readCsv(
                config_path() . '/shipping/zone_tables/remote_extra/' . $remoteZoneTableName . '.csv'
            );
            if (Arr::sortRecursive($timeFileData) === Arr::sortRecursive($nowFileData)) {
                throw new \Exception($channelKey . '；新文件数据与旧文件数据相同');
            }
            if (Arr::sortRecursive($timeFileData) === Arr::sortRecursive($nowSqlData->remote_extra)) {
                throw new \Exception($channelKey . '；新文件数据与数据库数据相同');
            }

            // 现在有了新的阶段性文件进来了，那么运行监控脚本，看下新的数据是否能吸入到数据库内
            $this->artisan('manuals:shipping:monitor-shipping-property');
            if (Arr::sortRecursive($timeFileData) !== Arr::sortRecursive($nowSqlData->remote_extra)) {
                throw new \Exception($channelKey . '；执行完监控脚本后，新文件数据与数据库数据不同，执行失败');
            }

            // 恢复文件到原目录
            foreach ($osmZoneFiles as $osmZoneFile) {
                File::move("{$tempDir}/{$osmZoneFile}", "{$originalDir}/{$osmZoneFile}");
            }
            File::delete($path);
        } catch (\Throwable $e) {
            // 恢复文件到原目录
            foreach ($osmZoneFiles as $osmZoneFile) {
                File::move("{$tempDir}/{$osmZoneFile}", "{$originalDir}/{$osmZoneFile}");
            }
            File::delete($path);
        }

        // 删除临时目录
        File::deleteDirectory($tempDir);
    }
}
// @codingStandardsIgnoreEnd
