<?php

namespace Tests\Unit\Controllers\Request\Admin\UserPanel;

use App\Http\Requests\Admin\UserPanel\ExportStatementsTransferRequest;
use Tests\TestCase;

class ExportStatementsTransferRequestTest extends TestCase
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
            'statement_id' => '123',
            'order_id' => '123',
            'created_from' => '2020-01-01',
            'created_to' => '2020-01-01',
            'direction' => 'in',
        ];

        $request = new ExportStatementsTransferRequest($data);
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
            'warehouse_id' => -1,
            'statement_id' => 123,
            'order_id' => 123,
            'created_from' => '2020-01-01',
            'created_to' => '2020-01-01',
            'direction' => 'zxc',
        ];

        $request = new ExportStatementsTransferRequest($data);
        $validator = $this->app['validator']->make($data, $request->rules());
        $this->assertFalse($validator->passes());
    }
}
