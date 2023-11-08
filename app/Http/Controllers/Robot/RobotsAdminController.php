<?php

namespace App\Http\Controllers\Robot;

use Auth;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Requests\Admin\Robot\RobotRequest;
use App\Models\Robot;

class RobotsAdminController extends Controller
{
    use ChainQuerySearch;

    public function index(RobotRequest $request)
    {
        $searchList = [
            'equals' => ['warehouse_id'],
        ];
        $query = $this->chainQueryWithRequest(Robot::query(), $request, $searchList);
        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }
}
