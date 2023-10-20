<?php

namespace App\Console\Commands\Sys\Warehouse3;

use App\Helper;
use App\WarehousesStorage;
use Illuminate\Console\Command;
use App\Services\Notify\NotifyServer;
use App\Warehouse;

class CheckWarehouseStorageRack extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:check-warehouse-storage-rack';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检查每个商品是否只占用一个流通区储位';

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
     * @return int
     */
    public function handle()
    {
        $data = WarehousesStorage::selectRaw('count(*) as count,commodity_id,storage_area,warehouse_id')
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNotNull('commodity_id')
            ->whereNull('release_at')
            ->groupBy('commodity_id', 'storage_area', 'warehouse_id')
            ->havingRaw('count(*) > ?', [1])
            ->get();
        Helper::writeLog('check-warehouse-storage-rack', json_encode($data));
        $message = '脚本未检测到商品占用多个流通区储位情况';
        if ($data->isNotEmpty()) {
            $message = '脚本检测到存在商品占用多个流通区储位: ' . PHP_EOL;
            foreach ($data as $val) {
                $message .= '占用流通区储位数量: ' . $val->count . ' 产品ID: ' . $val->commodity_id . ' 仓库ID: ' . $val->warehouse_id . PHP_EOL;
            }
        }
        NotifyServer::sendInfo($message);
        $this->info($message);
    }
}
