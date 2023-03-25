<?php

namespace Tests\Unit\Controllers\Request\Admin\UserPanel;

use App\Http\Requests\Admin\UserPanel\SaveDiscountsTransferRequest;
use Tests\TestCase;

class SaveDiscountsTransferRequestTest extends TestCase
{
    /**
     * 检验此请求的参数是否符合规则
     * @test
     * @return void
     */
    public function test_it_request_params_is_validate_ok() : void
    {
        $data = [
            'config_draft' => [
                'mode' => 'all',
                'name' => 'all',
                'product_type' => 'all',
                'warehouse_id' => 0,
            ],
            'mode' => 'default',
            'name' => 'packing',
            'product_type' => 'virtual_commodity',
            'warehouse_id' => 0,
        ];

        $request = new SaveDiscountsTransferRequest($data);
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
            'config_draft' => [
                'mode' => 'zxc',
                'name' => 'zxc',
                'product_type' => 'zxc',
                'warehouse_id' => -1,
            ],
            'mode' => 'zxc',
            'name' => 'zxc',
            'product_type' => 'zxc',
            'warehouse_id' => -1,
        ];

        $request = new SaveDiscountsTransferRequest($data);
        $validator = $this->app['validator']->make($data, $request->rules());
        $this->assertFalse($validator->passes());
    }
}
