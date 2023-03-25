<?php
namespace Tests\Unit\Controllers\Request\Admin\UserPanel;

use App\Http\Requests\Admin\UserPanel\TakeInvoicesToBillsTransferRequest;
use Tests\TestCase;

class TakeInvoicesToBillsTransferRequestTest extends TestCase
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
            'has_paid' => true,
            'period_started_at' => '2019-01-01',
            'period_ended_at' => '2019-01-01',
            'billed_started_at' => '2019-01-01',
            'billed_ended_at' => '2019-01-01',
            'page' => 1,
            'per_page' => 10,
        ];

        $request = new TakeInvoicesToBillsTransferRequest($data);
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
            'has_paid' => 'zxc',
            'period_started_at' => 'zxc',
            'period_ended_at' => 'zxc',
            'billed_started_at' => 'zxc',
            'billed_ended_at' => 'zxc',
            'page' => -1,
            'per_page' => -1,
        ];

        $request = new TakeInvoicesToBillsTransferRequest($data);
        $validator = $this->app['validator']->make($data, $request->rules());
        $this->assertFalse($validator->passes());
    }
}
