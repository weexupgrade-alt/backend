<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\ReturnPlanEntryError;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Http\UploadedFile;
use Qiniu\Storage\UploadManager;

class ReturnPlanEntryErrorsController extends BaseController
{
    public function index(Request $request)
    {
        $queryUserId = $request->input('queryUserId');
        $queryTrackingNo = $request->input('queryTrackingNo');

        $errorsQuery = ReturnPlanEntryError::query();

        if ($queryTrackingNo) {
            $errorsQuery->where('tracking', $queryTrackingNo);
        }

        if ($queryUserId) {
            $errorsQuery->where('user_id', $queryUserId);
        }

        $errors = $errorsQuery->with('entry.boxes')
            ->orderBy('created_at', 'desc')
            ->paginate(request('perPage', 20));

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

    public function destroy($id){
        $error = ReturnPlanEntryError::query()->d($id);
        if (!$error) {
            return $this->response([], '记录不存在', 400);
        }

        $error->delete();
        return $this->response([], '删除成功');
    }
}
