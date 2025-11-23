<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\Commodity;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class CommoditiesControllerTest extends FeatureTestCase
{
    /**
     * test client 端创建商品 输入英文名称 写入中文字不允许通过
     * @group CommoditiesControllerStore
     */
    public function testStoreRequest()
    {
        $response = $this->signIn($this->user)->PostJson(route('home.commodities.store', [
            'SKU'                => $this->faker()->randomNumber(5, true),
            'barCode'            => $this->faker()->randomNumber(5, true),
            'declareEnglishName' => "不允许中文",
        ]));
        $response->assertJsonPath('message', '英文申报名称只允许字母、数字、特定符号');
    }

    /**
     * test client 端修改商品 输入英文名称 写入中文字不允许通过
     * @group CommoditiesControllerStore
     */
    public function testUpdateRequest()
    {
        $commodity = factory(Commodity::class)->create();
        $response = $this->signIn($this->user)->putJson(route('home.commodities.update', [
            'commodity'          => $commodity->id,
            'SKU'                => $this->faker()->randomNumber(5, true),
            'barCode'            => $this->faker()->randomNumber(5, true),
            'declareEnglishName' => "不允许中文",
        ]));

        // 断言返回的 JSON 提示信息
        $response->assertJsonPath('message', '英文申报名称只允许字母、数字、特定符号');
    }
}
// @codingStandardsIgnoreEnd
