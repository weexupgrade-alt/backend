<?php

namespace App\Console\Commands\Manuals\Export;

use Illuminate\Console\Command;

class ExportCommodityStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:export:commodity-storage {--agestart=-1}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '导出产品所有库存';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    private function getHeader()
    {
        $line = [
            'ID',
            'ContainerPID',
            'ContainerID',
            'WarehouseID',
            'MountedCount',
            'StorageArea',
            'CommodityID',
            'SKU',
            'Barcode',
            'UserID'
        ];

        if ($this->option('agestart') != -1) {
            $line[] = 'PutOnDays';
        }

        return implode(',', $line);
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
        // $userIds = \App\User::whereIn('id', $userIds)->where('state', 'disabled')->get()->pluck('id')->all();

        $commodityIds = \App\Commodity::whereIn('user_id', $userIds)->get()->pluck('id')->all();

        $commodityBatch = \App\WarehouseStorageBoxCommodity::whereIn('commodity_id', $commodityIds)->where('mounted_count', '>', 0)->get();
        foreach ($commodityBatch as $key => $item) {
            if ($key == 0) {
                $this->line($this->getHeader());
            }

            $box = \App\WarehouseStorageBox::where('id', $item->box_id)->first();
            $container = \App\WarehouseStorage::find($box->container_id);

            $area = '未知区域';
            if ($item->storage_area == 'rack') {
                $area = '流通区';
            } elseif ($item->storage_area == 'stack') {
                $area = '密集区';
            }

            $commodity = \App\Commodity::find($item->commodity_id);

            $out = [
                $item->id,
                $container->id,
                $container->join_container_id,
                $container->warehouse_id,
                $item->mounted_count,
                $area,
                $item->commodity_id,
                $commodity->SKU,
                $commodity->barCode,
                $commodity->user_id,
            ];

            if ($this->option('agestart') != -1) {
                $agestart = $this->option('agestart');
                $putOnDays = $item->putOnDays();

                // 低于最小库龄的库存跳过
                if ($putOnDays <= $agestart) {
                    continue;
                }

                $out[] = $putOnDays;
            }

            $this->line(implode(',', $out));
        }
    }
}
