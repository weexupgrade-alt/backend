<?php

namespace App\Console\Commands\Sys\Warehouse3;

use App\Helper;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\Feishu;
use App\Services\Notify\NotifyServer;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use OSS\Model\Tag;

class CheckWarehouseStorageCommodity extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:check-warehouse3-storage-commodity';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '储位3.0检查储位和批次数据是否正常';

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
     */
    public function handle()
    {
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);

        $warehousesStorageTable = (new WarehouseStorage())->getTable();
        $warehousesStorageBoxCommoditiesTable = (new WarehouseStorageBoxCommodity())->getTable();
        $data = WarehouseStorage::query()
            ->withoutGlobalScope(DataTypeScope::class) // 这样不管是大宗还是小包储位，都可以查到
            ->selectRaw(
                "distinct {$warehousesStorageTable}.commodity_id,{$warehousesStorageTable}.container_id,{$warehousesStorageTable}.warehouse_id,{$warehousesStorageTable}.storage_area"
            )
            ->leftJoin("{$warehousesStorageBoxCommoditiesTable} as c", function ($join) use ($warehousesStorageTable) {
                $join->on(DB::raw("CAST({$warehousesStorageTable}.container_id AS BIGINT)"), '=', 'c.container_id')
                    ->on("{$warehousesStorageTable}.storage_area", '=', 'c.storage_area')
                    ->on("{$warehousesStorageTable}.warehouse_id", '=', 'c.warehouse_id')
                    ->whereNull("c.released_at")
                    ->whereNull("c.deleted_at")
                    ->where("c.mounted_count", '>', 0);
            })->whereNotNull("{$warehousesStorageTable}.commodity_id")
            ->whereNull("{$warehousesStorageTable}.release_at")
            ->whereRaw("{$warehousesStorageTable}.is_transport = false") // 需要排除掉 转运储位
            ->whereRaw(" {$warehousesStorageTable}.commodity_id <> c.commodity_id")
            ->get();
        $message = '脚本未检测到储位和批次商品数据不一致（正常）' . PHP_EOL;
        $isCommodityError = false;
        if ($data->isNotEmpty()) {
            $message = '脚本检测到储位和批次商品数据不一致（异常）: ' . PHP_EOL;
            $isCommodityError = true;
            $num = 1;
            foreach ($data as $val) {
                $checkCommodity = WarehouseStorageBoxCommodity::query()
                    ->withoutGlobalScope(DataTypeScope::class) // 这样不管是大宗还是小包储位，都可以查到
                    ->select('commodity_id')
                    ->where("container_id", $val->container_id)
                    ->where("warehouse_id", $val->warehouse_id)
                    ->where("storage_area", $val->storage_area)
                    ->where("mounted_count", '>', 0)
                    ->whereNull("released_at")
                    ->whereNull("deleted_at")
                    ->orderBy('commodity_id')
                    ->get();
                $message .= $num . '. 储位序号: ' . $val->container_id . ' 区域: ' . $val->storage_area . ' 仓库ID: ' . $val->warehouse_id;
                $message .= ' 储位表有商品ID: ' . $val->commodity_id;
                if ($checkCommodity->isNotEmpty()) {
                    $message .= ' 批次表有商品ID: ' . $checkCommodity->pluck('commodity_id')->join(",");
                }
                $message .= PHP_EOL;
                $num++;
            }
        }
        //有异常才发送飞书告警
        if ($isCommodityError) {
            NotifyServer::sendInfo($message, [
                Feishu::TAG_STORAGE
            ], Feishu::LEVEL_WARN);
        }
        $this->info($message);
        Helper::writeLog('check-warehouse3-storage-commodity', $message);
    }
}
