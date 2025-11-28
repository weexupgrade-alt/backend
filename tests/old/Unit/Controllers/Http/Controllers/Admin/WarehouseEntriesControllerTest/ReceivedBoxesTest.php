<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseEntriesControllerTest;

use App\InboundOrder;
use App\InboundOrderBox;
use Tests\old\Unit\UnitTestCase;

class ReceivedBoxesTest extends UnitTestCase
{
    public function testBaseReceivedBoxes()
    {
        // 进行一个基础的测试
        $url = 'admin.warehouse-entries.received-boxes';
        $this->adminSignIn();

        // 构造数据
        $inbound1 = factory(InboundOrder::class)->create([
            'entry_type' => InboundOrder::TYPE_EXPRESS,
            'warehouse_id' => 1,
        ]);
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound1->id,
        ]);
        $box1->state = InboundOrderBox::STATE_RECEIVED;
        $box1->save();

        $inbound2 = factory(InboundOrder::class)->create([
            'entry_type' => InboundOrder::TYPE_EXPRESS,
            'warehouse_id' => 1,
        ]);
        $box2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound2->id,
        ]);
        $box2->state = InboundOrderBox::STATE_RECEIVED;
        $box2->save();

        $response = $this->get(route($url));
        $response->assertOk();
        $content = $response->json()['data']['data'];
        $this->assertCount(2, $content);

        // 单独搜索其中一个试试
        $response = $this->get(route($url, [
            'trackingNo' => $box1->tracking_no
        ]));
        $response->assertOk();
        $content = $response->json()['data']['data'];
        $this->assertCount(1, $content);
        // 看下tracking_no 能否对得上
        $this->assertEquals($box1->tracking_no, $content[0]['tracking_no']);
        $this->assertEquals($box1->id, $content[0]['id']);
        $this->assertEquals($box1->tracking_at, $content[0]['tracking_at']);
        $this->assertEquals($box1->entry->entryId, $content[0]['entry']['entryId']);

        // 换个参数
        $response = $this->get(route($url, [
            'entryId' => $inbound2->entryId,
        ]));
        $response->assertOk();
        $content = $response->json()['data']['data'];
        $this->assertCount(1, $content);
        // 看下tracking_no 能否对得上
        $this->assertEquals($box2->tracking_no, $content[0]['tracking_no']);
        $this->assertEquals($box2->id, $content[0]['id']);
        $this->assertEquals($box2->tracking_at, $content[0]['tracking_at']);
        $this->assertEquals($box2->entry->entryId, $content[0]['entry']['entryId']);

        // 测试时间
        $box1->tracking_at = now();
        $box1->save();
        $box2->tracking_at = now()->addDays(10);
        $box2->save();

        $response = $this->get(route($url, [
            'queryDateRange' => now()->startOfDay()->format('Y-m-d') . ' - ' . now()->endOfDay()->format('Y-m-d'),
        ]));
        $content = $response->json()['data']['data'];
        $this->assertEquals($box1->tracking_no, $content[0]['tracking_no']);
        $this->assertEquals($box1->id, $content[0]['id']);
        $this->assertEquals($box1->tracking_at, $content[0]['tracking_at']);
        $this->assertEquals($box1->entry->entryId, $content[0]['entry']['entryId']);
    }
}
