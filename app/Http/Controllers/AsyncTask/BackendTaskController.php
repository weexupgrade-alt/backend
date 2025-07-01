<?php

namespace App\Http\Controllers\AsyncTask;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Admin\BaseController;
use App\Services\Business\AsyncTask\AsyncTaskService;
use Exception;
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
//            'type'         => 'required|in:export,import'
        ], [
            'identifying.required' => 'The identifying field is required.',
            'identifying.string'   => 'The identifying field must be a string.',
            'status.required'      => 'The status field is required.',
            'status.in'            => 'The status field must be either active or inactive.',
            'download_url.url'     => 'The download_url field must be a valid URL.',
            'id.required'          => 'The id field is required.',
        ]);
        if ($params['identifying'] != config('backend_task.asyncTaskIdentifying')) {
            // @codingStandardsIgnoreLine
            Helper::writeLog('asyncExcelWriterCallback', '异步任务回调异常请求');
            return false;
        }
        return $this->asyncTaskService->asyncExcelWriterCallback($params);
    }


    /**
     * User: Yan
     * DateTime: 2024/7/30
     * @param Request $request
     * 异步导入任务插入
     * @throws Exception
     */
    public function asyncExcelReaderTask(Request $request)
    {
        $params = $request->all();
        $request->validate([
            'identifying' => 'required|string',
            'data'        => 'required|array',
            'id'          => 'required|integer',
        ], [
            'identifying.required' => 'The identifying field is required.',
            'identifying.string'   => 'The identifying field must be a string.',
            'data.required'        => 'The data field is required.',
            'data.array'           => 'The data field must be an array.',
            'id.required'          => 'The id field is required.',
        ]);
        if ($params['identifying'] != config('backend_task.asyncTaskIdentifying')) {
            // @codingStandardsIgnoreLine
            Helper::writeLog('asyncExcelReaderTask', '异步导入任务异常请求');
            return false;
        }
        return $this->asyncTaskService->asyncExcelReaderTask($params);
    }

    /**
     * 异步导入任务校验数据,一次性获取
     *
     * @param Request $request
     * @throws Exception
     */
    public function asyncCheckData(Request $request)
    {
        $params = $request->all();

        $request->validate([
            'identifying' => 'required|string',
        ], [
            'identifying.required' => 'The identifying field is required.',
            'identifying.string'   => 'The identifying field must be a string.',
        ]);
        if ($params['identifying'] != config('backend_task.asyncTaskIdentifying')) {
            // @codingStandardsIgnoreLine
            Helper::writeLog('asyncExcelReaderTask', '异步导入任务异常请求');
            throw new LogicException(Helper::trans('home.online-charge.search.invalid-params'));
        }
        return $this->asyncTaskService->asyncWriterCheckData($params);
    }
}
