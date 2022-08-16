<?php

namespace App\Http\Controllers\Admin;

use App\Manifest;
use App\Http\Controllers\Controller;
use App\Jobs\CreateManifestsJob;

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
        CreateManifestsJob::dispatch();

        // 生成任务提交成功，正常返回
        return $this->response(['redirect' => 'admin.manifests.index'], '生成任务已提交');
    }
}
