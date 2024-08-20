<?php

namespace App\Http\Controllers\Traits;

use App\AdminUser;
use App\BackendTask;
use App\Helper;
use App\Http\Requests\Traits\BackendTaskController\DetailsRequest;
use App\Services\BackendTask\BackendTaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

trait BackendTaskController
{
    use ResponseJSON;


    protected function currentUser()
    {
        return \Auth::user();
    }

    public function index(Request $request)
    {
        $user = $this->currentUser();
        $showAllUsers = false;
        if ($user->getMorphClass() == AdminUser::class && $user->is_special_admin) {
            $showAllUsers = true;
            $dataQuery = BackendTask::showAllUsersListsQuery();
        } else {
            $dataQuery = BackendTask::showListsQuery($user);
        }

        $data = $dataQuery->paginate(min(50, request('perPage', 10)));
        foreach ($data as &$v) {
            BackendTask::decorateTask($v);
        }
        BackendTask::putExcelIsRead($user);
        return $this->response($data);
    }

    /**
     * User: Yan
     * DateTime: 2024/7/31
     * @return JsonResponse
     * 查询是否有已完成未读的
     */
    public function selectExcelIsRead(): JsonResponse
    {
        $user = $this->currentUser();
        $select = BackendTask::selectExcelIsRead($user);
        return $this->response($select);
    }

    /**
     * User: Yan
     * DateTime: 2024/7/31
     * @return JsonResponse
     * 前端回调已读
     */
    public function putExcelIsRead(): JsonResponse
    {
        $user = $this->currentUser();
        $select = BackendTask::putExcelIsRead($user);
        return $this->response($select);
    }

    public function details($id, DetailsRequest $request)
    {
        //$id = $request->input('id');
        $details = BackendTaskService::makeFromExisted($id)->getDetails();

        return $this->response(['details' => $details]);
    }

    public function activeNum()
    {
        $user = $this->currentUser();
        $showAllUsers = false;
        if ($user->getMorphClass() == AdminUser::class && $user->is_special_admin) {
            $showAllUsers = true;
        }
        list($activeNum, $failedNum) = BackendTask::activeNum($user, $showAllUsers);
        $selectArr = BackendTask::selectExcelIsRead($user);
        return  $this->response([
            'activeNum'     => $activeNum,
            'failedNum'     => $failedNum,
            'count'         => $selectArr['count'],
            'taskNameArr'   => $selectArr['task_name_arr']
        ]);
    }
}
