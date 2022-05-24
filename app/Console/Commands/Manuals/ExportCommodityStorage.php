<?php

namespace App\Console\Commands\Manuals;

use Illuminate\Console\Command;

class ExportCommodityStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'export:commodity-storage {--warehouseid=1} {--userid=0} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '导出小包产品所有库存';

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

        $userIds = [];
        $userIds = \App\User::whereIn('id', $userIds)->where('state', 'disabled')->get()->pluck('id')->all();
        $commodityIds = \App\Commodity::whereIn('user_id', $userIds)->get()->pluck('id')->all();

        $commodityBatch = \App\WarehousesStorageCommodity::whereIn('commodity_id', $commodityIds)->whereNull('released_at')->get();
        foreach ($commodityBatch as $key => $item) {
            if ($key == 0) {
                $this->line(implode(',', [
                    'ID',
                    'ContainerPID',
                    'ContainerID',
                    'WarehouseID',
                    'MountedCount',
                    'CommodityID',
                    'SKU',
                    'Barcode',
                    'UserID'
                ]));
            }

            $commodity = \App\Commodity::find($item->commodity_id);

            $this->line(implode(',', [
                $item->id,
                $item->container_id,
                $item->warehouse_id,
                $item->mounted_count,
                $item->commodity_id,
                $commodity->SKU,
                $commodity->barCode,
                $item->user_id,
            ]));
        }
    }
}
