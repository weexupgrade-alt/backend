<?php

//namespace Tests\Unit\Controllers\Http\Controllers\Admin\WarehouseEntriesControllerTest;
//
//use App\InboundOrder;
//use App\InboundOrderBox;
//use Tests\old\Unit\UnitTestCase;
//
//class SearchTest extends UnitTestCase
//{
//    public function testSearch()
//    {
//        $url = 'admin.warehouse-entries.search';
//        $inbound = factory(InboundOrder::class)->create([
//            'entry_type' => InboundOrder::TYPE_EXPRESS,
//        ]);
//        $inbound->state = InboundOrder::STATE_SHIPPING;
//        $inbound->save();
//
//        $box = factory(InboundOrderBox::class)->create(['entry_id' => $inbound->id]);
//
//        $response = $this->adminSignIn()->get(route($url));
//        $response->assertStatus(422);
//        $response->assertJson([
//            'message' => '没有查找到对应记录',
//        ]);
//
////        $response = $this->adminSignIn()->get(route($url, [
////            'id' => $inbound->entryId,
////        ]));
////        $response->assertStatus(422);
////        $response->assertJson([
////            'message' => '快递类型头程上架时必须填写箱子号',
////        ]);
//
////        $response = $this->adminSignIn()->get(route($url, [
////            'id' => $inbound->entryId . '.123123',
////        ]))
////            ->assertStatus(422)
////            ->assertJson([
////                'message' => '没有查找到对应箱子',
////            ]);
//
//        $response = $this->adminSignIn()->get(route($url, [
//            'id' => $inbound->entryId . '.' . $box->boxId,
//        ]))
//            ->assertStatus(422)
//            ->assertJson([
//                'message' => '对应箱子还未进行入库单签收，不能清点上架',
//            ]);
//
//        $box->state = InboundOrderBox::STATE_RECEIVED;
//        $box->save();
//
//        $this->adminSignIn()->get(route($url, [
//            'id' => $inbound->entryId . '.' . $box->boxId,
//        ]))->assertOk();
//    }
//}
