<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseEntriesControllerTest;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class PreprocessInboundBoxTest extends UnitTestCase
{
    public function testPreprocessInboundBoxRequest()
    {
        $url = 'admin.warehouse-entries.preprocess-inbound-box';
        $this->adminSignIn();

        $response = $this->patch(route($url));
        $response->assertStatus(400);
        $response->assertJson([
            'message' => '入库单不能为空'
        ]);

        $response = $this->patch(route($url, ['entryId' => '1234567890']));
        $response->assertStatus(400);
        $response->assertJson([
           'message' => '入库单格式错误，缺少.来分割入库单和箱子'
        ]);

        $response = $this->patch(route($url, ['entryId' => '1234567890.1234567890']));
        $response->assertStatus(400);
        $response->assertJson([
            'message' => '入库单不存在'
        ]);

        $order = factory(InboundOrder::class)->create();
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $order->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $box->state = InboundOrderBox::STATE_WAIT;
        $box->save();
        $boxItems = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => factory(Commodity::class)->create()->id,
            'count' => 10,
        ]);

        $response = $this->patch(route($url, ['entryId' => "{$order->entryId}.1234567890"]));
        $response->assertStatus(400);
        $response->assertJson([
           'message' => '入库单对应箱子：1234567890，不存在'
        ]);

        $response = $this->patch(route($url, ['entryId' => "{$order->entryId}.{$box->boxId}"]));
        $response->assertStatus(200);

        $box->refresh();
        $this->assertEquals(InboundOrderBox::STATE_RECEIVED, $box->state);

        $this->assertEquals($box->boxId, $response->json()['data']['boxId']);
        $this->assertEquals($order->id, $response->json()['data']['entry_id']);
        $this->assertEquals(InboundOrderBox::STATE_RECEIVED, $response->json()['data']['state']);
    }
}
// @codingStandardsIgnoreEnd
