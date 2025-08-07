<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\WarehouseEntriesControllerTest;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use Illuminate\Http\UploadedFile;
use Tests\Unit\UnitTestCase;

class UploadFileCompleteStockTakeTest extends UnitTestCase
{
    public function testUploadFileCompleteStockTake()
    {
        $url = 'admin.warehouse-entries.upload-file-complete-stock-take';
        // 整理测试数据
        $commodity1 = factory(Commodity::class)->create([
            'SKU' => 'UT-K80-0201-AC',
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'SKU' => 'UT-K80-0201-CC',
        ]);
        $commodity3 = factory(Commodity::class)->create([
            'SKU' => 'UT-P59-0207',
        ]);
        $inbound = factory(InboundOrder::class)->create([
            'entryId' => 'A8445325071000001',
            'warehouse_id' => 1,
        ]);
        $inbound->entryId = 'A8445325071000001';
        $inbound->state = InboundOrder::STATE_SHIPPING;
        $inbound->save();
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
        ]);
        $box2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
        ]);
        $item1 = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity1->id,
            'count' => 3
        ]);
        $item2 = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity2->id,
            'count' => 5
        ]);
        $item3 = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity3->id,
            'count' => 3
        ]);
        $item4 = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box2->id,
            'commodity_id' => $commodity1->id,
            'count' => 2
        ]);

        // 拿取需要上传的文件
        $path = 'tests/files/upload_file_complete_stock_take.xlsx';
        $this->assertFileExists($path);
        $file = new UploadedFile(
            $path,
            'upload_file_complete_stock_take.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true // 重要：测试模式
        );

        $response = $this->adminSignIn()->postJson(route($url), [
            'file' => $file
        ]);
        $response->assertOk();
        $content = $response->json();
        $this->assertEquals('A8445325071000001', $content['data']);


        // 查询下清点单数据
        $url = route('admin.warehouse-storage.get-stock-take');
        $requestData = [
            'source_id' => $inbound->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = $response->json();
        $response->assertOk();
        $data = $content['data'][0];

        foreach ($data['items'] as $item) {
            if ($item['commodity_id'] == $commodity1->id) {
                $this->assertEquals($box1->boxId . ',' . $box2->boxId, $item['box_id']);
            } else {
                $this->assertEquals($box1->boxId, $item['box_id']);
            }
        }
        $stockTake = InboundOrderStocktake::query()
            ->where('source', InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES)
            ->where('source_id', $inbound->id)
            ->with([
                'items.commodity'
            ])
            ->first();
        // 验证状态是否正常
        $this->assertEquals(InboundOrderStocktake::STATUS_WAIT_PUT, $stockTake->status);

        $commodityIds = collect($stockTake->items)->pluck('commodity_id')->toArray();
        $this->assertTrue(in_array($commodity1->id, $commodityIds));
        $this->assertTrue(in_array($commodity2->id, $commodityIds));
        $this->assertTrue(in_array($commodity3->id, $commodityIds));

        foreach ($stockTake->items as $item) {
            if ($item->commodity_id == $commodity1->id) {
                $this->assertEquals(5, $item->count);
            } else {
                $this->assertEquals(3, $item->count);
            }
        }
    }
}
