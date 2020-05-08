<?php

namespace App\Http\Controllers\Traits;

use App\BulkCommodity;
use App\Commodity;
use App\Exceptions\LogicException;
use App\ReturnPlanEntryBoxItem;
use Illuminate\Http\Request;
use App\Http\Requests\CommodityRequest;
use App\Services\ExcelWriter\CommodityWriter;
use Excel;
use Auth;
use Illuminate\Validation\Rule;

trait AdminCommoditiesController
{
    use ControllerHelpers;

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
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $commoditiesQuery = $this->getResourceQuery()->orderBy('id');

        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        if ($q) {
            list($field, $search) = explode('|', $q);
            $commoditiesQuery = $commoditiesQuery->where($field, $search);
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

        $commodities = $commoditiesQuery->paginate(50);

        $data =  compact(
            'commodities',
            'barCode',
            'userId',
            'categoryId',
            'name',
            'warehouseId'
        );

        if ($request->ajax()) {
            return response()->json($commodities);
        }

        return view('admin.commodities.index', $data);
    }

    public function edit($id)
    {
        $commodity = $this->findResourceById($id);
        return view('admin.commodities.edit', compact('commodity'));
    }

    public function show($id)
    {
        $commodity = $this->findResourceById($id);
        return view('admin.commodities.show', compact('commodity'));
    }

    public function update($id, Request $request)
    {
        $commodity = $this->findResourceById($id);

        $rules = $this->getResourceModel()::$rules;
        $rules['SKU'] = Rule::unique($this->getResourceModel()->getTable())->ignore($commodity->id);
        $rules['barCode'] = Rule::unique($this->getResourceModel()->getTable())->ignore($commodity->id);

        $this->validate($request, $rules);

        $data = $request->all();
        $errorMessage = null;

        if ($request->hasFile('image')) {
            $data['image'] = $request->image->store('images', 'qiniu');
        }

        try {
            $newStorageCount = $request->input('storage_count');
            if (!is_null($newStorageCount)) {
                $warehouseId = Commodity::currentWarehouse();
                $mountedCount = $commodity->storageItems()->whereHas('box.container', function ($q) use ($warehouseId) {
                    $q->where('warehouse_id', $warehouseId);
                })->sum('mounted_count');

                if ($newStorageCount < $mountedCount) {
                    throw new LogicException("新库存为{$newStorageCount}, 小于储位记录总库存{$mountedCount}, 修改失败");
                }

                $warehouse = $commodity->storageByWarehouseId($warehouseId);
                $warehouse->storage_count = $newStorageCount;
                $warehouse->save();
            }

            $commodity->update($data);
        } catch (LogicException $ex) {
            $errorMessage = $ex->getMessage();
        }

        if ($errorMessage) {
            return redirect()->route($this->routeNameSpace() . '.index')->with('message', $errorMessage)->with('alert-class', 'danger');
        }

        return redirect()->route($this->routeNameSpace() . '.index')->with('message', '修改成功');
    }
}
