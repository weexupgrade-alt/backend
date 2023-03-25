<?php
namespace Tests\Unit\Controllers\Request\Admin\UserPanel;

use App\Http\Requests\Admin\UserPanel\ConfirmDiscountsTransferRequest;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class ConfirmDiscountsTransferRequestTest extends TestCase
{
    use WithFaker;

    /**
     * 检验此请求的参数是否符合规则
     * @test
     * @return void
     */
    public function it_request_params_is_validate_ok(): void
    {
        $data = [
            'discount_id' => $this->faker->randomNumber(2),
            'remark' => $this->faker->text(10),
            'verify_status' => 'confirm',
        ];

        $request = new ConfirmDiscountsTransferRequest($data);
        $validator = $this->app['validator']->make($data, $request->rules());
        $this->assertTrue($validator->passes());
    }

    /**
     * 检验此请求的参数是否不符合规则
     * @test
     * @return void
     */
    public function it_request_params_is_validate_not_ok() : void
    {
        $data = [
            'discount_id' => -1,
            'remark' => 456987,
            'verify_status' => 'zxc',
        ];

        $request = new ConfirmDiscountsTransferRequest($data);
        $validator = $this->app['validator']->make($data, $request->rules());
        $this->assertFalse($validator->passes());
    }
}