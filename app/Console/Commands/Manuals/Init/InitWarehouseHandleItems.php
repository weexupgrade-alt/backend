<?php

namespace App\Console\Commands\Manuals\Init;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\Commodity;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\User;
use App\WarehouseEntry;
use App\WarehouseHandleItem;
use Illuminate\Console\Command;

class InitWarehouseHandleItems extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:init:warehouse-handle-items
                            {--step=0} {--skip=0} {--limit=0} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '初始化仓库数据筛选表';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    private function parseUsersAndCommodities($class, $p, $isBulk = false)
    {
        $query = new $class();

        if ($this->option("skip") != 0) {
            $query = $query->skip($this->option("skip"));
        }

        if ($this->option("limit") != 0) {
            $query = $query->take($this->option("limit"));
        }

        $result = $query->get();
        $count = 1;
        foreach ($result as $res) {
            $this->line("[" . $count . "/" . count($result) . "]Create User: " . $res->user_id . ", Warehouse " . $res->warehouse_id);

            WarehouseHandleItem::updateOrCreate([
                'handleable_id' => $res->user_id,
                'handleable_type' => User::class,
                'warehouse_id' => $res->warehouse_id,
                'permission' => 'admin.' . $p . '.users-access',
            ], [
                'handleable_id' => $res->user_id,
                'handleable_type' => User::class,
                'warehouse_id' => $res->warehouse_id,
                'permission' => 'admin.' . $p . '.users-access',
            ]);

            $items = [];
            if ($res->deliveries) {
                foreach ($res->deliveries as $delivery) {
                    $items = array_merge($items, $delivery->items->toArray());
                }
            } elseif ($res->items) {
                $items = $res->items;
            }

            foreach ($items as $item) {
                $item = (object) $item;
                $c = $isBulk ? BulkCommodity::class : Commodity::class;
                $d = $isBulk ? '.bulk-commodities-access' : '.commodities-access';
                if (!$item->commodity) {
                    continue;
                }

                if ($isBulk) {
                    $this->line("Create BulkCommodity: " . $item->id);
                } else {
                    $this->line("Create Commodity: " . $item->id);
                }

                WarehouseHandleItem::updateOrCreate([
                    'handleable_id' => $item->commodity_id,
                    'handleable_type' => $c,
                    'warehouse_id' => $res->warehouse_id,
                    'permission' => 'admin.' . $p . $d,
                ], [
                    'handleable_id' => $item->commodity_id,
                    'handleable_type' => $c,
                    'warehouse_id' => $res->warehouse_id,
                    'permission' => 'admin.' . $p . $d,
                ]);
            }

            $count++;
        }
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $this->line("Start....." . $this->option("step"));
        if ($this->option("step") == 1) {
            $this->parseUsersAndCommodities(WarehouseEntry::class, 'warehouse-entries');
        }

        if ($this->option("step") == 2) {
            $this->parseUsersAndCommodities(OutboundOrder::class, 'outbound-orders');
        }

        if ($this->option("step") == 3) {
            $this->parseUsersAndCommodities(ReturnOrder::class, 'return-orders');
        }

        if ($this->option("step") == 4) {
            $this->parseUsersAndCommodities(BulkWarehouseEntry::class, 'bulk-warehouse-entries', true);
        }

        if ($this->option("step") == 5) {
            $this->parseUsersAndCommodities(BulkOutboundOrder::class, 'bulk-outbound-orders', true);
        }

        if ($this->option("step") == 6) {
            $this->parseUsersAndCommodities(ReturnPlanEntry::class, 'return-plan-entries', true);
        }
    }
}
