<?php

namespace App\Jobs\SfExpress;

use App\Helper;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfCommodity;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SfSkuInfoChangePush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use SfHttp;
    use SfLogService;

    private int $commodity_id;  // 商品id
    private int $user_id;       // 用户id
    private array $updateData;  // 更新数据
    private array $newData;     // 更新后model v2_commodities
    private ?array $batchUuidAndUsers;


    /**
     * 3.11 商品回传接口
     *
     * @param  int         $commodity_id
     * @param  int         $user_id
     * @param  array       $updateData
     * @param  array       $newData
     * @param  array|null  $batchUuidAndUsers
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

        $service = config('sf_express.common_service.sku-change-info-push.service');
        $uri = config('sf_express.common_service.sku-change-info-push.uri');
        $pushType = config('sf_express.common_service.sku-change-info-push.push_type');

        // 这个客户必定是顺丰下的某个货主 但是还是检查下这个sku的信息
        $sfCommodity = SfCommodity::where('commodity_id', $this->commodity_id)->where('user_id', $this->user_id)->first();

        // 不是顺丰的客户或者没有这个sku
        if (!$sfCommodity) {
            return;
        }

        // 业务数据
        $businessData = [
            'TransactionId' => SfTools::makeUniqueTransactionId(),
            'CompanyCode'   => $sfCommodity->company_code,
            'SkuNo'         => $sfCommodity->sku_no,        // 这里传顺丰自己的sku_no
            'ItemName'      => $this->newData['declareChineseName'],
            'Length'        => $this->newData['length'],
            'Width'         => $this->newData['width'],
            'Height'        => $this->newData['height'],
            'Weight'        => SfTools::transferWeight($this->newData['weight']),
        ];

        $bodyKey = (string)config('sf_express.common_service.sku-change-info-push.body', 'UploadOmsItemRequest');
        // 构建顺丰xml请求参数
        $xml = SfTools::arrayToXml(
            [
                'Request' => [
                    '_attr' => ['service' => $service],
                    'Head'  => [
                        'AccessCode' => SfTools::getSfAccessCode(),
                        'Checkword'  => SfTools::getSfCheckWord(),
                    ],
                    'Body'  => [
                        $bodyKey => [
                            'SysCode' => SfTools::getSfSysCode(),
                            'Items'   => [
                                'Item' => $businessData
                            ]
                        ]
                    ]
                ]
            ]
        );

        // 最终请求参数
        $request = [
            'logistics_interface' => $xml,
            'sys_code'            => SfTools::getSfSysCode(),
            'data_digest'         => SfTools::makeSign($xml)
        ];

        // 发送请求
        $this->sendRequest($request, [
            'sf_company_code' => $sfCommodity->company_code,
            'user_id'         => $this->user_id,
            'sf_user_id'      => $sfCommodity->sf_user_id,
            'sf_commodity_id' => $sfCommodity->id,
            'commodity_id'    => $this->commodity_id,
            'update_data'     => $this->updateData,
            'new_data'        => $this->newData,
        ], $pushType, $uri);
    }
}
