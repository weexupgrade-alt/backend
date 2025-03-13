<?php

namespace Tests\Unit;

use App\ChannelsConfig;
use App\Exceptions\LogicException;
use App\Services\FeatureFilter\Config;
use App\ShippingChannel;
use App\ShippingNewChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 渠道抽象验证单元测试
 */
class ShippingChannelAbstractionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return void
     * @throws \ReflectionException
     * 通过抽象类子类对比配置
     * 从三个角度对比
     * 1. 成员属性类
     * 2. is 开头的 bool 类型方法
     * 3. get 开头的方法
     */
    public function testIndex()
    {
        // 获取配置
        $methods = [];
        $list = config('shipping.channels');//获取配置

        foreach ($list as $channelKey => $config) {
            // 只检查个别配置 v1.0.0
            if (
                !in_array($channelKey, ['FedEx_GRD', 'FedEx_GRD_LARGE', 'POST_CAD','UPS_2_DAY_AIR',
                'UPS_CAD_GRD','UPS_GRD','UPS_Mail_Innovations_Return','ZIPTO_EXP'])
            ) {
                continue;
            }
            // USPS_FC_PACKAGE 转这种 UspsFcPackageChannel 格式
            $parts = explode('_', $channelKey);
            $parts = array_map(function ($word) {
                return ucfirst(strtolower($word));
            }, $parts);
            $parts = array_map(function ($word) {
                return str_replace('-', '', $word);
            }, $parts);
            $channel = implode('', $parts) . 'Channel';
            $channel = 'App\Services\ShippingNewChannels\\' . $channel;
            // 实例化对象
            $channel = new $channel((new ShippingNewChannel())->get($channelKey)->toArray());
            // 断言$channel 是否有 $config 作为子类
            $this->assertInstanceOf(ShippingNewChannel::class, $channel);

            // 1. 遍历配置中属性
            $keysToCheck = ['name', 'zone_table','tracking_url', 'price_table', 'chinese_name', 'english_name', 'api'];

            foreach ($config as $keyCheck => $valueCheck) {
                // 只对指定的 key 进行断言
                if (!in_array($keyCheck, $keysToCheck)) {
                    continue;
                }
                // 断言对象中存在属性
                $this->assertObjectHasProperty($keyCheck, $channel);

                // 通过反射获取受保护/私有属性的值
                $reflection = new \ReflectionClass($channel);
                $property = $reflection->getProperty($keyCheck);
                $property->setAccessible(true);
                $actual = $property->getValue($channel);

                // 断言属性值是否和配置值一致
                $this->assertEquals($valueCheck, $actual);
            }

            // 移除成员属性
            $config = array_diff_key($config, array_flip($keysToCheck));
            // 2. 对比 bool 属性的字段
            foreach ($config as $configKey => $configValue) {
                // 如果字段是 bool 属性
                if (is_bool($configValue) || $configValue == 'true' || $configValue == 'false') {
                    // outbound_channel 转 isOutboundChannel
                    $method = 'is' . str_replace(' ', '', ucwords(str_replace('_', ' ', $configKey)));
                    // 断言方法存在
                    $methods[] = $configKey;
                    $this->assertTrue(method_exists($channel, $method));
                    $this->assertEquals($configValue, $channel->$method());
                }
            }

            $config = array_diff_key($config, array_flip($methods));// 移除 bool 类型的参数
            // 3. get 方法类型的字段对比
            foreach ($config as $funcKey => $funcValue) {
                $method = 'get' . str_replace(' ', '', ucwords(str_replace('_', ' ', $funcKey)));
                $this->assertTrue(method_exists($channel, $method));
                $funcArr[] = 'getProvinceExtraPrice'; // 处理业务的方法 所以不对比配置
                if (in_array($method, $funcArr)) {
                    continue;
                }
                if ($method == 'getRemoteExtraPrice') {
                    // 方法名被占用 修改方法名
                    $method = 'getRemoteExtraPriceValue';
                } elseif ($method == 'getApiParams') {
                    // extra_price_func 已经迁移出来了所以不对比这个extra_price_func值
                    unset($funcValue['extra_price_func']);
                } elseif ($method == 'getResidentialExtraPrice') {
                    // 这个可能会抛异常，所以 $funcValue 有值才对比，否则跳过
                    if ($funcValue) {
                        $this->assertEquals($funcValue, $channel->$method());
                    }
                    continue;
                }
//                var_dump('======================================');
//                var_dump($channelKey,$method ,$channel->$method(),$funcValue,$config,$funcKey);
                $this->assertEquals($funcValue, $channel->$method());
            }
        }
    }

    /**
     * 检查数据库的渠道配置是否和配置文件一致
     * @group db-channels
     * 1. 从数据库中获取渠道配置
     * 2. 从配置文件中获取渠道配置
     * 3. 对比数据库和配置文件的渠道配置
     * 4. 断言数据库和配置文件的渠道配置一致
     */
    public function testChannelsConfigDoShippingChannel()
    {
        $list = config('shipping.channels');
        $dbChannel = ChannelsConfig::query()->get();
        $dbChannel = $dbChannel->keyBy('key')->toArray();
        foreach ($list as $channelKey => $channel) {
            // 判断是否查到了
            $dbConfig = $dbChannel[$channelKey] ?? [];
            $this->assertNotEmpty($dbConfig);
            foreach ($channel as $key => $value) {
                // 判断数据库是否有这个字段
                if (array_key_exists($key, $dbConfig)) {
                    // 判断是否是 int类型 或者是 float类型
                    if (is_int($value) || is_float($value)) {
                        $this->assertEquals(
                            round($value, 3),
                            round($dbConfig[$key], 3)
                        );
                    } elseif (is_array($dbConfig[$key])) {
                        // 处理数组类型
                        if (isset($value['extra_price_func'])) {
                            unset($value['extra_price_func']);
                        }
                        ksort($dbConfig[$key]);
                        ksort($value);
                        $this->assertEquals(
                            $value,
                            $dbConfig[$key]
                        );
                    } else {
                        $this->assertEquals($value, $dbConfig[$key]);
                    }
                }
            }
        }
    }

    /**
     * @return void
     * 对比新渠道 get() 方法 和 旧渠道父类 get() 方法
     * @throws LogicException
     */
    public function testOldGetDoNewGet()
    {
        $oldChannels = new ShippingChannel();
        $newChannels = new ShippingNewChannel();
        // 取出所有 key  只检查个别配置 v1.0.0
        $keys = ['FedEx_GRD', 'FedEx_GRD_LARGE', 'POST_CAD','UPS_2_DAY_AIR',
                 'UPS_CAD_GRD','UPS_GRD','UPS_Mail_Innovations_Return','ZIPTO_EXP'];
        foreach ($keys as $key) {
            // 获取get()方法 返回值
            try {
                $old = $oldChannels->get($key)->toArray();
                $new = $newChannels->get($key)->toArray();
            } catch (LogicException $e) {
                throw new LogicException($e->getMessage());
            }
            foreach ($old as $channelsOldKey => $channelsOldValue) {
                // 判断数据库是否有这个字段
                if (array_key_exists($channelsOldKey, $new)) {
                    // 判断是否是 int类型 或者是 float类型
                    if (is_int($channelsOldValue) || is_float($channelsOldValue)) {
                        $this->assertEquals(
                            round($channelsOldValue, 3),
                            round($new[$channelsOldKey], 3)
                        );
                    } elseif (is_array($new[$channelsOldKey])) {// 处理数组的情况
                        if (isset($channelsOldValue['extra_price_func'])) {
                            unset($channelsOldValue['extra_price_func']);
                        }
                        ksort($new[$channelsOldKey]);
                        ksort($channelsOldValue);
                        // 如果是有效的 JSON 字符串
                        $this->assertEquals(
                            $channelsOldValue,
                            $new[$channelsOldKey]
                        );
                    } else {
                        $this->assertEquals($channelsOldValue, $new[$channelsOldKey]);
                    }
                } else {
                    var_dump($channelsOldValue);
                    throw new LogicException("渠道：{$key} 缺少字段：{$channelsOldKey}");
                }
            }
        }
    }

    public function testGetAttribute()
    {
        $ss = \App\ShippingChannel::get('ZIPTO_EXP');
        dd($ss->getAttribute('zone'));
    }
}
