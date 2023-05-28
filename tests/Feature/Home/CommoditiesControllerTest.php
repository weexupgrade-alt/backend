<?php

namespace Tests\Http\Controllers\Home;

use App\Http\Controllers\Home\CommoditiesController;
use App\User;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Hash;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;
use Tests\FeatureTestCase;

/**
 *
 */
class CommoditiesControllerTest extends FeatureTestCase
{
    use WithFaker;

    /**
     * @test
     * @group feature/unit-demo
     * 商品创建保存成功
     * @return void
     */
    public function it_success_commodities_Store()
    {
        $params = [
            //"id"=>$this->faker->numerify('##'),
            "SKU" => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/'),
            'declareEnglishName' => $this->faker->realText(20),
            'declareChineseName' => $this->faker->realText(20),
            'declareValue' => $this->faker->numerify('##'),
            'weight' => $this->faker->numerify('##'),
            'length' => $this->faker->numerify('##'),
            'height' => $this->faker->numerify('###'),
            'width' => $this->faker->numerify('####'),
            'category_id' => $this->faker->numerify('##'),
        ];
        $response = $this->hostUserLoginBefore()->postJson("home/commodities", $params);
        $response->assertStatus(200)->assertJson(['code' => 200]);
    }

    /**
     * @test
     * @group feature/unit-demo
     * SKU编码规则 商品创建失败
     * @return void
     */
    public function it_fail_sku_error_commodities_Store()
    {
        $skuRules = [
            $this->faker->realText(),                             //文本200长度
        ];
        foreach ($skuRules as $skuVal) {
            $params = [
                "id" => $this->faker->numerify('##'),
                "SKU" => $skuVal,
                'declareEnglishName' => $this->faker->realText(20),
                'declareChineseName' => $this->faker->realText(20),
                'declareValue' => $this->faker->randomNumber(),
                'weight' => $this->faker->numerify('##'),
                'length' => $this->faker->numerify('##'),
                'height' => $this->faker->numerify('###'),
                'width' => $this->faker->numerify('####'),
                'category_id' => $this->faker->numerify('##'),
            ];
            $response = $this->hostUserLoginBefore()->postJson("home/commodities", $params);
            $response->assertStatus(400)->assertJson(['code' => 400]);
        }
    }
}
