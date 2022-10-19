<?php

namespace App\Console\Commands\Manuals;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\InventoryLog;
use App\OutboundOrder;
use App\Services\Sales\WalmartService;
use App\Services\Sales\WayfairService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use League\Csv\Reader;
use App\Exceptions\LogicException;
use Exception;

class Handle82793BulkWarehousePutAway extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'handle:82793:bulk-warehouse-putaway';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '手动给82793头程上架';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        ini_set('memory_limit', '8G');

        $containers = [
            ["MAGU5413927", "05/08/2022"],
        ];

        foreach ($containers as $container) {
            try {
                $this->line('====> ' . json_encode($container));
                $tracking = $container[0];
                $shoudPutAway = $container[1] != "";

                if (!$shoudPutAway) {
                    $this->line("====> No AI column...wont putaway...");
                    continue;
                }

                $entry = \App\BulkWarehouseEntry::where('user_id', 82793)
                    ->where('state', \App\BulkWarehouseEntry::STATE_SHIPPING)
                    ->where('warehouse_id', 2)
                    ->where('entry_type', 'partly')
                    ->where('trackingNumber', $tracking)
                    ->first();

                if (!$entry) {
                    $this->error('未找到对应的入库单，请核对');
                    continue;
                }

                // 货柜规格
                $containerStandard = null;
                // 是否有当场卸柜费
                $hasLiveUnloadingCharge = false;
                // 是否为卡车批次以及实到的卡板数（每个卡板包含多个箱子，每个卡板对应一个卡车储位）
                $isTruck = true;
                $arrivedTruckCount = 35;
                // 是否为转运，转运头程占据转运专用的箱子储位或卡车储位
                $isTransport = false;

                // [{id: 195355,count: 50,commodity_id: 86702,box_id: 191759}]
                // 实到的箱子以及货物（每20箱占据一个箱子储位）
                $boxItems = $entry->items;

                $labels = $entry->runCharge([$boxItems, $containerStandard, $isTruck, $arrivedTruckCount, $isTransport, $hasLiveUnloadingCharge]);
                $this->line(json_encode($labels));
            } catch (\Exception $exception) {
                $this->error($exception->getMessage());
            }
        }
    }
}
