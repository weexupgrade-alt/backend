<?php

namespace App\Jobs\Temu;

use App\Commodity;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryEntries;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Temu\Tools\TemuTools;
use App\Warehouse;
use App\WarehouseEntry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class WarehouseStockApplyReceived implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    private array $data;   // v2_warehouse_entries

    /**
     * @desc 备货入库委托单收货数量回传
     * @param array $data
     * @return void
     * 11.3 备货入库委托单收货数量回传接口
     * bg.certified.warehouse.stock.apply.received
     */
    public function __construct(array $data)
    {
        $this->data = $data;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        // 如果不存在 备货单号 或者 备货来源不是 temu 不推送
        $temuEntry = TemuQueryEntries::where([
            'entryable_id' => $this->data['id'],
            'entryable_type' => WarehouseEntry::class
        ])->first();
        if (!$temuEntry) {
            return;
        }

        $warehouse = Warehouse::find($this->data['warehouse_id']);
        // 根据头程获取商品信息
        $commodityId = collect($this->data['items'])->pluck('commodity_id')->toArray();
        // 查询回写的 real_count
        $commodity = WarehouseEntry::where(['id' => $this->data['id']])
            ->withoutGlobalScope(DataTypeScope::class)
            ->with([
                /** @phpstan-ignore-line */
                'items' => fn (Relation $query) => $query->whereIn('commodity_id', $commodityId)->withoutGlobalScope(DataTypeScope::class)->select(['real_count', 'box_id', 'commodity_id'])
            ])
            ->select(['id', 'trackingNumber', 'warehouse_id'])
            ->get()
            ->pluck('items')
            ->collapse()
            ->pluck('real_count', 'commodity_id');

        $skuMap = Commodity::whereIn('id', $commodityId)->get()->pluck('SKU', 'id')->toArray();

        $skuList = $commodity->map(function ($item, $key) use ($skuMap) {
            return [
                'cwSkuCode' => $skuMap[$key],
                'qty' => $item
            ];
        })->groupBy('cwSkuCode')->map(function ($item) {
            // 按照sku分组
            // 合并相同sku的商品
            return $item->reduce(function ($carry, $item) {
                if (!$carry) {
                    return $item;
                }
                $carry['qty'] += $item['qty'];
                return $carry;
            });
        })->values()->toArray();

        $businessData = [
            'stockApplySn' => $temuEntry->stock_apply_sn,
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'cwWarehouseCode' => $warehouse->code,
            'cwWarehouseName' => $warehouse->code,
            'receiveTs' => time(),
            'remark' => $temuEntry->remark,
            'skuList' => $skuList,
        ];

        $uri = config('temu.common_uri.warehouse-stock-apply-received');
        $request = TemuTools::addRequestCommonParams($businessData, $uri);

        $this->sendRequest($uri, $request, [
            'user_id' => $temuEntry->user_id,
            'v2_warehouse_entries' => $this->data,
            'temu_query_entries' => $temuEntry,
        ], 'warehouse_stock_apply_received_push');
    }
}
