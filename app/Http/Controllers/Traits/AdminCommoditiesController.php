<?php

namespace App\Http\Controllers\Traits;

use App\BulkCommodity;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Traits\Role;
use App\Traits\RoleUser;
use Illuminate\Http\Request;
use App\Services\ExcelWriter\CommodityWriter;
use Auth;
use DB;
use Illuminate\Validation\Rule;

trait AdminCommoditiesController
{
    use ControllerHelpers;
    use ResponseJSON;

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
        $this->validate($request, [
            'userId' => 'integer',
        ]);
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
            and bulk_commodity_warehouses.warehouse_id = {$warehouseId}) as total_mounted_count"));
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
        } elseif ($isEnabled == 'false') {
            $commoditiesQuery = $commoditiesQuery->where('state', 'disabled');
        }

        if ($barCode) {
            $queryBarCode = explode(',', $barCode);

            if (count($queryBarCode) > 1) {
                $commoditiesQuery->where(function ($_query) use ($queryBarCode) {
                    $_query->whereIn('SKU', $queryBarCode)->orWhereIn('barCode', $queryBarCode);
                });
            } else {
                $qBarCode = array_pop($queryBarCode);
                $commoditiesQuery->where(function ($_query) use ($qBarCode) {
                    $_query->where('SKU', 'like', '%' . $qBarCode . '%')->orWhere('barCode', 'like', '%' . $qBarCode . '%');
                });
            }
        }

        if ($userId) {
            $commoditiesQuery = $commoditiesQuery->where('user_id', $userId);
        }

        if ($categoryId) {
            $commoditiesQuery = $commoditiesQuery->where('category_id', $categoryId);
        }

        if ($name) {
            $commoditiesQuery = $commoditiesQuery->where(function ($query) use ($name) {
                $query->where('declareChineseName', 'like', '%' . $name . '%')
                      ->orWhere('declareEnglishName', 'like', '%' . $name . '%');
            });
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
            $commodity->total_mounted_count = $commodity->warehouseMountedCountRealTime($warehouseId);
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

            // 如果是特殊管理员，且修改了SKU
            if (RoleUser::isSpecialAdmin() && $request->input('SKU') && $request->input('SKU') != $commodity->SKU) {
                $rules['SKU'] = Rule::unique($this->getResourceModel()->getTable())->ignore($commodity->id);
            }
        }

        $this->validate($request, $rules);

        $data = $request->all();
        $errorMessage = null;

        $image = $request->input('image');
        if ($image) {
            if (
                starts_with($image, 'bulk-commodities/') ||
                starts_with($image, 'images/') ||
                starts_with($image, 'commodities/')
            ) {
                //pass
            } else {
                if ($this->getResourceModelName() == BulkCommodity::class) {
                    return $this->response([], 'Image url must starts with bulk-commodities/', 422);
                }
                return $this->response([], 'Image url must starts with commodities/', 422);
            }
        }

        try {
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
