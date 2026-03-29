<?php

namespace Tests\Unit\Jobs;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Jobs\GenerateWarehouseEntryPdf;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 确认入库后异步任务：请求 file-service 生成 PDF 并写入 inbound_orders.pdf_url
 */
class GenerateWarehouseEntryPdfTest extends TestCase
{
    public function testHandleSuccess(): void
    {
        $inboundOrder = factory(InboundOrder::class)->create([
            'state' => InboundOrder::STATE_CONFIRMED,
            'pdf_url' => null,
            'warehouse_id' => 1,
        ]);

        $commodity = factory(Commodity::class)->create();
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $inboundOrder->id,
        ]);

        InboundOrderBoxItem::query()->create([
            'box_id' => $box->id,
            'entry_id' => $inboundOrder->id,
            'commodity_id' => $commodity->id,
            'count' => 10,
        ]);

        Http::fake([
            rtrim(config('services.zfiles.server_uri_js'), '/') . '/v1/pdf/warehouse-entry-print' => Http::response(['url' => 'job/generated/url.pdf'], 200),
        ]);

        $job = new GenerateWarehouseEntryPdf($inboundOrder->id);
        $job->handle();

        $freshOrder = $inboundOrder->fresh();
        $this->assertIsArray($freshOrder->pdf_url);
        $this->assertEquals('job/generated/url.pdf', $freshOrder->pdf_url['100*100']);
        $this->assertEquals('job/generated/url.pdf', $freshOrder->pdf_url['100*150']);
    }

    /**
     * 入库单已删除或不存在：静默退出，不抛错
     */
    public function testHandleWhenInboundOrderMissingSuccess(): void
    {
        Http::fake();

        $job = new GenerateWarehouseEntryPdf(999999999999999999);
        $job->handle();

        Http::assertNothingSent();
    }
}
