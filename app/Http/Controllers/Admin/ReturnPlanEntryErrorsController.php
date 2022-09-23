<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\Helper;
use App\ReturnPlanEntryError;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Qiniu\Storage\UploadManager;

class ReturnPlanEntryErrorsController extends BaseController
{
    public function index(Request $request)
    {
        $this->validate($request, [
            'queryUserId' => 'integer',
        ]);
        $queryUserId = $request->input('queryUserId');
        $queryTrackingNo = $request->input('queryTrackingNo');
        $queryDateRange = $request->input('queryDateRange');
        $warehouseId = $request->input('warehouseId', 1);

        $errorsQuery = ReturnPlanEntryError::query();

        if ($warehouseId) {
            $errorsQuery->join('return_plan_entry_boxes', 'return_plan_entry_errors.tracking', '=', 'return_plan_entry_boxes.trackingNumber')
                ->join('return_plan_entries', 'return_plan_entry_boxes.entry_id', '=', 'return_plan_entries.id')
                ->where('return_plan_entries.warehouse_id', $warehouseId);
        }

        if ($queryTrackingNo) {
            $errorsQuery->where('return_plan_entry_errors.tracking', $queryTrackingNo);
        }

        if ($queryUserId) {
            $errorsQuery->where('return_plan_entry_errors.user_id', $queryUserId);
        }

        $startDate = null;
        $endDate = null;

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $errorsQuery->whereBetween('return_plan_entry_errors.created_at', [$from, $to]);
        }

        $errors = $errorsQuery->select('return_plan_entry_errors.*')->orderBy('return_plan_entry_errors.created_at', 'desc')
            ->paginate(request('perPage', 20));

        $errors->transform(function ($value) use ($warehouseId) {
            $value->warehouse_id = $warehouseId;
            return $value;
        });

        return $this->response($errors);
    }

    public function edit($id)
    {
        $error = ReturnPlanEntryError::query()->find($id);

        return $this->response($error);
    }

    public function show($id)
    {
        $error = ReturnPlanEntryError::query()->find($id);

        return $this->response($error);
    }

    public function update($id, Request $request)
    {
        $error = ReturnPlanEntryError::query()->find($id);
        $images = [];

        foreach ($request->photos as $photo) {
            $images[] = $photo;
        }

        $error->photoTaken($images);

        return $this->response($error);
    }

    public function destroy($id)
    {
        $error = ReturnPlanEntryError::query()->find($id);
        if (!$error) {
            return $this->response([], '记录不存在', 400);
        }

        $error->delete();
        return $this->response([], '删除成功');
    }
}
