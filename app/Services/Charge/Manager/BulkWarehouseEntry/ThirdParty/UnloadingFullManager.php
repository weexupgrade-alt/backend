<?php

namespace App\Services\Charge\Manager\BulkWarehouseEntry\ThirdParty;

use App\WarehouseEntry;
use App\Services\UserPanel\UserPanelService;
use App\Services\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingFullManager as WarehouseUnloadingFullManager;

class UnloadingFullManager extends WarehouseUnloadingFullManager
{
    public function __construct(WarehouseEntry $bulkEntry)
    {
        parent::__construct($bulkEntry);
        $this->chargeable = $bulkEntry;
        $this->containerStandard = $bulkEntry->container_standard;
        $this->chargeClass = UserPanelService::TYPE_COMMON_COMMODITY;
    }
}
