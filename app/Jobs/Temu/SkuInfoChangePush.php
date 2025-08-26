<?php

namespace App\Jobs\Temu;

use App\Helper;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\TemuSkuMap;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SkuInfoChangePush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;


    private int $commodity_id;  // 商品id
    private int $user_id;       // 用户id
    private array $updateData;  // 更新数据
    private array $newData;     // 更新后model v2_commodities

    protected array|null $batchUuidAndUsers;


    // @codingStandardsIgnoreStart
    /**
     * @desc 商品信息变更推送
     * @param int $commodity_id
     * @param int $user_id
     * @param array $updateData
     * @param array $newData
     * @return void
     * 2.2 商品信息变更推送接口
     * bg.certified.warehouse.sku.change.info.push
     */
    public function __construct(int $commodity_id, int $user_id, array $updateData, array $newData, array|null $batchUuidAndUsers = null)
    {
        $this->commodity_id = $commodity_id;
        $this->user_id = $user_id;
        $this->updateData = $updateData;
        $this->newData = $newData;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }
        $temuSkuMap = TemuSkuMap::where('user_id', $this->user_id)->first();

        // 如果该商品不在temu映射表中，不推送
        if (!in_array($this->newData['SKU'], $temuSkuMap->skus ?? [])) {
            return;
        }

        // 直接拿新更新后的数据推送
        $businessData = [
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

        $uri = config('temu.common_uri.sku-change-info-push');

        $request = TemuTools::addRequestCommonParams($businessData, $uri);

        $this->sendRequest($request, [
            'user_id' => $this->user_id,
            'commodity_id' => $this->commodity_id,
            'update_data' => $this->updateData,
            'new_data' => $this->newData,
        ], $uri);
    }
}
