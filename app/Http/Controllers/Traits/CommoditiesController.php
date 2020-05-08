<?php

namespace App\Http\Controllers\Traits;

use App\BulkCommodity;
use App\Exceptions\LogicException;
use App\ReturnPlanEntryError;
use App\Commodity;
use App\Services\ExcelReader\CommodityReader;
use App\Services\ExcelWriter\CommodityWriter;
use Auth;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Excel;
use DB;

trait CommoditiesController
{
    use ControllerHelpers, PrintAction;

    public function __construct()
    {
        parent::__construct();
        view()->share('routeNameSpace', $this->routeNameSpace());
        view()->share('model', $this->getResourceModel());
        view()->share('className', $this->getResourceModelName());
        view()->share('modelName', $this->getResourceModel()->modelName());
    }

    public function index(Request $request)
    {
        $barCode = $request->input('barCode');
        $categoryId = $request->input('categoryId');
        $name = $request->input('name');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        $commoditiesQuery = $this->getResourceQuery()
            ->where('user_id', Auth::user()->id)
            ->orderBy('id');

        if ($barCode) {
            $commoditiesQuery = $commoditiesQuery->bySKU($barCode);
        }

        if ($categoryId) {
            $commoditiesQuery = $commoditiesQuery->where('category_id', $categoryId);
        }

        if ($name) {
            $commoditiesQuery = $commoditiesQuery->where('declareChineseName', 'like', '%' . $name . '%')->orWhere('declareEnglishName', 'like', '%' . $name . '%')->where('user_id', Auth::user()->id)->orderBy('id');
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
            'categoryId',
            'name',
            'warehouseId'
        );

        return view('home.commodities.index', $data);
    }

    public function batchStore(Request $request)
    {
        $name = $this->getResourceModelName() == Commodity::class ? "Commodity" : "BulkCommodity";
        $entryName = 'App\Services\ExcelReader\\' . $name . 'Reader';
        $commodityReader = new $entryName();

        try {
            Excel::import($commodityReader, $request->file('file'));
            $count = $commodityReader->getRowCount();
        } catch (\Maatwebsite\Excel\Validators\ValidationException $e) {
            $failures = $e->failures();
            $err = "";
            foreach ($failures as $failure) {
                foreach ($failure->errors() as $error) {
                    $err .= "Line: " . $failure->row() . " " . $error . "; \n";
                }
            }
            throw new LogicException($err);
        }

        return response()->json(['data' => '成功上传' . $count . '条产品信息']);
    }

    public function store(Request $request)
    {
        $modelName = $this->getResourceModelName();
        $rules = $modelName::$rules;

        $this->validate($request, $rules);

        $data = $request->all();

        if ($request->hasFile('image')) {
            $data['image'] = $request->image->store('images', 'qiniu');
        }

        $data['user_id'] = Auth::user()->id;
        $commodity = $this->createCommodity($data);

        // 异常货物认领
        if ($this->getResourceModelName() == BulkCommodity::class) {
            $commodity->fetchReturnPlanEntryError();
        }

        return back()->with('message', '创建成功');
    }

    public function update(Request $request, $id)
    {
        $data = $request->all();

        $commodity = $this->findCommodity($id);

        $modelName = $this->getResourceModelName();
        $rules = $modelName::$rules;
        $rules['SKU'] = Rule::unique($this->getResourceModel()->getTable())->ignore($commodity->id);
        $rules['barCode'] = Rule::unique($this->getResourceModel()->getTable())->ignore($commodity->id);

        $this->validate($request, $rules);

        if ($request->hasFile('image')) {
            $data['image'] = $request->image->store('images', 'qiniu');
        }

        $commodity->update($data);

        return redirect()->route($this->routeNameSpace() . '.index')->with('message', '修改成功');
    }

    public function create()
    {
        if ($this->confirmedClause()) {
            return view('home.commodities.create', [
                'commodity' => $this->getResourceModel()
            ]);
        } else {
            return view('home.commodities.clause');
        }
    }

    public function confirmClause()
    {
        $this->userConfirmClause();
        return back();
    }

    public function edit($id)
    {
        $commodity = $this->findCommodity($id);
        return view('home.commodities.edit', compact('commodity'));
    }

    public function show($id)
    {
        $commodity = $this->findCommodity($id);
        return view('home.commodities.show', compact('commodity'));
    }

    public function destroy($id, Request $request)
    {
        $commodity = $this->findCommodity($id);
        $commodity->state = 'disabled';
        $commodity->save();

        $request->session()->flash('message', '禁用成功');
        return back();
    }

    public function enable($id, Request $request)
    {
        $commodity = $this->findCommodity($id);
        $commodity->state = 'enabled';
        $commodity->save();

        $request->session()->flash('message', '启用成功');
        return back();
    }

    protected function createCommodity($data)
    {
        return $this->getResourceModel()->create($data);
    }

    protected function chainResourceQuery($query)
    {
        return $query->where('user_id', \Auth::user()->id);
    }

    protected function findCommodity($id)
    {
        return $this->findResourceById($id);
    }

    protected function confirmedClause()
    {
        return \Auth::user()->confirmed_clause;
    }

    protected function userConfirmClause()
    {
        $user = \Auth::user();
        $user->confirmed_clause = true;
        $user->save();
    }
}
