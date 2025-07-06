<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business;

use App\Helper;
use App\Jobs\Temu\CooperationChangePush;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Abstract\TemuService;

class TemuCooperationService extends TemuService
{
    public function notifyCooperation($form, $to, $model): void
    {
        CooperationChangePush::dispatch($form, $to, $model, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:cooperation-change-push');
    }
}
