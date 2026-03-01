<?php

namespace Http\Controllers\Admin;

use Tests\FeatureTestCase;

class ShippingChannelsControllerTest extends FeatureTestCase
{
    /**
     * 测试获取渠道元数据
     */
    public function testMetadataSuccess(): void
    {
        $this->adminSignIn();

        $response = $this->get(route('admin.shipping-channels.metadata'));
        $response->assertStatus(200);

        $payload = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($payload);
        $this->assertArrayHasKey('data', $payload);

        $expected = config('shipping.channel_meta_data');
        $this->assertIsArray($expected);

        // 抽样校验一个已知字段的结构
        $sampleKey = 'disabled';
        $this->assertArrayHasKey($sampleKey, $payload['data']);
        $field = $payload['data'][$sampleKey];
        $this->assertIsArray($field);
        foreach (['type', 'can_edit', 'scope', 'describe_chinese', 'describe_english', 'describe'] as $k) {
            $this->assertArrayHasKey($k, $field, "missing key {$k} in metadata field {$sampleKey}");
        }
    }
}
