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
        $data = $dataQuery->paginate(max(50, request('perPage', 10)));
        foreach ($data as &$v) {
            BackendTask::decorateTask($v);
        }

        return $this->response($data);
    }
}
