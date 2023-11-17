<?php

namespace App\Models;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\Http\Requests\Admin\WarehouseStorageTask\FinishBulkCommodityRequest;
use App\InventoryLog;
use App\MessageHelper;
use App\OutboundOrder;
use App\RecommendWarehouseStorage;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\Inventory\WarehouseManager;
use App\Services\Lock\SimpleRoughLock;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use App\Warehouse;
use App\WarehousesStorage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property WarehouseStorageTaskLog $log
 * @property Commodity $commodity
 */
class WarehouseStorageRobotTask extends WarehouseStorageTask implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    use StateMachine;

    protected $table = 'warehouse_storage_tasks';

    public function stateColumn()
    {
        return 'status';
    }
}
