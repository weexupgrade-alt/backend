<?php

namespace App\Console\Commands;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\Helper;
use App\User;
use App\Commodity;
use App\OutboundOrder;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use Illuminate\Console\Command;
use Carbon\Carbon;
use App\Services\ERP\MaBangService;
use App\WarehouseEntry;

class SyncWarehouseHandleItems extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sync:warehouse-handle-items';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '同步仓库可用用户和产品数据';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    private function performWarehouseHandleItems($items)
    {
        foreach($items as $item) {
            $item->performWarehouseHandleItems();
        }
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $orders = OutboundOrder::where('state', '!=', OutboundOrder::STATE_FINISHED)->get();
        $this->performWarehouseHandleItems($orders);

        $bulkOrders = BulkOutboundOrder::where('state', '!=', BulkOutboundOrder::STATE_FINISHED)->get();
        $this->performWarehouseHandleItems($bulkOrders);

        $returnOrders = ReturnOrder::where('state', '!=', ReturnOrder::STATE_FINISHED)->get();
        $this->performWarehouseHandleItems($returnOrders);

        $returnEntries = ReturnPlanEntry::where('state', '!=', ReturnPlanEntry::STATE_CHECKED)->get();
        $this->performWarehouseHandleItems($returnEntries);

        $warehouseEntries = WarehouseEntry::where('state', '!=', WarehouseEntry::STATE_ON_SHELVES)->get();
        $this->performWarehouseHandleItems($warehouseEntries);

        $bulkWarehouseEntries = BulkWarehouseEntry::where('state', '!=', BulkWarehouseEntry::STATE_ON_SHELVES)->get();
        $this->performWarehouseHandleItems($bulkWarehouseEntries);
    }
}
