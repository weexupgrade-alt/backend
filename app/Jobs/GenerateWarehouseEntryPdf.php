<?php

namespace App\Jobs;

use App\Helper;
use App\InboundOrder;
use App\OrderAddress;
use App\Services\Global\ImageService;
use App\Services\Internal\Notify\Feishu;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

/**
 * 入库单确认后由队列调用：请求 file-service 生成装箱单/箱唛 PDF，将返回的 OSS 路径写入 inbound_orders.pdf_url
 */
class GenerateWarehouseEntryPdf implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    protected int $inboundOrderId;

    /**
     * 重试次数
     *
     * @var int
     */
    public int $tries = 3;

    /**
     * Create a new job instance.
     *
     * @param int $inboundOrderId
     */
    public function __construct(int $inboundOrderId)
    {
        $this->inboundOrderId = $inboundOrderId;
    }

    /**
     * Execute the job.
     *
     * @return void
     * @throws Exception
     */
    public function handle()
    {
        /** @var \App\InboundOrder|null $warehouseEntry */
        $warehouseEntry = InboundOrder::query()
            ->with(['boxes' => fn($q) => $q->orderBy('id', 'asc'), 'boxes.items.commodity', 'orders', 'user'])
            ->find($this->inboundOrderId);

        if (!$warehouseEntry) {
            return;
        }

        $address = OrderAddress::warehouseAddress($warehouseEntry->user, $warehouseEntry->warehouse_id);

        $warehouseEntry->entryId_dns1d = (string)($warehouseEntry->entryId);
        /** @psalm-suppress UndefinedMagicMethod */
        $warehouseEntry->boxes->each(function ($box) use ($warehouseEntry) {
            $box->box_dns1d = "{$warehouseEntry->entryId}.{$box->boxId}";
            $box->items->each(fn($item) => $item->imageUrl = ImageService::square($item->commodity->image));
        });

        $url = rtrim(config('services.zfiles.server_uri_js'), '/') . '/v1/pdf/warehouse-entry-print';

        $sizes = ['100*100', '100*150'];
        $pdfUrls = [];

        foreach ($sizes as $size) {
            $payload = [
                'warehouseEntry' => $warehouseEntry,
                'address' => $address,
                'type' => $size,
            ];

            try {
                $response = Http::timeout(30)->retry(3, 100)->post($url, $payload);
                if ($response->successful() && $response->json('url')) {
                    $pdfUrls[$size] = Helper::ossPath($response->json('url'));
                } else {
                    Helper::writeLog('warehouse_entry_print', "Job Print PDF ({$size}) failed. Response: " . $response->body());
                    // @codingStandardsIgnoreLine
                    $message = "入库单打印(异步)失败,尺寸: {$size}, 入库单ID: {$this->inboundOrderId}\n请求URL: {$url}\n响应状态: {$response->status()}\n响应内容: " . substr($response->body(), 0, 1000);
                    Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, Feishu::TAG_ASYNC);

                    throw new Exception("Print PDF ({$size}) failed in job. Status: " . $response->status());
                }
            } catch (\Exception $e) {
                Helper::writeLog('warehouse_entry_print', "Job Print PDF ({$size}) failed. Exception: " . $e->getMessage());
                // @codingStandardsIgnoreLine
                $message = "入库单打印(异步)失败,尺寸: {$size}, 入库单ID: {$this->inboundOrderId}\n请求URL: {$url}\n异常信息: " . substr($e->getMessage(), 0, 1000);
                Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, Feishu::TAG_ASYNC);

                throw $e;
            }
        }

        // 保存两个尺寸的 PDF url；临时打印字段勿写入 inbound_orders
        $warehouseEntry->syncOriginal();
        $warehouseEntry->pdf_url = $pdfUrls;
        $warehouseEntry->save();
    }
}
