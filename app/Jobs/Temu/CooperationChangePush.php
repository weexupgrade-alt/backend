<?php

namespace App\Jobs\Temu;

use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuCooperationTrace;
use App\Services\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CooperationChangePush extends LogService implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;

    private string $form;
    private string $to;
    private TemuCooperationTrace $model;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(String $form, String $to, TemuCooperationTrace $model)
    {
        $this->form = $form;
        $this->to = $to;
        $this->model = $model;

    }

    /**
     * 10.2 合作意向状态回传接口
     * bg.certified.warehouse.cooperation.change
     *
     * @return void
     */
    public function handle(): void
    {

        $businessData = [
            'intentionTraceSn' => $this->model->intention_trace_sn,
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'status' => $this->model->status,
            'statusChangeTs' => time(),
            'remark' => $this->model->remark
        ];

        $url = config('temu.test.us.url');
        $uri = config('temu.common_uri.cooperation-change-push');
        $request = TemuTools::addRequestCommonParams($businessData, $uri);

        $this->sendRequest($url, $uri, $request, [
            'temu_cooperation_traces_id' => $this->model->id
        ], 'cooperation_change_push');

    }
}
