<?php
namespace Tests\Unit\Controllers\Request\Admin\UserPanel;

use App\Http\Requests\Admin\UserPanel\TakeVendorsTransferRequest;
use Tests\TestCase;

class TakeVendorsTransferRequestTest extends TestCase
{
    /**
     * 检验此请求的参数是否符合规则
     * @test
     * @return void
     */
    public function test_it_request_params_is_validate_ok() : void
    {
        $data = [
            'name' => 'zxc',
            'warehouse_id' => 80000,
            'mode' => 'bulk_commodity',
            'key' => 'zxc',
        ];

        $request = new TakeVendorsTransferRequest($data);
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
            'name' => 79999,
            'warehouse_id' => 'zxc',
            'mode' => 'zxc',
            'key' => 79999,
        ];

        $request = new TakeVendorsTransferRequest($data);
        $validator = $this->app['validator']->make($data, $request->rules());
        $this->assertFalse($validator->passes());
    }
}
