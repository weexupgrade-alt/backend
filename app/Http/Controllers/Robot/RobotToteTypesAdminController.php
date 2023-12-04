<?php

namespace App\Http\Controllers\Robot;

use App\Models\RobotToteType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Robot\RobotRequest;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Controllers\Traits\RobotCommonTrait;

class RobotToteTypesAdminController extends Controller
{
    use ChainQuerySearch;
    use RobotCommonTrait;

    public function __construct()
    {
        $this->checkWarehouseSupport();
    }

    public function index(RobotRequest $request)
    {
        $searchList = [
            'like' => ['name']
        ];
        $query = $this->chainQueryWithRequest(RobotToteType::query(), $request, $searchList);
        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }
}
