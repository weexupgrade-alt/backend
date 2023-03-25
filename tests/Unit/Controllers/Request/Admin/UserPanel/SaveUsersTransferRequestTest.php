<?php

namespace Tests\Unit\Controllers\Request\Admin\UserPanel;

use App\Http\Requests\Admin\UserPanel\SaveUsersTransferRequest;
use Tests\TestCase;

class SaveUsersTransferRequestTest extends TestCase
{
    /**
     * 检验此请求的参数是否符合规则
     * @test
     * @return void
     */
    public function test_it_request_params_is_validate_ok() : void
    {
        $data = [
            'bill_term' => 0,
            'bill_term_type' => 'cycled',
            'dead_term' => 0,
            'credit' => 0,
        ];

        $request = new SaveUsersTransferRequest($data);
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
            'bill_term' => -1,
            'bill_term_type' => 'zxc',
            'dead_term' => -1,
            'credit' => -1,
        ];

        $request = new SaveUsersTransferRequest($data);
        $validator = $this->app['validator']->make($data, $request->rules());
        $this->assertFalse($validator->passes());
    }
}
