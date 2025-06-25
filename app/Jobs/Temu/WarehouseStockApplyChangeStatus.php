<?php

namespace App\Jobs\Temu;

use App\Helper;
use App\InboundOrder;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryEntries;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class WarehouseStockApplyChangeStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;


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

    private array $data;   // inbound_orders
    private string $fromState;                  // 转换前的状态
    private string $toState;                  // 转换到的状态

    protected array|null $batchUuidAndUsers;


    /**
     * @desc 备货入库委托单状态回传
     * @param array $data
     * @param string $fromState
     * @param string $toState
     * @return void
     *  11.2 备货入库委托单状态回传接口
     *  bg.certified.warehouse.stock.apply.change.status
     */
    public function __construct(array $data, string $fromState, string $toState, array|null $batchUuidAndUsers = null)
    {
        $this->data = $data;
        $this->fromState = $fromState;
        $this->toState = $toState;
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
        // 多次提交只会触发一次 finished 的 状态切换
        // 如果不存在 备货单号 或者 备货来源不是 temu
        $temuEntry = TemuQueryEntries::where([
            'entryable_id' => $this->data['id'],
            'entryable_type' => InboundOrder::class
        ])->first();
        if (!$temuEntry) {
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

        $businessData = [
            'stockApplySn' => $temuEntry->stock_apply_sn,
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'status' => $temuEntry->status,
            'statusChangeTs' => time(),
            'remark' => $temuEntry->remark ?? '',
//            'errorCode' => $this->data['errorCode'],
//            'errorMsg' => $this->data['errorMsg'],
        ];

        $uri = config('temu.common_uri.warehouse-stock-apply-change-status');
        $request = TemuTools::addRequestCommonParams($businessData, $uri);

        // 集装箱柜号，当状态为离港时必传 shipping 状态 TODO:需要确认这块创建的时候没有写 trackingNumber 后面也没法修改，因为已经自动确认了，但是temu里又没有给运单信息
        if ($this->toState == InboundOrder::STATE_SHIPPING) {
            $request['containerNo'] = $this->data['trackingNumber'];
        }
        $this->sendRequest($request, [
            'user_id' => $temuEntry->user_id,
            'warehouse_entries' => $this->data,
            'temu_query_entries' => $temuEntry,
            'fromState' => $this->fromState,
            'toState' => $this->toState,
        ], $uri);
    }
}
