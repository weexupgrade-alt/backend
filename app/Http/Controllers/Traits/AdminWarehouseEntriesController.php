<?php

namespace App\Http\Controllers\Traits;

use App\Commodity;
use App\Exceptions\LogicException;
use App\MessageHelper;
use App\WarehouseEntry;
use Illuminate\Http\Request;

trait AdminWarehouseEntriesController
{
    use ControllerHelpers;

    public function __construct()
    {
        parent::__construct();
        view()->share('routeNameSpace', $this->routeNameSpace());
    }

    protected function getResourceModelName()
    {
        return WarehouseEntry::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.warehouse-entries';
    }

    protected function putAwayGetUrl()
    {
        return route('admin.warehouse-entry-box-items.put-away', ['id' => 'id']);
    }

    public function index(Request $request)
    {
        $state = $request->input('state', 'shipping');
        $entryId = $request->input('entryId', null);
        $userId = $request->input('userId', null);
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $resources_query = $this->getResourceQuery()
            ->where('id', '>', 0)
            ->where('warehouse_id', $warehouseId);

        if (isset($entryId)) {
            $resources_query->where('entryId', 'like', '%' . $entryId . '%');
        }

        if (isset($userId)) {
            $resources_query->where('user_id', $userId);
        }

        $countQuery = clone $resources_query;
        if ($state == 'deleted') {
            $resources = $resources_query->orderBy('id', 'desc')->withTrashed()->whereNotNull('deleted_at')->paginate(50);
        } else {
            $resources = $resources_query->orderBy('id', 'desc')->where('state', $state)->paginate(50);
        }

        $onShippingCountQuery = clone $countQuery;
        $shippingCount = $onShippingCountQuery->where('state', 'shipping')->count();
        $onShelvesCountQuery = clone $countQuery;
        $onShelvesCount = $onShelvesCountQuery->where('state', 'on_shelves')->count();
        $deletedCountQuery = clone $countQuery;
        $deletedCount = $deletedCountQuery->withTrashed()->whereNotNull('deleted_at')->count();

        return view('admin.warehouse-entries.index', compact(
            'resources',
            'state',
            'shippingCount',
            'onShelvesCount',
            'deletedCount',
            'userId',
            'entryId',
            'warehouseId'
        ));
    }

    public function show($id)
    {
        $warehouseEntry = $this->getResourceQuery()
            ->withTrashed()
            ->with('boxes.items')
            ->with('orders')
            ->where(['id' => $id])
            ->first();
        return response()->json($warehouseEntry->toArray());
    }

    public function showOneBox($id, $boxId)
    {
        $warehouseEntry = $this->getResourceQuery()
            ->with('boxes.items')
            ->with('orders')
            ->where(['id' => $id])
            ->first();

        $oneBox = [];
        foreach ($warehouseEntry->boxes as $box) {
            if ($box->boxId == $boxId) {
                array_push($oneBox, $box);
            }
        }

        $ret = $warehouseEntry->toArray();
        $ret["boxes"] = $oneBox;
        return response()->json($ret);
    }

    public function search(Request $request)
    {
        $entryId = $request->input('id');
        $entry   = null;
        $boxId   = null;

        //entryId 传入值可能为 entyId 或者 entryId.boxId
        $entryIdBoxId = explode(".", $entryId);
        if (count($entryIdBoxId) != 1) {
            //表明传入值是entryId.boxIndexId
            $entryId = $entryIdBoxId[0];
            $boxId = $entryIdBoxId[1];
            $entry = $this->getResourceQuery()->where('entryId', $entryId)->first();
        } else {
            $entry = $this->getResourceQuery()->where('entryId', $entryId)->first();
        }

        if (is_null($entry)) {
            throw new LogicException('not found');
        }

        if (is_null($boxId)) {
            return $this->show($entry->id);
        } else {
            return $this->showOneBox($entry->id, $boxId);
        }
    }

    public function print($id)
    {
        $warehouseEntry = $this->getResourceQuery()->with('boxes.items')->where(['id' => $id])->first();
        return view('admin.warehouse-entries.print', compact('warehouseEntry'));
    }

    public function update($id, Request $request)
    {
        $warehouseEntry = $this->findResourceById($id);
        $data = $request->input('data');
        $warehouseEntry->update($data);
        return response()->json('修改成功');
    }

    public function destroy($id)
    {
        $warehouseEntry = $this->findResourceById($id);
        $warehouseEntry->delete();
        request()->session()->flash('message', '删除成功');
        return back();
    }

    public function changeToOnShelvesState($id, Request $request)
    {
        $warehouseEntry = $this->findResourceById($id);
        $warehouseEntry->state = 'on_shelves';
        $warehouseEntry->save();
        MessageHelper::createEntryReceivedMessages($warehouseEntry->user_id, $warehouseEntry->entryId);

        $request->session()->flash('message', '修改状态成功');
        return back();
    }
}
