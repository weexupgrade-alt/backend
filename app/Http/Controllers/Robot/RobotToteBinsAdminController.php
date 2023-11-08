<?php

namespace App\Http\Controllers\Robot;

use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Requests\Admin\Robot\RobotRequest;
use App\Models\RobotToteBin;

class RobotToteBinsAdminController extends Controller
{
    use ChainQuerySearch;

    public function index(RobotRequest $request)
    {
        $searchList = [
            'equals' => ['tote_id'],
        ];
        $query = $this->chainQueryWithRequest(RobotToteBin::query(), $request, $searchList);
        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }
}
