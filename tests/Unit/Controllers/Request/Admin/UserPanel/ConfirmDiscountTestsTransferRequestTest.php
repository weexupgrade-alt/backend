<?php

namespace Tests\Unit\Controllers\Request\Admin\UserPanel;

use App\Http\Requests\Admin\UserPanel\ConfirmDiscountTestsTransferRequest;
use Tests\TestCase;

class ConfirmDiscountTestsTransferRequestTest extends TestCase
{

    /**
     * 检验此请求的参数是否符合规则
     * @test
     * @return void
     */
    public function it_request_params_is_validate_ok() : void
    {
        $data = [
            'discount_test_id' => 1,
            'remark' => '123',
            'verify_status' => 'confirm',
        ];

        $request = new ConfirmDiscountTestsTransferRequest($data);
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
            'discount_test_id' => -1,
            'remark' => 456987,
            'verify_status' => 'zxc',
        ];

        $request = new ConfirmDiscountTestsTransferRequest($data);
        $validator = $this->app['validator']->make($data, $request->rules());
        $this->assertFalse($validator->passes());
    }

}
