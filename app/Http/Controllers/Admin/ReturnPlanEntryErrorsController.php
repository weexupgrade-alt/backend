<?php

namespace App\Http\Controllers\Admin;

use App\FileStorage;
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
            /** @var UploadedFile $photo */
            // $disk = FileStorage::disk('oss');
            // $key = 'error-photo-' . rand(1000, 9999);

            // $res = $disk->put($key, $photo);
            // $link = FileStorage::disk('oss')->downloadUrl($res)->__toString();
            $images[] = $photo;
        }

        $error->photoTaken($images);

        return $this->response($error);
    }
}
