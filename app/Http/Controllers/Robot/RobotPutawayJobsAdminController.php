<?php

namespace App\Http\Controllers\Robot;

use App\Models\RobotPutawayJobs;
use App\Exceptions\LogicException;
use App\Models\RobotPutawayJobTasks;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Requests\Admin\Robots\RobotPutawayJobsRequest;
use App\Http\Requests\Admin\Robots\RobotPutawayJobTasksRequest;

class RobotPutawayJobsAdminController extends Controller
{
    use ChainQuerySearch;

    public function index(RobotPutawayJobsRequest $request)
    {
        $searchList = [
            'equals' => ['state','warehouse_id','admin_id','robot_id','tote_id'],
            'between' => ['job_date'],
        ];
        $query = $this->chainQueryWithRequest(RobotPutawayJobs::query(), $request, $searchList);

        $res = $query->with('tasks')->paginate(request('perPage', 20));
        return $this->response($res);
    }
    public function task(RobotPutawayJobTasksRequest $request)
    {
        $searchList = [
            'equals' => ['state','task_type','job_id','container_id','storage_area'],
            'like' => ['item_no','item_upc'],
            'between' => ['created_at'],
        ];
        $query = $this->chainQueryWithRequest(RobotPutawayJobTasks::query(), $request, $searchList);
        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }
}
