<?php

namespace ShippingChannelsControllerTest;

use JsonException;
use Tests\Unit\UnitTestCase;

class MetadataTest extends UnitTestCase
{
    /**
     * 测试获取渠道元数据
     * @throws JsonException
     */
    public function testMetadata(): void
    {
        $this->adminSignIn();

        $response = $this->get(route('admin.shipping-channels.metadata'));
        $response->assertStatus(200);

        $payload = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($payload);
        $this->assertArrayHasKey('data', $payload);

        $expected = config('shipping.channel_meta_data');
        $this->assertIsArray($expected);

        // 断言返回的元数据键集合一致（顺序不强制）
        $this->assertEqualsCanonicalizing(array_keys($expected), array_keys($payload['data']));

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
