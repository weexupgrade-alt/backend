<?php

namespace  Http\Controllers\Admin\ShippingChannelsControllerTest;

use App\ChannelsConfig;
use App\Exceptions\LogicException;
use App\ShippingChannel;
use JsonException;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class UpdateTest extends UnitTestCase
{
    /**
     * @test
     * @group test22
     */
    public function testUpdateSuccess()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.shipping-channels.update';

        $channelKey = 'FedEx_GRD_LARGE';
        $channelDatas = ShippingChannel::get($channelKey)->toArray();

        $datasUpdate = [
            'disabled'               => false,
            'weight_limit'           => 10,
            'length_limit'           => 20,
            'width_limit'            => 30,
            'height_limit'           => 40,
            'dimension_equation'     => 'H+2(W+L)',
            'dimension_limit'        => 50,
            'price'                  => 10,
            'fule_rate'              => 0.25,
            'vol_weight_parameter'   => 9000,
        ];

        foreach ($datasUpdate as $key => $dataUpdate) {
            $channelDatas[$key] = $dataUpdate;
        }
        array_push($channelDatas['enabled_parameters'], 'disabled', 'price', 'fule_rate');

        $response = $this->patchJson(route($baseUrl, $channelKey), $channelDatas);
        $response->assertStatus(200);
        $content = json_decode($response->content(), true);
        $this->assertEquals('操作成功', $content['message']);

        $response = $this->patchJson(route($baseUrl, $channelKey), $channelDatas);
        $response->assertStatus(200);

        $content = json_decode($response->content(), true);
        $this->assertEquals('操作成功', $content['message']);

        // 渠道编辑页面返回的参数是否正确
        $response = $this->get(route('admin.shipping-channels.edit', $channelKey));
        $data = json_decode($response->getContent(), true)['data']['channel_current'];

        // 有变动的字段是否更新成功
        foreach ($datasUpdate as $key => $dataUpdate) {
            $this->assertEquals($dataUpdate, $data[$key]);
        }

        $this->assertNotNull($data['enabled_parameters']);
        $this->assertNotNull($data['common_parameters']);

        // 业务中获取的渠道参数
        $channelFromBusiness = ShippingChannel::get($channelKey)->toArray();
        ShippingChannel::get($channelKey)->toArray();
        ShippingChannel::all()->toArray();

        // 所有字段返回的从参数是否正确
        foreach ($channelDatas as $key => $channelData) {
            $this->assertEquals($channelData, $data[$key]); // 渠道编辑页面

            // 不要的参数和「未启用」被过滤掉的参数
            if (
                in_array($key, [
                'common_parameters',
                'other_disabled_parameter',
                ])
            ) {
                $this->assertFalse(isset($channelFromBusiness[$key])); // 业务中获取的渠道参数
            } else {
                $this->assertEquals($channelData, $channelFromBusiness[$key]); // 业务中获取的渠道参数
            }
        }
        // 查询 channels_config 表
        $channelsConfig = \App\ChannelsConfig::query()->where('key', $channelKey)->first();
        foreach ($datasUpdate as $key => $value) {
            // 查看表是否有该字段
            if (isset($channelsConfig->$key)) {
                // 判断是否符合修改成功
                if (is_int($value) || is_float($value)) {
                    $this->assertEquals(
                        round($value, 3),
                        round($channelsConfig->$key, 3)
                    );
                } elseif (is_array($channelsConfig->$key)) {
                    // 处理数组类型
                    if (isset($value['extra_price_func'])) {
                        unset($value['extra_price_func']);
                    }
                    ksort($channelsConfig->$key);
                    ksort($value);
                    $this->assertEquals(
                        $value,
                        $channelsConfig->$key
                    );
                } else {
                    $this->assertEquals($value, $channelsConfig->$key);
                }
            }
        }
    }

    /**
     * @test
     */
    public function testEditSuccess()
    {
        $this->adminSignIn();

        $channels = \App\ShippingChannel::all()->map(fn($model) => $model->toArray());

        // 生成动态表头
        $channelKeys = $channels->pluck('key')->all();

        foreach ($channelKeys as $channelKey) {
            // 渠道编辑页面返回的参数是否正确
            $response = $this->get(route('admin.shipping-channels.edit', $channelKey));
            $channel_current = json_decode($response->getContent(), true)['data']['channel_current'];
            $channel_file = json_decode($response->getContent(), true)['data']['channel_file'];

            $this->assertNotNull($channel_current['enabled_parameters']);
            $this->assertNotNull($channel_current['common_parameters']);

            $this->assertNotNull($channel_file['enabled_parameters']);
            $this->assertNotNull($channel_file['common_parameters']);
        }
    }

    /**
     * @test
     */
    public function testUpdateValidate()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.shipping-channels.update';

        $channelKey = 'FedEx_GRD_LARGE';
        $channelDatas = ShippingChannel::get($channelKey)->toArray();
        $enabledParameters = $channelDatas['enabled_parameters'];

        $datasUpdate = [
            'name'                   => $channelDatas['name'] . 'updated',
            'chinese_name'           => $channelDatas['chinese_name'] . 'updated',
            'english_name'           => $channelDatas['english_name'] . 'updated',
            'disabled'               => false,
            'weight_limit'           => 10,
            'length_limit'           => 20,
            'width_limit'            => 30,
            'height_limit'           => 40,
            'dimension_equation'     => 'H+2(W+L)',
            'dimension_limit'        => 50,
            'price'                  => 10,
            'fule_rate'              => 0.25,
            'vol_weight_parameter'   => 9000,
        ];

        foreach ($datasUpdate as $key => $dataUpdate) {
            $channelDatas[$key] = $dataUpdate;
        }

        unset($channelDatas['enabled_parameters']);
        $response = $this->patchJson(route($baseUrl, $channelKey), $channelDatas);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('已启用的参数 字段必须填写', $content['message']);

        $channelDatas['enabled_parameters'] = 'dsfds';
        $response = $this->patchJson(route($baseUrl, $channelKey), $channelDatas);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('已启用的参数 必须是个数组', $content['message']);

        $channelDatas['enabled_parameters'] = $enabledParameters;
        unset($channelDatas['key']);
        $response = $this->patchJson(route($baseUrl, $channelKey), $channelDatas);
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertEquals('通用参数未全部提交: key', $content['message']);

        $channelDatas['key'] = $channelKey;
        unset($channelDatas['dimension_limit_unit']);
        unset($channelDatas['price_table']);
        $response = $this->patchJson(route($baseUrl, $channelKey), $channelDatas);
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertEquals('已启用参数未全部提交: dimension_limit_unit,price_table', $content['message']);
    }

    /**
     * 测试更新时未在元数据中定义的字段不会被更新
     *
     * @throws LogicException
     * @throws JsonException
     */
    public function testUpdateNotInMetaData(): void
    {
        $this->adminSignIn();
        $baseUrl = 'admin.shipping-channels.update';

        $channelKey = 'FedEx_GRD_LARGE';
        $channelData = ShippingChannel::get($channelKey)->toArray();

        // 找到元数据中不可编辑的字段
        $channelMetadata = config('shipping.channel_meta_data', []);
        $nonEditableFields = array_filter($channelMetadata, fn($field) => !$field['can_edit'] || !in_array('main', $field['scope'], true));
        // 拿第一个不可编辑的字段作为测试
        $nonEditableFieldKey = key($nonEditableFields);
        $channelData[$nonEditableFieldKey] = 'test_value';
        // 添加一个不存在于元数据中的字段
        $channelData['non_existent_field'] = 'test_value1';

        // 记录更新前 channels_config 中不可编辑字段的状态
        $beforeConfig = ChannelsConfig::query()->where('key', $channelKey)->first();
        $beforeHasField = array_key_exists($nonEditableFieldKey, $beforeConfig->getAttributes());
        $beforeValue = $beforeHasField ? $beforeConfig->getAttribute($nonEditableFieldKey) : null;

        $response = $this->patchJson(route($baseUrl, $channelKey), $channelData);
        $response->assertStatus(200);
        $content = json_decode($response->content(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertEquals('操作成功', $content['message']);

        // 确认 channels_config 表中没有该字段
        $channelsConfig = ChannelsConfig::query()->where('key', $channelKey)->first();
        $this->assertArrayNotHasKey('non_existent_field', $channelsConfig->getAttributes());
        // 确认不可编辑的字段没有被更新：如果原先存在，则值保持不变；如果原先不存在，则仍不存在
        if ($beforeHasField) {
            $this->assertEquals($beforeValue, $channelsConfig->getAttribute($nonEditableFieldKey));
        } else {
            $this->assertArrayNotHasKey($nonEditableFieldKey, $channelsConfig->getAttributes());
        }
    }
}
// @codingStandardsIgnoreEnd
