<?php
namespace Tests\Unit\Controllers\Request\Admin\UserPanel;

use App\Http\Requests\Admin\UserPanel\TakeDiscountsTransferRequest;
use Tests\TestCase;

class TakeDiscountsTransferRequestTest extends TestCase
{
    /**
     * 检验此请求的参数是否符合规则
     * @test
     * @return void
     */
    public function test_it_request_params_is_validate_ok() : void
    {
        $data = [
            'name' => 'handle',
            'warehouse_id' => 0,
            'mode' => 'default',
            'product_type' => 'bulk_commodity',
        ];

        $request = new TakeDiscountsTransferRequest($data);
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
            'name' => 'zxc',
            'warehouse_id' => -1,
            'mode' => 'zxc',
            'product_type' => 'zxc',
        ];

        $request = new TakeDiscountsTransferRequest($data);
        $validator = $this->app['validator']->make($data, $request->rules());
        $this->assertFalse($validator->passes());
    }
}
