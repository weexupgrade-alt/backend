<?php

namespace App\Services\Charge\Manager\BulkWarehouseEntry\ThirdParty;

use App\InboundOrder;
use App\Services\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingFullManager as WarehouseUnloadingFullManager;
use App\Services\Internal\UserPanel\UserPanelService;

/**
 * @deprecated
 */
class UnloadingFullManager extends WarehouseUnloadingFullManager
{
    public function __construct(InboundOrder $bulkEntry)
    {
        \App\Helper::deprecatedLog('BulkWarehouseEntry.ThirdParty.UnloadingFullManager');
        parent::__construct($bulkEntry);
        $this->chargeable = $bulkEntry;
        $this->containerStandard = $bulkEntry->container_standard;
        $this->chargeClass = UserPanelService::TYPE_COMMON_COMMODITY;
    }
}
