<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseEntriesControllerTest;

use App\InboundOrderBox;
use App\Message;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class BindBoxTrackingTest extends UnitTestCase
{
    public function testBindBoxTrackingRequest()
    {
        $url = 'admin.warehouse-entries.bind-box-tracking';
        $this->adminSignIn();

        $this->patch(route($url))
            ->assertStatus(400)
            ->assertJson([
                'message' => 'box id 字段必须填写'
            ]);

        $this->patch(route($url), [
            'boxId' => '1234567890'
        ])
            ->assertStatus(400)
            ->assertJson([
                'message' => 'boxId 参数不合法。'
            ]);

        $box = factory(InboundOrderBox::class)->create();
        $this->patch(route($url), [
            'boxId' => $box->id
        ])
            ->assertStatus(400)
            ->assertJson([
                'message' => '箱子还未进行签收，不能绑定tracking',
            ]);

        $box->state = InboundOrderBox::STATE_RECEIVED;
        $box->save();

        $this->patch(route($url), [
            'boxId' => $box->id
        ])
            ->assertStatus(400)
            ->assertJson([
                'message' => 'tracking no 字段必须填写'
            ]);

        // 尝试一下追踪号重复的情况
        $this->patch(route($url), [
            'boxId' => $box->id,
            'tracking_no' => $box->tracking_no
        ])
            ->assertStatus(422)
            ->assertJson([
                'message' => '该追踪号在半年内已经绑定过，请更换一个'
            ]);

        $response = $this->patch(route($url), [
            'boxId' => $box->id,
            'tracking_no' => '1234567890'
        ]);
        $response->assertOk();

        // 查看数据是否正确
        $box->refresh();
        $this->assertEquals('1234567890', $box->tracking_no);
        $this->assertNotNull($box->tracking_at);

        // 查看站内信数据
        $message = Message::query()->latest('id')->first()->toArray();

        $inbound = $box->entry;
        $this->assertEquals('binding_box_tracking_success', $message['template']);
        $this->assertEquals($inbound->user_id, $message['recipient_id']);
        $this->assertEquals('user', $message['recipient_type']);
        $this->assertEquals($inbound->warehouse_id, $message['warehouse_id']);
        $this->assertEquals($box->boxId, $message['content']['box']);
        $this->assertEquals($inbound->entryId, $message['content']['order_no']);
        $this->assertEquals('1234567890', $message['content']['tracking_no']);
    }
}
// @codingStandardsIgnoreEnd
