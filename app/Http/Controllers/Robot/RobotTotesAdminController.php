<?php

namespace App\Http\Controllers\Robot;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Controllers\Traits\RobotCommonTrait;
use App\Http\Requests\Admin\Robot\RobotToteRequest;
use App\Models\RobotTote;

class RobotTotesAdminController extends Controller
{
    use ChainQuerySearch;
    use RobotCommonTrait;

    public function __construct()
    {
        $this->checkWarehouseSupport();
    }

    public function index(RobotToteRequest $request)
    {
        $searchList = [
            'equals' => ['warehouse_id','type_id','active','tote_sn'],
            'like' => [],
        ];
        $query = $this->chainQueryWithRequest(RobotTote::query(), $request, $searchList);
        $res = $query->with('bins')->paginate(request('perPage', 20));
        return $this->response($res);
    }
    public function detail(RobotToteRequest $request)
    {
        $tote = RobotTote::where('tote_sn', $request->input('tote_sn'))->with('bins')->first();
        if (!$tote) {
            throw new LogicException(Helper::trans('robot-totes-admin.detail.not-found'));
        }
        $tote->checkAvailable();
        return $this->response($tote);
    }
}
