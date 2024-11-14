<?php

namespace App\Console\Commands\Sys\Warehouse3;

use App\Helper;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\Feishu;
use App\Services\Notify\NotifyServer;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use Illuminate\Console\Command;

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
    protected $description = '储位3.0检查储位异常情况：1、一个商品是否占用多个流通区储位。2、一个储位是否被多个商品占用。3、商品发货区域和占据储位不一致情况';

    /**
     * Create a new command instance.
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

        $isCommodityError = false;
        $isContainerError = false;
        $isRackError = false;
        $isStackError = false;
        //一个商品是否占用多个流通区储位
        $data = WarehousesStorage::query()
            ->withoutGlobalScope(DataTypeScope::class) // 这样不管是大宗还是小包储位，都可以查到
            ->selectRaw('count(*) as count,commodity_id,storage_area,warehouse_id')
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNotNull('commodity_id')
            ->whereNull('release_at')
            ->groupBy('commodity_id', 'storage_area', 'warehouse_id')
            ->havingRaw('count(*) > ?', [1])
            ->get();
        Helper::writeLog('check-warehouse-storage-rack', "检查一个商品是否占用多个流通区储位：" . json_encode($data->toArray()));
        $message = '脚本未检测到商品有占用多个流通区储位情况（正常）' . PHP_EOL;
        if ($data->isNotEmpty()) {
            $isCommodityError = true;
            $message = '脚本检测到存在商品占用多个流通区储位（异常）: ' . PHP_EOL;
            $num = 1;
            foreach ($data as $val) {
                $message .= $num . '. 占用流通区储位数量: ' . $val->count . ' 产品ID: ' . $val->commodity_id . ' 仓库ID: ' . $val->warehouse_id . PHP_EOL;
                $num++;
            }
        }

        //一个储位是否被多个商品占用
        $data = WarehousesStorage::query()
            ->withoutGlobalScope(DataTypeScope::class) // 这样不管是大宗还是小包储位，都可以查到
            ->selectRaw('count(*) as count,container_id,storage_area,warehouse_id')
            ->whereNotNull('commodity_id')
            ->whereNull('release_at')
            ->groupBy('container_id', "storage_area", 'warehouse_id')
            ->havingRaw('count(*) > ?', [1])
            ->get();
        Helper::writeLog('check-warehouse-storage-rack', "检查一个储位是否被多个商品占用：" . json_encode($data->toArray()));
        $containerMessage = '脚本未检测到储位被多个商品占用情况（正常）' . PHP_EOL;
        if ($data->isNotEmpty()) {
            $isContainerError = true;
            $containerMessage = '脚本检测到存在储位被多个商品占用（异常）: ' . PHP_EOL;
            $num = 1;
            foreach ($data as $val) {
                $containerMessage .= $num . '. 占用数量: ' . $val->count . ' 储位序号: ' . $val->container_id;
                $containerMessage .= ' 仓库ID: ' . $val->warehouse_id . ' 区域：' . $val->storage_area . PHP_EOL;
                $num++;
            }
        }

        //商品发货区域和占据储位不一致情况
        $areasMessage = "脚本未检测到商品发货区域和占据储位不一致情况（正常）" . PHP_EOL;
        $arckCheckMsg = $this->checkAreaAndStorageAreaDiff(Warehouse::AREA_RACK);
        $stackCheckMsg = $this->checkAreaAndStorageAreaDiff(Warehouse::AREA_STACK);
        if ($arckCheckMsg || $stackCheckMsg) {
            if ($arckCheckMsg) {
                $isRackError = true;
            }
            if ($stackCheckMsg) {
                $isStackError = true;
            }
            $areasMessage = $arckCheckMsg . $stackCheckMsg;
        }

        $message = $message . $containerMessage . $areasMessage;
        //有异常才发送飞书告警
        if ($isCommodityError || $isContainerError || $isRackError || $isStackError) {
            NotifyServer::sendInfo($message, [
                Feishu::TAG_STORAGE
            ], Feishu::LEVEL_WARN);
        }
        $this->info($message);
        Helper::writeLog('check-warehouse-storage-rack', $message);
    }

    /**
     * @param string $area 发货区域
     * @return string
     */
    private function checkAreaAndStorageAreaDiff(string $area = Warehouse::AREA_RACK)
    {
        $areasMessage = $otherArea = $errTitle = "";
        if ($area == Warehouse::AREA_RACK) {
            $otherArea = Warehouse::AREA_STACK;
            $errTitle = '发货区域为流通区，无流通区储位但有密集区储位占用';
        } else {
            $otherArea = Warehouse::AREA_RACK;
            $errTitle = '发货区域为密集区，无密集区储位但有流通区储位占用';
        }
        $warehouseStorageTable = (new WarehousesStorage())->getTable();
        $list = WarehouseCommoditiesArea::query()
            ->selectRaw(
                'distinct "warehouses_commodities_areas".commodity_id, "warehouses_commodities_areas".warehouse_id,"warehouses_commodities_areas".storage_area'
            )->leftJoin("{$warehouseStorageTable} as w", function ($join) {
                $join->on('w.commodity_id', '=', 'warehouses_commodities_areas.commodity_id')
                    ->on('w.warehouse_id', '=', 'warehouses_commodities_areas.warehouse_id')
                    ->on('w.storage_area', '=', 'warehouses_commodities_areas.storage_area');
            })->rightJoin("{$warehouseStorageTable} as ws", function ($join) use ($otherArea) {
                $join->on('ws.commodity_id', '=', 'warehouses_commodities_areas.commodity_id')
                    ->on('ws.warehouse_id', '=', 'warehouses_commodities_areas.warehouse_id')
                    ->where('ws.storage_area', '=', $otherArea);
            })->where('warehouses_commodities_areas.storage_area', $area)
            ->whereNull("w.id")->get();

        Helper::writeLog('check-warehouse-storage-rack', "检查商品发货区域和占据储位不一致情况({$errTitle})：" . json_encode($list->toArray()));

        if ($list->isNotEmpty()) {
            $areasMessage = "检测到商品发货区域和占据储位不一致情况（异常）：{$errTitle}" . PHP_EOL;
            foreach ($list as $item) {
                $storageInfo = WarehousesStorage::query()
                    ->withoutGlobalScope(DataTypeScope::class) // 这样不管是大宗还是小包储位，都可以查到
                    ->selectRaw('count(*) as count,commodity_id,storage_area,warehouse_id')
                    ->where("commodity_id", $item->commodity_id)
                    ->where("warehouse_id", $item->warehouse_id)
                    ->groupBy('commodity_id', 'storage_area', 'warehouse_id')
                    ->first();
                $num = 1;
                if ($storageInfo) {
                    $areasMessage .= $num . '. 产品ID: ' . $storageInfo->commodity_id . ' 仓库ID: ' . $storageInfo->warehouse_id . ' 区域：' . $storageInfo->storage_area;
                    /**
                     * @psalm-suppress UndefinedMagicPropertyFetch
                     */
                    $areasMessage .= ' 占用数量：' . $storageInfo->count . PHP_EOL;
                    $num++;
                }
            }
        }
        return $areasMessage;
    }
}
