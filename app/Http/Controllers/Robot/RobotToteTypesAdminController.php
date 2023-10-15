<?php

namespace App\Http\Controllers\Robot;

use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Models\RobotToteTypes;

class RobotToteTypesAdminController extends Controller
{
    public function index(Request $request)
    {
        $query = RobotToteTypes::query();
        if ($request->has('warehouse_id')) {
            $query->where('warehouse_id', $request->get('warehouse_id'));
        }
        if ($request->has('tote_types')) {
            $query->where('name', 'like', '%' . $request->get('warehouse_id') . '%');
        }
        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }

    public function store(Request $request)
    {
        $data = $request->all();
        $toteType = RobotToteTypes::create($data);
        return $this->response($toteType);
    }

    public function update(Request $request, $id)
    {
        $toteType = RobotToteTypes::find($id);
        $toteType->update($request->all());
        return $this->response();
    }

    public function destroy($id)
    {
        $toteType = RobotToteTypes::find($id);
        if (!$toteType) {
            throw new LogicException('ToteType not found');
        }
        $toteType->delete();
        return $this->response();
    }
}
