<?php

namespace App\Jobs\Temu;

use App\Helper;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuCooperationTrace;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CooperationChangePush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    private string $form;
    private string $to;
    private TemuCooperationTrace $model;

    protected array|null $batchUuidAndUsers;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(string $form, string $to, TemuCooperationTrace $model, array|null $batchUuidAndUsers = null)
    {
        $this->form = $form;
        $this->to = $to;
        $this->model = $model;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }

    /**
     * 10.2 合作意向状态回传接口
     * bg.certified.warehouse.cooperation.change
     *
     * @return void
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }
        $businessData = [
            'intentionTraceSn' => $this->model->intention_trace_sn,
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'status' => $this->model->status,
            'statusChangeTs' => time(),
            'remark' => $this->model->remark
        ];

        $uri = config('temu.common_uri.cooperation-change-push');
        $request = TemuTools::addRequestCommonParams($businessData, $uri);

        $this->sendRequest($request, [
            'temu_cooperation_traces_id' => $this->model->id
        ], $uri);
    }
}
