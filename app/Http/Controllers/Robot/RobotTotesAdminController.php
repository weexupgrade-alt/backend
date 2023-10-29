<?php

namespace App\Http\Controllers\Robot;

use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Requests\Admin\Robots\RobotTotesRequest;
use App\Models\RobotTotes;

class RobotTotesAdminController extends Controller
{
    use ChainQuerySearch;

    public function index(RobotTotesRequest $request)
    {
        $searchList = [
            'equals' => ['warehouse_id','type_id','active'],
            'like' => ['tote_sn'],
        ];
        $query = $this->chainQueryWithRequest(RobotTotes::query(), $request, $searchList);
        $res = $query->with('bins')->paginate(request('perPage', 20));
        return $this->response($res);
    }
}
