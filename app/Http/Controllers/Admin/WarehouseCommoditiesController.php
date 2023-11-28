<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\CommodityWarehouse;
use App\Helper;
use App\OutboundOrder;
use App\Services\BusinessEvents\BusinessEventsContainer;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\ExcelWriter\WarehouseCommodityWriter;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use DB;
use Illuminate\Http\Request;

class WarehouseCommoditiesController extends BaseController
{
    // 转移库存
    public function transfer($id, Request $request)
    {
        $newContainerId = $request->input('containerId');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $newContainer = WarehousesStorage::where('container_id', $newContainerId)
            ->where("warehouse_id", $warehouseId)
            ->first();

        if (is_null($newContainer)) {
            return $this->response([], '库位' . $newContainerId . '不存在', 422);
        }

        if (!is_null($newContainer->commodity_id)) {
            return $this->response([], '库位' . $newContainerId . '不为空', 422);
        }

        $container = WarehousesStorage::where('container_id', $id)
            ->where("warehouse_id", $warehouseId)
            ->first();

        if (is_null($container->commodity_id)) {
            return $this->response([], '库位' . $container->container_id . '为空', 422);
        }

        \DB::transaction(function () use ($container, $newContainer, $warehouseId) {
            $commodityId = $container->commodity_id;
            $newContainer->commodity_id = $commodityId;
            $newContainer->save();

            // 记录占用储位信息待复检请求使用
            $data = [
                'id' => $newContainer->id,
            ];
            BusinessEventsContainer::addCommodityHold($data);

            //通知dispatch-service储位已占用
            $service = app('dispatch_service');
            $service->commodityStorageHold($warehouseId, $commodityId, $newContainer->container_id);

            //更新旧储位库存到新储位
            $storageCommodites = WarehousesStorageCommodity::where('container_id', $container->container_id)
                ->whereNull('released_at')
                ->where("warehouse_id", $warehouseId)
                ->get();

            foreach ($storageCommodites as $item) {
                $item->container_id = $newContainer->container_id;
                $item->warehouse_id = $newContainer->warehouse_id;
                $item->save();
            }

            $container->commodity_id = null;
            $container->save();

            //记录释放储位信息待复检请求使用
            $data = [
                'id' => $container->id,
            ];
            BusinessEventsContainer::addCommodityReleases($data);
            //通知dispatch service释放储位
            $service = app('dispatch_service');
            $service->commodityStorageTouch($container->id, $container->warehouse_id, $container->container_id);

            Helper::WriteLog('commodity-storage-trans', "[commodityId] : {$commodityId}, [oldWarehouse] : {$container->warehouse_id}, [oldContainer] : {$container->container_id},[newWarehouse] : {$newContainer->warehouse_id}, [newContainer] : {$newContainer->container_id}");
        });

        return $this->response();
    }

    /**
     * Host获取仓库列表接口
     * @author taiguangyin
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $this->validate($request, [
            'userId' => 'integer',
            'search.containerId' => 'integer',
        ]);
        $barCode     = $request->input('barCode');
        $isEnabled = $request->input('enabled');
        $exportExcel = $request->input('exportExcel', false);
        $chineseName = $request->input('chineseName');
        $englishName = $request->input('englishName');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $perPage     = $request->input('perPage', 20);
        $page        = $request->input('page', 1);
        $userId      = $request->input('user_id');
        $search      = $request->input('search');
        $storageArea = $request->input('storage_area');
        $containerId = $request->input('container_id', null);
        $orderBy   = $request->input('orderBy');
        $orderDir   = $request->input('orderDir');

        $baseSqlData = [];
        $totalSqlData = [];

        $viewSql = "(
        SELECT warehouse_id,commodity_id,sum(mounted_count) AS total FROM warehouses_storage_commodities where deleted_at is null GROUP BY warehouse_id, commodity_id
        union
        select warehouse_entries.warehouse_id,warehouse_entry_box_items.commodity_id,0
                from warehouse_entry_box_items
                         left join warehouse_entry_boxes on warehouse_entry_boxes.id = warehouse_entry_box_items.box_id
                         left join warehouse_entries on warehouse_entries.id = warehouse_entry_boxes.entry_id
                  and warehouse_entries.state = 'shipping'
                  and warehouse_entries.deleted_at IS NULL
                  and warehouse_entries.warehouse_id = {$warehouseId}
                  and warehouse_entry_box_items.commodity_id not in(
                  	select distinct commodity_id from warehouses_storage_commodities where warehouse_id={$warehouseId}
                  )
                group by warehouse_entry_box_items.commodity_id,warehouse_entries.warehouse_id
        ) as a";
        if ($containerId || $storageArea) {
            $where = "";
            if ($containerId) {
                $where = " and commodity_id in (select commodity_id from warehouses_storage_commodities where warehouse_id = $warehouseId and container_id = $containerId and released_at is null)";
            }
            if ($storageArea) {
                $where .= " and commodity_id in (select commodity_id from warehouses_storage_commodities where warehouse_id = $warehouseId and storage_area = '$storageArea' and released_at is null)";
            }
            $viewSql =
            "(
                SELECT warehouse_id,commodity_id,sum(mounted_count) AS total FROM warehouses_storage_commodities where deleted_at is null {$where} GROUP BY warehouse_id, commodity_id
             ) as a";
        }

        $baseSql  = "SELECT a.warehouse_id,a.total as in_stock_count,c.sorting_count,b.created_at,b.id,b.\"SKU\",b.\"barCode\",b.\"declareEnglishName\",b.\"declareChineseName\",b.state,b.user_id FROM  commodities b"
             . " left join " . $viewSql . " on a.commodity_id=b.id left join commodity_warehouses c on a.commodity_id=c.commodity_id and c.warehouse_id=a.warehouse_id"
            . " where b.deleted_at is null";

        $totalSql = "SELECT count(*) as total FROM commodities b inner join " . $viewSql . " on a.commodity_id=b.id where b.deleted_at is null";


        if ($userId) {
            $baseSql .= " and b.user_id=" . $userId ;
            $totalSql .= " and b.user_id=" . $userId ;
        }

        if ($barCode) {
            $queryBarCodes = explode(',', $barCode);

            if (count($queryBarCodes) > 1) {
                // 在这里要拼接？， 有多少个数据就拼接多少？
                $tempSql = '(';
                foreach ($queryBarCodes as $value) {
                    $tempSql .= '?,';
                }
                $tempSql = rtrim($tempSql, ',');
                $tempSql .= ')';

                $baseSql .= " and (b.\"SKU\" in " . $tempSql . " or b.\"barCode\" in " . $tempSql . ")";
                foreach ($queryBarCodes as $item) {
                    $baseSqlData[] = $item;
                }
                foreach ($queryBarCodes as $item) {
                    $baseSqlData[] = $item;
                }

                $totalSql .= " and (b.\"SKU\" in " . $tempSql . " or b.\"barCode\" in " . $tempSql . ")";
                foreach ($queryBarCodes as $item) {
                    $totalSqlData[] = $item;
                }
                foreach ($queryBarCodes as $item) {
                    $totalSqlData[] = $item;
                }
            } else {
                $qBarCode = '%' . array_pop($queryBarCodes) . '%';
                $baseSql  .= " and (b.\"SKU\" like ? or b.\"barCode\" like ?)";
                $baseSqlData[] = $qBarCode;
                $baseSqlData[] = $qBarCode;

                $totalSql .= " and (b.\"SKU\" like ? or b.\"barCode\" like ?)";
                $totalSqlData[] = $qBarCode;
                $totalSqlData[] = $qBarCode;
            }
        }

        if ($warehouseId) {
            $baseSql .= " and a.warehouse_id=" . $warehouseId ;
            $totalSql .= " and a.warehouse_id=" . $warehouseId ;
        }


        if ($chineseName) {
            $baseSql .= " and a.\"declareChineseName\" like '%" . $chineseName . "%'" ;
        }

        if ($englishName) {
            $baseSql .= " and a.\"declareEnglishName\" like '%" . $englishName . "%'" ;
        }

        if ($isEnabled) {
            $state = "enabled";
            if ($isEnabled != "true") {
                $state = "disabled";
            }

            $baseSql .= " and b.state='" . $state . "'";
            $totalSql .= " and b.state='" . $state . "'" ;
        }


        if ($orderBy == 'in_stock_count') {
            if ($orderDir == 'desc') {
                $baseSql .= " order by a.total desc";
            } else {
                $baseSql .= " order by a.total";
            }
        } else {
            $baseSql .= " order by b.id desc";
        }

        if (!$exportExcel) {
            $count = ($page - 1) * $perPage;
            $baseSql .= " limit " . $perPage . " OFFSET " . $count;
        }

        $result = DB::select($baseSql, $baseSqlData);
        $total = DB::select($totalSql, $totalSqlData);
        if ($total) {
            $total = $total[0]->total;
        } else {
            $total = 0;
        }

        // 计算 need_count, sorting_count 即为当前占用数量
        $need_counts = CommodityWarehouse::where('warehouse_id', $warehouseId)
            ->whereIn('commodity_id', array_column($result, 'id'))
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item->sorting_count];
            })->toArray();

        // 计算 shipping_count
        $shipping_counts = DB::select(
            "select warehouse_entry_box_items.commodity_id,SUM(count) as shipping_count
                from warehouse_entry_box_items
                         left join warehouse_entry_boxes on warehouse_entry_boxes.id = warehouse_entry_box_items.box_id
                         left join warehouse_entries on warehouse_entries.id = warehouse_entry_boxes.entry_id
                where warehouse_entries.state = 'shipping'
                  and warehouse_entries.deleted_at IS NULL
                  and warehouse_entries.warehouse_id = {$warehouseId}
                group by warehouse_entry_box_items.commodity_id;"
        );

        $shipping_counts = array_column($shipping_counts, 'shipping_count', "commodity_id");
        foreach ($result as $item) {
            $item->need_count     = key_exists($item->id, $need_counts) ? $need_counts[$item->id] : 0;
            $item->shipping_count = key_exists($item->id, $shipping_counts) ? $shipping_counts[$item->id] : 0;
            $item->commodity_id = $item->id;

            $rackContainer = WarehousesStorage::where([
                'commodity_id' => $item->id,
                'warehouse_id' => $warehouseId,
                'storage_area' => Warehouse::AREA_RACK,
            ])->first();
            $item->has_container_rack = (bool)$rackContainer;
            $item->container_rack = $rackContainer;
            $item->has_container_stack = (bool)WarehousesStorage::where([
                'commodity_id' => $item->id,
                'warehouse_id' => $warehouseId,
                'storage_area' => Warehouse::AREA_STACK,
            ])->first();
        }

        if ($exportExcel) {
            return (new WarehouseCommodityWriter(
                ['resources' => $result, 'warehouseId' => $warehouseId],
                '仓库库存列表.csv'
            ))->download();
        }

        return $this->response(["data" => ["data" => $result,"total" => $total]]);
    }


    /**
     * 获取商品库存批次信息
     * @author taiguangyin
     * @return \Illuminate\Http\JsonResponse
     */
    public function batch($id, Request $request)
    {
        if (empty($id)) {
            return $this->response([], '商品ID必传', 400);
        }

        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $userId =  $request->input('userId');

        $query = WarehousesStorageCommodity::query()
            ->where('commodity_id', $id)
            ->where('warehouse_id', $warehouseId);
        if ($userId) {
            $query->where('user_id', $userId);
        }

        $resources = $query->paginate(request('perPage', 20));

        foreach ($resources as $item) {
            // 计算库龄
            $item->storage_age =  $item->putOnDays();
        }

        return $this->response($resources);
    }

    public function containers()
    {
        $commodityId = request('commodity_id');
        if (empty($commodityId)) {
            return $this->response([], '商品ID必传', 400);
        }
        $warehouseId = request('warehouseId', Commodity::currentWarehouse());
        // 获取储位信息
        $containers = WarehousesStorage::query()
            ->where('commodity_id', $commodityId)->where('warehouse_id', $warehouseId)
            ->get()->groupBy('storage_area');
        $data = [
            'container_rack' => isset($containers[Warehouse::AREA_RACK]) ? $containers[Warehouse::AREA_RACK]->first() : null,
            'container_stack' => isset($containers[Warehouse::AREA_STACK]) ? $containers[Warehouse::AREA_STACK] : null,
        ];
        return $this->response($data);
    }

    /**
     * @param $id
     * 修改储位信息，供修改最大容量使用
     */
    public function updateContainer(Request $request, $id)
    {
        $this->validate($request, [
            'maxcount' => 'required|integer',
        ]);
        /** @var WarehousesStorage|null $container */
        $container = WarehousesStorage::find($id);
        if (empty($container)) {
            return $this->response([], '储位不存在', 400);
        }
        $maxCount = $request->input('maxcount');
        $currentMountedCount = $container->getTotalMountedCountAttribute();
        if ($maxCount < $currentMountedCount) {
            return $this->response([], '最大容量不能小于当前库存:' . $currentMountedCount, 400);
        }
        $container->update([
            'maxcount' => $maxCount,
            'is_full' => $currentMountedCount >= $maxCount
        ]);
        // 如果储位被占据，那么修改最大容量后，需要看这个商品是否有某些订单可以由 【超过储位最大容量】变为【等待补货】
        if ($container->commodity != null) {
            BusinessEventsInventory::availableIncreaseEvent(
                $container->commodity->user_id,
                $container->warehouse_id,
                $container->commodity->id,
                OutboundOrder::class,
                0
            );
        }
        return $this->response();
    }
}
