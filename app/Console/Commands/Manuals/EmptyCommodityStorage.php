<?php

namespace App\Console\Commands\Manuals;

use App\Providers\AppServiceProvider;
use Illuminate\Console\Command;
use App\User;
use App\Warehouse;

class EmptyCommodityStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'empty:commodity-storage {--warehouseid=0} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '清空小包产品所有库存';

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
        $userIds = $this->option('userid');

        $commodityIds = [
            6175,
            6176,
            12448,
            12456,
            12470,
            12471,
            12475,
            12478,
            12482,
            12490,
            12922,
            12933,
            12937,
            12938,
            12939,
            13240,
            13246,
            13247,
            13350,
            13413,
            13513,
            13613,
            15244,
            15493,
            19061,
            19063,
            19101,
            19102,
            103999,
            104008,
            104011,
            122562,
            122563,
            122565,
            122566,
            122867,
            122936,
            124218,
            124219,
            124220,
            124222,
            124223,
            124527,
            124528,
            126924,
            126925,
            128021,
            128022,
            128023,
        ];

        foreach ($commodityIds as $commodityId) {
            $warehouseIds = Warehouse::columnList('id');
            if ($this->option('warehouseid') != 0) {
                $warehouseIds = [$this->option('warehouseid')];
            }

            foreach ($warehouseIds as $warehouseId) {
                $storages = \App\WarehousesStorageCommodity::where('warehouse_id', $warehouseId)->where('commodity_id', $commodityId)->get();
                $this->line($commodityId . '[' . $warehouseId . ']' . ' find ' . count($storages) . '...');

                foreach ($storages as $storage) {
                    $storage->mounted_count = 0;
                    $storage->save();
                    $storage->tryRelease();
                    $this->line(json_encode($storage) . ' released...');

                    $container = $storage->container;
                    $container->tryRelease();
                }
            }
        }

        AppServiceProvider::appBusinessEnd();
    }
}
