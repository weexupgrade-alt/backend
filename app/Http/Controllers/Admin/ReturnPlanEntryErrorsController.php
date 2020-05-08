<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\ReturnPlanEntryError;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Http\UploadedFile;
use Qiniu\Storage\UploadManager;
use zgldh\QiniuStorage\QiniuStorage;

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

        $errors = $errorsQuery->with('entry.boxes')->orderBy('created_at', 'desc')->paginate();

        return view('admin.return-plan-entry-errors.index', compact(
            'errors',
            'queryUserId',
            'queryTrackingNo'
        ));
    }

    public function edit($id)
    {
        $error = ReturnPlanEntryError::query()->find($id);

        return view('admin.return-plan-entry-errors.edit', compact('error'));
    }

    public function show($id)
    {
        $error = ReturnPlanEntryError::query()->find($id);

        return view('admin.return-plan-entry-errors.show', compact('error'));
    }

    public function update($id, Request $request)
    {
        $error = ReturnPlanEntryError::query()->find($id);
        $images = [];
        foreach ($request->photos as $photo) {
            /** @var UploadedFile $photo */
            $disk = QiniuStorage::disk('qiniu');
            $key = 'error-photo-' . rand(1000, 9999);

            $res = $disk->put($key, $photo);
            $link = QiniuStorage::disk('qiniu')->downloadUrl($res)->__toString();
            $images[] = $link;
        }

        $error->photoTaken($images);

        Helper::flashMessage('上传成功');
        return redirect()->route('admin.return-plan-entry-errors.show', $error);
    }
}
