<?php
namespace Tests\Unit\Controllers\Request\Admin\UserPanel;

use App\Http\Requests\Admin\UserPanel\TakeStatementsTransferRequest;
use Tests\TestCase;

class TakeStatementsTransferRequestTest extends TestCase
{
    /**
     * 检验此请求的参数是否符合规则
     * @test
     * @return void
     */
    public function test_it_request_params_is_validate_ok() : void
    {
        $data = [
            'user_id' => 80000,
            'warehouse_id' => 0,
            'statement_id' => 'zxc',
            'order_id' => 'zxc',
            'created_from' => '2019-01-01',
            'created_to' => '2019-01-01',
            'direction' => 'in',
            'page' => 1,
            'per_page' => 10,
        ];

        $request = new TakeStatementsTransferRequest($data);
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
            'user_id' => 79999,
            'warehouse_id' => 'zxc',
            'statement_id' => 79999,
            'order_id' => 79999,
            'created_from' => 'zxc',
            'created_to' => 'zxc',
            'direction' => 'zxc',
            'page' => 'zxc',
            'per_page' => 'zxc',
        ];

        $request = new TakeStatementsTransferRequest($data);
        $validator = $this->app['validator']->make($data, $request->rules());
        $this->assertFalse($validator->passes());
    }
}
