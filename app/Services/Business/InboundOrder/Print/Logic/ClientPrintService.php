<?php

namespace App\Services\Business\InboundOrder\Print\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Services\Business\InboundOrder\Print\Validator\ClientPrintValidate;
use App\Services\Business\ServiceAbstract;
use App\Services\Global\ImageService;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Support\Facades\Http;
use App\OrderAddress;
use Illuminate\Support\Facades\Auth;

class ClientPrintService extends ServiceAbstract
{
    public array $rules = [
        ClientPrintValidate::class,
    ];

    public function run(): array
    {
        $id = $this->data['id'] ?? null;
        $type = $this->data['type'] ?? null;
        /** @var InboundOrder|null $warehouseEntry */
        $warehouseEntry = InboundOrder::query()
            ->with(['boxes' => fn($q) => $q->orderBy('id', 'asc'), 'boxes.items.commodity', 'orders'])
            ->find($id);

        /** @phpstan-ignore-next-line */
        if (!$warehouseEntry) {
            throw new LogicException(Helper::trans('warehouse-entries.print.entry-deleted'));
        }

        $this->formatData($warehouseEntry);

        $address = OrderAddress::warehouseAddress(Auth::user(), $warehouseEntry->warehouse_id);

        // 草稿每次打印都重新请求 file-service（不读缓存、不写 pdf_url）；非草稿且已有对应尺寸的 pdf_url 则直接返回，避免重复请求
        if (
            $warehouseEntry->state !== InboundOrder::STATE_DRAFT &&
            !empty($warehouseEntry->pdf_url) &&
            is_array($warehouseEntry->pdf_url) &&
            !empty($warehouseEntry->pdf_url[$type])
        ) {
            return ['url' => Helper::ossUrl($warehouseEntry->pdf_url[$type])];
        }

        $payload = [
            'warehouseEntry' => $warehouseEntry,
            'address' => $address,
            'type' => $type,
        ];
        $url = rtrim(config('services.zfiles.server_uri_js'), '/') . '/v1/pdf/warehouse-entry-print';

        try {
            $response = Http::timeout(30)->retry(3, 100)->post($url, $payload);
            if ($response->successful() && $response->json('url')) {
                $pdfUrl = $response->json('url');

                // 非草稿：同步生成成功后回写 pdf_url（临时属性非表字段，save 前 syncOriginal）
                if ($warehouseEntry->state !== InboundOrder::STATE_DRAFT) {
                    $urls = is_array($warehouseEntry->pdf_url) ? $warehouseEntry->pdf_url : [];
                    $urls[$type] = Helper::ossPath($pdfUrl);
                    $warehouseEntry->syncOriginal();
                    $warehouseEntry->pdf_url = $urls;
                    $warehouseEntry->save();
                }

                return ['url' => $pdfUrl];
            }

            Helper::writeLog('warehouse_entry_print', 'Print PDF failed. Response: ' . $response->body());
            // @codingStandardsIgnoreLine
            $message = "入库单打印失败,入库单ID: {$id}\n请求URL: {$url}\n响应状态: {$response->status()}\n响应内容: " . substr($response->body(), 0, 1000);
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, Feishu::TAG_ASYNC);
        } catch (\Exception $e) {
            Helper::writeLog('warehouse_entry_print', 'Print PDF failed. Exception: ' . $e->getMessage());
            // @codingStandardsIgnoreLine
            $message = "入库单打印失败,入库单ID: {$id}\n请求URL: {$url}\n异常信息: " . substr($e->getMessage(), 0, 1000);
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, Feishu::TAG_ASYNC);
        }

        throw new LogicException(Helper::trans('warehouse-entries.print.pdf-generation-failed'));
    }

    protected function formatData(InboundOrder $inboundOrder): void
    {
        /** @phpstan-ignore-next-line */
        $inboundOrder->boxes->each(function ($box) use ($inboundOrder) {
            $box->box_dns1d = "{$inboundOrder->entryId}.{$box->boxId}";
            $box->items->each(fn($item) => $item->imageUrl = ImageService::square($item->commodity->image));
        });
    }
}
