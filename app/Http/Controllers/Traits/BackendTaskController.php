<?php

namespace App\Http\Controllers\Traits;

use App\AdminUser;
use App\BackendTask;
use App\Helper;
use App\Http\Requests\Traits\BackendTaskController\DetailsRequest;
use App\Services\BackendTask\BackendTaskService;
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

        return $this->response($data);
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
        return  $this->response(['activeNum' => $activeNum, 'failedNum' => $failedNum]);
    }
}
