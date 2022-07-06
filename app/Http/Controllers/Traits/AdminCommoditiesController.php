<?php

namespace App\Http\Controllers\Traits;

use App\BulkCommodity;
use App\Commodity;
use App\Exceptions\LogicException;
use Illuminate\Http\Request;
use App\Services\ExcelWriter\CommodityWriter;
use Auth;
use DB;
use Illuminate\Validation\Rule;

trait AdminCommoditiesController
{
    use ControllerHelpers, ResponseJSON;

    public function __construct()
    {
        parent::__construct();
        view()->share('routeNameSpace', $this->routeNameSpace());
        view()->share('model', $this->getResourceModel());
        view()->share('className', $this->getResourceModelName());
    }

    protected function getResourceModelName()
    {
        return Commodity::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.commodities';
    }

    public function index(Request $request)
    {
        $barCode = $request->input('barCode');
        $userId = $request->input('userId');
        $categoryId = $request->input('categoryId');
        $name = $request->input('name');
        $q = $request->input('q');
        $isEnabled = $request->input('isEnabled');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $commoditiesQuery = $this->getResourceQuery()->orderBy('id');

        if ($this->getResourceModelName() == BulkCommodity::class) {
            $commoditiesQuery = $commoditiesQuery->select(DB::raw("*,
            (select COALESCE(SUM(total_mounted_count), 0) from bulk_commodity_warehouses
            where bulk_commodity_warehouses.commodity_id = bulk_commodities.id
            and bulk_commodity_warehouses.deleted_at IS NULL
            and bulk_commodity_warehouses.warehouse_id = {$warehouseId}) as total_mounted_count")); //TODO STC 要前端改名
        }

        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        if ($q) {
            list($field, $search) = explode('|', $q);

            if ($request->ajax() && $field && $search) {
                $commoditiesQuery = $commoditiesQuery->withoutGlobalScope(
                    \App\Scopes\DataAccessScope::class
                );
            }

            $commoditiesQuery = $commoditiesQuery->where($field, $search);
        }

        if ($isEnabled == 'true') {
            $commoditiesQuery = $commoditiesQuery->where('state', 'enabled');
        } else if ($isEnabled == 'false') {
            $commoditiesQuery = $commoditiesQuery->where('state', 'disabled');
        }

        if ($barCode) {
            $commoditiesQuery = $commoditiesQuery->bySKU($barCode);
        }

        if ($userId) {
            $commoditiesQuery = $commoditiesQuery->where('user_id', $userId);
        }

        if ($categoryId) {
            $commoditiesQuery = $commoditiesQuery->where('category_id', $categoryId);
        }

        if ($name) {
            $commoditiesQuery = $commoditiesQuery->where('declareChineseName', 'like', '%' . $name . '%')->orWhere('declareEnglishName', 'like', '%' . $name . '%');
        }

        if ($exportExcel) {
            if ($ids) {
                $commoditiesQuery->whereIn('id', explode(',', $ids));
            }

            return (new CommodityWriter(
                ['resources' => $commoditiesQuery->get(), 'warehouseId' => $warehouseId],
                Auth::user()->id . '产品列表.csv'
            ))->download();
        }

        $commodities = $commoditiesQuery->paginate(request('perPage', 50));

        return $this->response($commodities);
    }

    public function show($id, Request $request)
    {
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $commodity = $this->findResourceById($id);
        if ($this->getResourceModelName() == BulkCommodity::class) {
            $commodity->total_mounted_count = $commodity->warehouseMountedCount($warehouseId);
        }

        return $this->response($commodity);
    }

    public function update($id, Request $request)
    {
        $commodity = $this->findResourceById($id);
        $modelName = $this->getResourceModelName();
        $rules = $this->getResourceModel()::$rules;
        if ($modelName == Commodity::class) {
            $rules['SKU'] = Rule::unique($this->getResourceModel()->getTable())->ignore($commodity->id);
        }
        if ($modelName == BulkCommodity::class) {
            $rules['barCode'] = Rule::unique($this->getResourceModel()->getTable())->ignore($commodity->id);
        }

        $this->validate($request, $rules);

        $data = $request->all();
        $errorMessage = null;

        $image = $request->input('image');
        if ($image) {
            if ($this->getResourceModelName() == BulkCommodity::class && !starts_with($image, 'bulk-commodities/') && !starts_with($image, 'images/')) {
                return $this->response([], 'Image url must starts with bulk-commodities/', 422);
            }
            if ($this->getResourceModelName() == Commodity::class && !starts_with($image, 'commodities/') && !starts_with($image, 'images/')) {
                return $this->response([], 'Image url must starts with commodities/', 422);
            }
        }

        try {
            /*$newStorageCount = $request->input('storage_count');

            if (!is_null($newStorageCount)) {
                $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
                $mountedCount = $commodity->storageItems()->whereHas('box.container', function ($q) use ($warehouseId) {
                    $q->where('warehouse_id', $warehouseId);
                })->sum('mounted_count');

                if ($newStorageCount < $mountedCount) {
                    throw new LogicException("新库存为{$newStorageCount}, 小于储位记录总库存{$mountedCount}, 修改失败");
                }

                $warehouse = $commodity->warehouses()
                    ->where('warehouse_id', $warehouseId)
                    ->lockForUpdate()
                    ->first();
                $warehouse->total_mounted_count = $newStorageCount;
                $warehouse->save();
            }*/

            $commodity->update($data);
        } catch (LogicException $ex) {
            $errorMessage = $ex->getMessage();
        }

        if ($errorMessage) {
            return $this->response(['redirect' => $this->routeNameSpace() . '.index'], $errorMessage, 400);
        }

        return $this->response(['redirect' => $this->routeNameSpace() . '.index']);
    }
}
