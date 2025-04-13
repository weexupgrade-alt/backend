<?php

namespace App\Services\Business\ThirdpartyLogicServices\Temu\Service\Business;

use App\Jobs\Temu\CooperationChangePush;
use App\Services\Business\ThirdpartyLogicServices\Temu\Service\Abstract\TemuService;

class TemuCooperationService extends TemuService
{
    public function notifyCooperation($form, $to, $model): void
    {
        CooperationChangePush::dispatch($form, $to, $model)->onQueue('temu:cooperation-change-push');
    }
}
