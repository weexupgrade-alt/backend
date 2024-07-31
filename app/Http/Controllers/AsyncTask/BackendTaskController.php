<?php

namespace App\Http\Controllers\AsyncTask;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Admin\BaseController;
use App\Services\AsyncTask\AsyncTaskService;
use Illuminate\Http\Request;

class BackendTaskController extends BaseController
{

    /**
     * @var AsyncTaskService
     */
    protected AsyncTaskService $asyncTaskService;

    public function __construct(AsyncTaskService $asyncTaskService)
    {
        $this->asyncTaskService = $asyncTaskService;
    }

    /**
     * User: Yan
     * DateTime: 2024/7/30
     * @param Request $request
     * @return bool 异步任务回调
     * 异步任务回调
     * @throws LogicException
     */
    public function asyncExcelWriterCallback(Request $request): bool
    {
        $params = $request->all();
        $request->validate([
            'identifying'  => 'required|string',
            'status'       => 'required|in:100,200,300,500',
            'download_url' => 'url',
            'id'           => 'required|integer',
        ], [
            'identifying.required'  => 'The identifying field is required.',
            'identifying.string'    => 'The identifying field must be a string.',
            'status.required'       => 'The status field is required.',
            'status.in'             => 'The status field must be either active or inactive.',
            'download_url.url'      => 'The download_url field must be a valid URL.',
            'id.required'           => 'The id field is required.',
        ]);
        var_dump($params['identifying'],config('backend_task.asyncTaskIdentifying'));
        if ($params['identifying'] != config('backend_task.asyncTaskIdentifying')) {
            Helper::writeLog('asyncExcelWriterCallback', '异步任务回调异常请求');
            return false;
        }
        return $this->asyncTaskService->asyncExcelWriterCallback($params);
    }
}
