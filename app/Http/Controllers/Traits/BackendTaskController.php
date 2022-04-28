<?php

namespace App\Http\Controllers\Traits;

use App\BackendTask;
use App\Helper;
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
        $dataQuery = BackendTask::showListsQuery($user);
        $data = $dataQuery->paginate(min(50, request('perPage', 10)));
        foreach ($data as &$v) {
            BackendTask::decorateTask($v);
        }

        return $this->response($data);
    }

    public function activeNum()
    {
        $user = $this->currentUser();
        $activeNum = BackendTask::activeNum($user);
        return  $this->response(['activeNum' => $activeNum]);
    }
}
