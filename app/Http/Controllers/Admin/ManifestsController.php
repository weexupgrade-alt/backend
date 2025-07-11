<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Helper;
use App\Manifest;
use App\Services\Business\BackendTask\BTaskCreateManifests;
use Illuminate\Support\Facades\Auth;

class ManifestsController extends Controller
{
    public function index()
    {
        $resources = Manifest::orderBy('created_at', 'desc')->paginate(request('perPage', 20));
        return $this->response($resources);
    }

    public function store()
    {
        // 发布任务
        $createManifestsService = BTaskCreateManifests::makeNew([1], Auth::user(), []);
        $createManifestsService->dispatch();

        // 生成任务提交成功，正常返回
        return $this->response(['redirect' => 'admin.manifests.index'], Helper::trans('manifests.store.task-submitted'));
    }
}
