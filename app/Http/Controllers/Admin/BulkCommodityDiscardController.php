<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkCommodityDiscardRecord;
use App\Exceptions\InventoryException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\MessageHelper;
use App\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Exceptions\LogicException;
use App\Services\BackendTask\BTaskAdminBulkCommodityDiscardFinish;
use Exception;

class BulkCommodityDiscardController extends BaseController
{
    public function index(Request $request)
    {
        $this->validate($request, [
            'state' => 'integer',
            'multiSkuOrBarCode' => 'string',
            'userId' => 'integer',
        ]);
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $userId = $request->input('userId', null);
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $query = BulkCommodityDiscard::with('commodity')->where('warehouse_id', $warehouseId)
            ->where('state', '>=', BulkCommodityDiscard::STATE_CONFIRM);

        if ($request->has('state')) {
            $query->where('state', $request->get('state'));
        }
        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
            $query->whereHas(
                'commodity',
                function ($q) use ($multiSkuOrBarCode) {
                    if (count($multiSkuOrBarCode) > 1) {
                        $q->whereIn('SKU', $multiSkuOrBarCode)->orWhereIn('barCode', $multiSkuOrBarCode);
                    } else {
                        $multiSkuOrBarCode = array_pop($multiSkuOrBarCode);
                        $q->where('SKU', 'like', '%' . $multiSkuOrBarCode . '%')->orWhere('barCode', 'like', '%' . $multiSkuOrBarCode . '%');
                    }
                }
            );
        }

        if ($userId) {
            $query->where('user_id', $userId);
        }

        $records = $query->orderBy('id', 'desc')->paginate(request('perPage', 20));

        return $this->response($records);
    }

    // 作废
    public function cancel(Request $request, $id)
    {
        $commodityDiscard = BulkCommodityDiscard::find($id);
        if (empty($commodityDiscard) || $commodityDiscard->state == BulkCommodityDiscard::STATE_FINISHED) {
            return $this->response([], '当前状态不能作废', 400);
        }
        $commodityDiscard->delete();

        return $this->response();
    }

    /**
     * 批量作废
     */
    public function batchCancel(Request $request)
    {
        $ids = request()->json('ids');
        if (!$ids || !is_array($ids)) {
            return $this->response([], 'ids 参数格式不正确', 400);
        }
        $res = [
            'success' => 0,
            'fail' => 0
        ];
        BulkCommodityDiscard::whereIn('id', $ids)->chunk(100, function ($rows) use (&$res) {
            foreach ($rows as $commodityDiscard) {
                if ($commodityDiscard->state != BulkCommodityDiscard::STATE_FINISHED) {
                    $commodityDiscard->delete();
                    $res['success']++;
                } else {
                    $res['fail']++;
                }
            }
        });
        return $this->response($res);
    }

    // 完成，执行弃置操作
    public function finish(Request $request, $id)
    {
        $commodityDiscard = BulkCommodityDiscard::find($id);
        if (empty($commodityDiscard)) {
            return $this->response([], '未找到弃置订单', 400);
        }
        try {
            $commodityDiscard->finish(\Auth::user()->id);
        } catch (Exception $exception) {
            return $this->response([], $exception->getMessage(), 400);
        }
        return $this->response();
    }

    /**
     * 批量完成
     */
    public function batchFinish(Request $request)
    {
        $ids = request()->json('ids');
        if (!$ids || !is_array($ids)) {
            return $this->response([], 'ids 参数格式不正确', 400);
        }
        $service = BTaskAdminBulkCommodityDiscardFinish::makeNew($ids, \Auth::user());
        $service->dispatch();
        return $this->response();
    }
}
