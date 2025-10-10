<?php

namespace Ones\Release\Shipping;

use App\Models\ChannelsRemoteExtraTable;
use App\ShippingChannel;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Tests\Unit\UnitTestCase;
use Illuminate\Support\Facades\File;

// @codingStandardsIgnoreStart
class MonitorShippingPropertyCommandTest extends UnitTestCase
{
    public function testMonitorRemoteExtra()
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

    public function testMonitorLocalExtra2()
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
