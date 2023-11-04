<?php

namespace App\Http\Controllers\Robot;

use App\Models\RobotTotes;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Requests\Admin\Robot\RobotTotesRequest;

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
    public function detail(RobotTotesRequest $request)
    {
        $tote = RobotTotes::where('tote_sn', $request->input('tote_sn'))->with('bins')->first();
        if (!$tote) {
            throw new LogicException('未找到料箱');
        }
        $tote->checkAvailable();
        return $this->response($tote);
    }
}
