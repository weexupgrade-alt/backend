<?php

namespace Tests\Commands\Ones\Release\Shipping;

use App\ChannelsConfig;
use App\Commodity;
use App\Models\ChannelsPriceTable;
use App\Models\ChannelsRemoteAreaTable;
use App\Models\ChannelsRemoteExtraTable;
use App\Models\ChannelsZoneTable;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\ShippingChannel;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use League\Csv\Reader;
use Tests\old\TestCase;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class InitShippingRemoteExtraTableTest extends UnitTestCase
{
    public function testHandle()
    {
        // 拿取所有渠道配置
        $rawConfig = ChannelsConfig::query()->get();
        $rawConfig = $rawConfig->keyBy('key')->toArray();
        // 验证下偏远地区邮编表写入是否成功
        $priceCount = collect($rawConfig)->pluck('remote_extra_table')->filter()->count();
        // 查看一下总共多少偏远地区邮编表写入到了数据库内
        $channelPriceCount = ChannelsRemoteExtraTable::query()->count();
        if ($channelPriceCount == 0) {
            $this->fail('偏远地区邮编表写入到数据库数量不一致，应该写入的数量为：' . $priceCount . '，实际写入的数量为：' . $channelPriceCount);
        }

        // 检查一下写入的内容
        $path = config_path() . '/shipping/zone_tables/remote_extra/';
        $files = array_diff(scandir($path), ['.', '..']);
        foreach ($rawConfig as $config) {
            if (empty($config['remote_extra_table'])) {
                continue;
            }
            $key = $config['key'];
            $channel = ShippingChannel::get($key);
            $priceFileName = $channel->getRemoteExtraZoneTableName() . '.csv';
            if (in_array($priceFileName, $files)) {

                $channelsPriceTable = ChannelsRemoteExtraTable::query()
                    ->where([
                        'key' => $key,
                    ])
                    ->whereNull('warehouse_id')
                    ->first();

                if (!$channelsPriceTable) {
                    $this->fail($key . '.' . $config['remote_extra_table'] . '；偏远地区邮编表不存在');
                }

                // 验证下分区表内容是否一致
                $priceData = ShippingChannel::readCsv($path . $priceFileName);
                if (Arr::sortRecursive($priceData) !== Arr::sortRecursive($channelsPriceTable->remote_extra)) {
                    $this->fail($key . '.' . $config['remote_extra_table'] . '；偏远地区邮编表文件内容与数据库内容不一致');
                }
            } else {
                $this->fail($key . '.' . $config['remote_extra_table'] . '；偏远地区邮编表文件不存在与remote_extra目录内');
            }
        }

        // 走到这里没有报错， 则说明测试成功
        $this->assertTrue(true);
    }

    public function testChannelsRemoteExtraTable()
    {
        $channels = ShippingChannel::all();
        foreach ($channels as $channel) {
            if (!empty($channel->getAttribute('remote_extra_table'))) {
                // 拿出来偏远地区邮编表看下, 用户面板默认是从文件中来读取的
                $this->assertTrue(ChannelsRemoteExtraTable::$isUserPanelGetDataForFile);
                $remoteExtraZone = $channel->getRemoteExtraZoneTableJson();

                // 接下来从数据库中读取，来进行对比
                ChannelsRemoteExtraTable::$isUserPanelGetDataForFile = false;
                $this->assertFalse(ChannelsRemoteExtraTable::$isUserPanelGetDataForFile);
                $remoteExtraZoneForSql = $channel->getRemoteExtraZoneTableJson();

                // 进行两个 csv 的对比
                $comparator = function (Reader $csv1, Reader $csv2) {
                    $arr1 = iterator_to_array($csv1);
                    $arr2 = iterator_to_array($csv2);

                    // 先比较行数
                    if (count($arr1) !== count($arr2)) {
                        return false;
                    }

                    // 获取列名映射关系
                    $header1 = $csv1->getHeader();

                    // 逐行比较
                    foreach ($arr1 as $i => $row1) {
                        $row2 = $arr2[$i];
                        foreach ($header1 as $col) {
                            if ($row1[$col] !== $row2[$col]) {
                                return false;
                            }
                        }
                    }
                    return true;
                };
                $result = $comparator(Reader::createFromString($remoteExtraZone), Reader::createFromString($remoteExtraZoneForSql));
                if (!$result) {
                    $this->fail('从数据库中拿取到的偏远地区邮编表和从文件中拿到的内容不一致，key：' . $channel->key . '；remote_extra_table：' . $channel->getAttribute('remote_extra_table') . '；');
                }

                ChannelsRemoteExtraTable::$isUserPanelGetDataForFile = true;
            }
        }
    }
}
// @codingStandardsIgnoreEnd
