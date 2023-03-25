<?php

namespace Tests\Unit\Controllers\Request\Admin\UserPanel;

use App\Http\Requests\Admin\UserPanel\SaveProductsTransferRequest;
use Tests\TestCase;

class SaveProductsTransferRequestTest extends TestCase
{
    /**
     * 检验此请求的参数是否符合规则
     * @test
     * @return void
     */
    public function test_it_request_params_is_validate_ok() : void
    {
        $data = [
            'config' => [
                'mode' => 'bulk_commodity',
                'name' => 'bulk_commodity',
                'warehouse_id' => 0,
            ],
            'mode' => 'bulk_commodity',
            'name' => 'packing',
            'warehouse_id' => 0,
        ];

        $request = new SaveProductsTransferRequest($data);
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
            'config' => [
                'mode' => 'zxc',
                'name' => 'zxc',
                'warehouse_id' => -1,
            ],
            'mode' => 'zxc',
            'name' => 'zxc',
            'warehouse_id' => -1,
        ];

        $request = new SaveProductsTransferRequest($data);
        $validator = $this->app['validator']->make($data, $request->rules());
        $this->assertFalse($validator->passes());
    }
}
