<?php

namespace Tests\old\Unit\Framework;

use Illuminate\Http\Request;
use Tests\old\TestCase;

class RequestMacroTest extends TestCase
{
    /**
     * 测试 Request::inputValueEmptyDefault 方法
     */
    public function testInputValueEmptyDefault()
    {
        // 当传参为空字符串， 断言返回默认值
        $request = Request::create('/test', 'GET', ['warehouse_id' => '']);
        $this->assertEquals('default', $request->inputValueEmptyDefault('warehouse_id', 'default'));

        // 当传参为 null， 断言返回默认值
        $request = Request::create('/test', 'GET', ['warehouse_id' => null]);
        $this->assertEquals('default', $request->inputValueEmptyDefault('warehouse_id', 'default'));

        // 当不传参， 断言返回默认值
        $request = Request::create('/test', 'GET', []);
        $this->assertEquals('default', $request->inputValueEmptyDefault('warehouse_id', 'default'));

        // 当有传参，则返回传参
        $request = Request::create('/test', 'GET', ['warehouse_id' => 1]);
        $this->assertEquals(1, $request->inputValueEmptyDefault('warehouse_id', 'default'));
    }
}
