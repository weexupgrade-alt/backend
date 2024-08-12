<?php

namespace App\Jobs\Temu;

use App\Helper;
use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

class SkuInfoChangePush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;


    private int $commodity_id;  // 商品id
    private int $user_id;       // 用户id
    private array $updateData;  // 更新数据
    private array $newData;     // 更新后model v2_commodities


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(int $commodity_id, int $user_id, array $updateData, array $newData)
    {
        $this->commodity_id = $commodity_id;
        $this->user_id = $user_id;
        $this->updateData = $updateData;
        $this->newData = $newData;
    }

    /**
     * 2.2 商品信息变更推送
     * bg.certified.warehouse.sku.info.change.push
     *
     * @return void
     */
    public function handle()
    {
        $temuSkuMap = TemuSkuMap::where('user_id', $this->user_id)->first();

        // 如果该商品不在temu映射表中，不推送
        if (!in_array($this->newData['SKU'], $temuSkuMap->skus)) {
            return;
        }

        // 直接拿新更新后的数据推送
        $request = [
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'cwSkuCode' => $this->newData['SKU'],
            'cwCustomCode' => $temuSkuMap->cw_custom_code,              // 货主code
            'cnName' => $this->newData['declareChineseName'],
            'name' => $this->newData['declareEnglishName'],
            'length' => $this->newData['length'],
            'width' => $this->newData['width'],
            'height' => $this->newData['height'],
            'weight' => $this->newData['weight'],
        ];

        $request['sign'] = TemuTools::makeSign($request);

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post(config('temu.test.us.url') . '/' . config('temu.common_uri.sku-change-info-push'), $request);

        // 记录日志or飞书通知
        $response->onError(function ($response) use ($request) {
            Helper::writeLog('sku_info_change_push_error', [
                'commodity_id' => $this->commodity_id,
                'user_id' => $this->user_id,
                'update_data' => $this->updateData,
                'new_data' => $this->newData,
                'request' => $request,
                'response' => $response->body()->getContents(),
            ], 'error');
        });
    }
}
