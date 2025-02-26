<?php

namespace Tests\Unit;

use App\ShippingChannel;
use App\ShippingNewChannel;
use Tests\TestCase;

/**
 * 渠道抽象验证单元测试
 */
class ShippingChannelAbstractionTest extends TestCase
{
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
            // 不往对象中传参数，因为这个是抽象类，不需要传参数 只需要实例化从抽象类的子类对比配置
            $channel = new $channel();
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
}
