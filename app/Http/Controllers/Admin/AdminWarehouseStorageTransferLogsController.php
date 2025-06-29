<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Traits\WarehouseStorageTransferLogsController;

class AdminWarehouseStorageTransferLogsController extends BaseController
{
    use WarehouseStorageTransferLogsController;

    protected function getResourceQuery()
    {
        return $this->getResourceModel()->query();
    }

    protected function routeNameSpace()
    {
        return 'admin.warehouse-storage-transfer-logs';
    }
}
