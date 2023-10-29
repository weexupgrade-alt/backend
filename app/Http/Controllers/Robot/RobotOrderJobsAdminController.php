<?php

namespace App\Http\Controllers\Robot;

use App\Models\RobotOrderJobs;
use App\Models\RobotOrderJobTasks;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Requests\Admin\Robots\RobotOrderJobsRequest;
use App\Http\Requests\Admin\Robots\RobotOrderJobTasksRequest;

class RobotOrderJobsAdminController extends Controller
{
    use ChainQuerySearch;

    public function index(RobotOrderJobsRequest $request)
    {
        $searchList = [
            'equals' => ['state','job_method', 'warehouse_id','admin_id', 'robot_id', 'tote_id'],
            'between' => ['job_date'],
        ];
        $query = $this->chainQueryWithRequest(RobotOrderJobs::query(), $request, $searchList);
        $res = $query->with('tasks')->paginate(request('perPage', 20));
        return $this->response($res);
    }
    public function task(RobotOrderJobTasksRequest $request)
    {
        $searchList = [
            'equals' => ['state','task_type','job_id','container_id','storage_area'],
            'like' => ['item_no','item_upc'],
            'between' => ['created_at'],
        ];
        $query = $this->chainQueryWithRequest(RobotOrderJobTasks::query(), $request, $searchList);
        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }
}
