<?php

namespace App\Http\Controllers\Traits;

use App\BulkCommodity;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Traits\AdminCommoditiesController\IndexRequest;
use App\Http\Requests\Traits\AdminCommoditiesController\ShowRequest;
use App\Traits\Role;
use App\Traits\RoleUser;
use Illuminate\Http\Request;
use App\Services\ExcelWriter\CommodityWriter;
use App\Warehouse;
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

    public function index(IndexRequest $request)
    {
        $barCode = $request->input('barCode');
        $userId = $request->input('userId');
        $categoryId = $request->input('categoryId');
        $name = $request->input('name');
        $q = $request->input('q');
        $isEnabled = $request->input('isEnabled');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());

        $commoditiesQuery = $this->getResourceQuery()
            ->orderBy('created_at')
            ->orderBy('id');

        if ($this->getResourceModelName() == BulkCommodity::class) {
            $commoditiesQuery = $commoditiesQuery->select(DB::raw("*,
            (select COALESCE(SUM(total_mounted_count), 0) from v2_commodity_warehouses
            where v2_commodity_warehouses.commodity_id = v2_commodities.id
            and v2_commodity_warehouses.deleted_at IS NULL
            and v2_commodity_warehouses.warehouse_id = {$warehouseId}) as total_mounted_count"));

            // https://github.com/zipto/backend-app/issues/2758
            $specialWarehouse = Warehouse::byCode('ON1');
            /**
             * @psalm-suppress NoInterfaceProperties
             */
            if ($specialWarehouse && $warehouseId == $specialWarehouse->id && Auth::guard('admin')->user()->role->name == 'OPERATION_MANAGER') {
                // 获取ON1仓库的所有大宗头程、大宗订单、退仓订单，其中出现过的user_id；
                $bulkOutboundUserIds = \App\BulkOutboundOrder::select('user_id')
                    ->where('warehouse_id', $warehouseId)
                    ->distinct();

                $returnPlanUserIds = \App\ReturnPlanEntry::select('user_id')
                    ->where('warehouse_id', $warehouseId)
                    ->distinct()
                    ->union($bulkOutboundUserIds);

                $bulkWarehouseUserIds = \App\BulkWarehouseEntry::select('user_id')
                    ->where('warehouse_id', $warehouseId)
                    ->distinct()
                    ->union($returnPlanUserIds)
                    ->pluck('user_id');

                \App\Helper::writeLog('on1_operation_manager_bulk_warehouse_user_ids', [
                    'warehouse_id' => $warehouseId,
                    /**
                     * @psalm-suppress NoInterfaceProperties
                     */
                    'admin_role' => Auth::guard('admin')->user()->role->name,
                    /**
                     * @psalm-suppress NoInterfaceProperties
                     */
                    'admin_user_id' => Auth::guard('admin')->user()->id,
                    /**
                     * @psalm-suppress NoInterfaceProperties
                     */
                    'admin_user_name' => Auth::guard('admin')->user()->username,
                    'bulk_outbound_orders_user_ids' => $bulkOutboundUserIds->pluck('user_id'),
                    'union_return_plan_entries_user_ids' => $returnPlanUserIds->pluck('user_id'),
                    'union_bulk_warehouse_entries_user_ids' => $bulkWarehouseUserIds,
                ]);
                $commoditiesQuery = $commoditiesQuery->whereIn('user_id', $bulkWarehouseUserIds);
            }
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
                $commoditiesQuery = $commoditiesQuery->bySKU($queryBarCode);
            } else {
                $qBarCode = array_pop($queryBarCode);
                $commoditiesQuery = $commoditiesQuery->bySKU($qBarCode);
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
                $query->where('declareChineseName', $name)
                      ->orWhere('declareEnglishName', $name);
            });
        }

        if ($exportExcel) {
            if ($ids) {
                $commoditiesQuery->whereIn('id', explode(',', $ids));
            }

            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            return (new CommodityWriter(
                ['resources' => $commoditiesQuery->get(), 'warehouseId' => $warehouseId, 'warehouseCode' => $warehouse->code],
                $warehouse->code . '-' . \auth()->id() . '-产品列表.csv'
            ))->download();
        }

        $commodities = $commoditiesQuery->paginate(request('perPage', 50));

        return $this->response($commodities);
    }

    public function show($id, ShowRequest $request)
    {
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());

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
            $rules['SKU'][] = Rule::unique($this->getResourceModel()->getTable())->ignore($commodity->id)->where(function ($query) {
                return $query->where('data_type', 'commodity');
            });
        }
        if ($modelName == BulkCommodity::class) {
            $rules['barCode'][] = Rule::unique($this->getResourceModel()->getTable())->ignore($commodity->id)->where(function ($query) {
                return $query->where('data_type', 'bulk_commodity');
            });

            // 如果是特殊管理员，且修改了SKU
            if (RoleUser::isSpecialAdmin() && $request->input('SKU') && $request->input('SKU') != $commodity->SKU) {
                $rules['SKU'][] = Rule::unique($this->getResourceModel()->getTable())->ignore($commodity->id)->where(function ($query) {
                    return $query->where('data_type', 'bulk_commodity');
                });
            }
        }

        // 兼容历史数据，历史长度小于5的仍然可以提交
        if (strlen($commodity->barCode) < 5) {
            $rules['barCode'] = array_diff($rules['barCode'], ['min:5']);
        }
        if (strlen($commodity->SKU) < 5) {
            $rules['SKU'] = array_diff($rules['SKU'], ['min:5']);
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
