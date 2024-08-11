<?php

namespace App\Jobs\Temu;

use App\Helper;
use App\Models\TemuSkuMap;
use App\Services\Temu\TemuService;
use App\WarehouseEntry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

class WarehouseStockApplyChangeStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;



    //    100 服务商已接单 服务商确认接单后推送该状态
    //    101 审核异常 若备货单审核未通过，则推送该状态。该状态为异常状态 errorCode 与 errorMsg 必传。
    //    102 审核通过 备货单审核通过后推送该状态。
    //    103 国内仓收货（含收货异常） 国内仓收货后推送该状态。若收货出现异常则推送该状态 并传 errorCode 与 errorMsg。
    //    104 国内仓发运 国内仓发运后推送该状态。
    //    105 始发国离港 货物离开始发国后推送该状态。该状态必传集装箱柜号。
    //    106 目的国到港 货物到达目的地国港口后推送该状态。
    //    107 清关完成（含清关异常） 货物在目的国清关完成后推送该状态。若清关出现异常则推送该状态 并传 errorCode 与 errorMsg。
    //    108 到达海外仓 货物到达海外仓签收后推送该状态。
    //    109 备货完成 海外仓入库完成后推送该状态。

    // TODO: 状态映射表 需要确认和补充
    public const ACTION_MAP = [
        WarehouseEntry::STATE_CONFIRMED => 100,         // 已确认
        WarehouseEntry::STATE_SHIPPING => 105,          // 在途
        WarehouseEntry::STATE_RESERVED => 106,          // 已预约
        WarehouseEntry::STATE_ON_SHELVES => 109,        // 已上架
    ];

    private string $action; // 头程单状态
    private array $data;   // v2_warehouse_entries


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(array $data, string $action)
    {
        $this->data = $data;
        $this->action = $action;
    }

    /**
     * 11.2 备货入库委托单状态回传接口
     * bg.certified.warehouse.stock.apply.change.status
     *
     * @return void
     */
    public function handle()
    {
        // 多次提交只会触发一次 finished 的 状态切换
        // 如果不存在 备货单号 或者 备货来源不是 temu TODO 这块的数据不存在了 stock_apply_no  stock_apply_type @肖铭
        if (!$this->data['stock_apply_no'] || !$this->data['stock_apply_type'] == 'temu') {
            return;
        }

    //        stockApplySn STRING 是 备货单号，主键
    //        cwProviderCode STRING 是 服务商 code
    //        cwProviderName STRING 是 服务商名称
    //        containerNo STRING 否 集装箱柜号，当状态为离港时必传
    //        status INTEGER 是 备货单跟进状态，详见备货单跟进状态枚举值
    //        statusChangeTs STRING 是 状态变更时间，秒级时间戳
    //        remark STRING 否 备注
    //        errorCode INTEGER

        $request = [
            'stockApplySn' => $this->data['stock_apply_no'],
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'status' => self::ACTION_MAP[$this->action],
            'statusChangeTs' => time(),
            'remark' => $this->data['remark'] ?? '',
//            'errorCode' => $this->data['errorCode'],
//            'errorMsg' => $this->data['errorMsg'],
        ];

        // 集装箱柜号，当状态为离港时必传 shipping 状态 TODO:需要确认这块创建的时候没有写 trackingNumber 后面也没法修改，因为已经自动确认了，但是temu里又没有给运单信息
        if ($this->action == WarehouseEntry::STATE_SHIPPING) {
            $request['containerNo'] = $this->data['trackingNumber'];
        }

        $request['sign'] = TemuService::makeSign($request);

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post(config('temu.test.us.url') . '/' . config('temu.common_uri.warehouse-stock-apply-change-status'), $request);

        // 记录日志
        $response->onError(function ($response) use ($request) {
            Helper::writeLog('warehouse_stock_apply_change_status_error', [
                'state' => $this->action,
                'v2_warehouse_entries' => $this->data,
                'response' => $response->body()->getContents(),
                'request' => $request,
            ], 'error');
        });
    }
}
