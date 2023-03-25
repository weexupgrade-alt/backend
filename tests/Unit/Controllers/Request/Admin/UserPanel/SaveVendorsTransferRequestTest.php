<?php

namespace Tests\Unit\Controllers\Request\Admin\UserPanel;

use App\Http\Requests\Admin\UserPanel\SaveVendorsTransferRequest;
use Tests\TestCase;

class SaveVendorsTransferRequestTest extends TestCase
{
    /**
     * 检验此请求的参数是否符合规则
     * @test
     * @return void
     */
    public function test_it_request_params_is_validate_ok() : void
    {
        $data = [
            'name' => 'test',
            'config' => [
                'test' => 'test',
            ],
            'warehouse_id' => 0,
            'mode' => 'shipping',
        ];

        $request = new SaveVendorsTransferRequest($data);
        $validator = $this->app['validator']->make($data, $request->rules());
        $this->assertTrue($validator->passes());
    }

    /**
     * 检验此请求的参数是否不符合规则
     * @test
     * @return void
     */
    public function test_it_request_params_is_validate_not_ok() : void
    {
        $data = [
            'name' => '',
            'config' => '',
            'warehouse_id' => -1,
            'mode' => 'zxc',
        ];

        $request = new SaveVendorsTransferRequest($data);
        $validator = $this->app['validator']->make($data, $request->rules());
        $this->assertFalse($validator->passes());
    }
}
