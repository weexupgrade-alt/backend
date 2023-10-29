<?php

namespace App\Http\Controllers\Robot;

use Auth;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Requests\Admin\Robots\RobotsRequest;
use App\Models\Robots;

class RobotsAdminController extends Controller
{
    use ChainQuerySearch;

    public function index(RobotsRequest $request)
    {
        $searchList = [
            'equals' => ['warehouse_id'],
        ];
        $query = $this->chainQueryWithRequest(Robots::query(), $request, $searchList);
        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }
}
