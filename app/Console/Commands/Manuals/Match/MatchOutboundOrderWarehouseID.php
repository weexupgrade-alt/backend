<?php

namespace App\Console\Commands\Manuals\Match;

use Illuminate\Console\Command;
use App\Commodity;
use App\OutboundOrder;

class MatchOutboundOrderWarehouseID extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:match:outbound-order-warehouse-id
                            {--skip=0} {--limit=0} {--save=0} {--userid=0} {--pid=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '修复指定出库订单包含货物所属仓库与订单所属仓库不符';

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
        $query = OutboundOrder::query();

        if ($this->option('userid') != 0) {
            $query = $query->where('user_id', $this->option('userid'));
        }

        if ($this->option('pid') != 0) {
            $query = $query->where('id', $this->option('pid'));
        }

        if ($this->option('skip') != 0) {
            $query = $query->skip($this->option('skip'));
        }

        if ($this->option('limit') != 0) {
            $query = $query->take($this->option('limit'));
        }

        $orders = $query->get();

        \DB::transaction(function () use ($orders) {
            foreach ($orders as $order) {
                $warehouseId = $order->warehouse_id;

                foreach ($order->items as $item) {
                    $sku = $item->commodity->SKU;
                    $barCode = $item->commodity->barCode;

                    $commodity = Commodity::where('SKU', $sku)
                        ->where('barCode', $barCode)
                        ->where('warehouse_id', $warehouseId)
                        ->first();

                    //fix me: 商品表的 warehouse_id 已经废弃掉了，如果这个脚本还用到，那么下面的逻辑需要改 --@wuhuaji --2022-05-16
                    if ($item->commodity->warehouse_id == $warehouseId) {
                        continue;
                    }

                    //fix me: 商品表的 warehouse_id 已经废弃掉了，如果这个脚本还用到，那么下面的逻辑需要改 --@wuhuaji --2022-05-16
                    $this->line("-> 找到[{$item->commodity->id}]使用错误的仓库ID: {$item->commodity->warehouse_id}, 实际应为: {$warehouseId}");

                    if ($this->option('save') == 1) {
                        $item->commodity_id = $commodity->id;
                        $item->save();
                    }
                }
            }
        });
    }
}
