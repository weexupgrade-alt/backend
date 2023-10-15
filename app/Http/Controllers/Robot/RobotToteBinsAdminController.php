<?php

namespace App\Http\Controllers\Robot;

use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Models\RobotToteBins;

class RobotToteBinsAdminController extends Controller
{
    public function index(Request $request)
    {
        $query = RobotToteBins::query()->with('bins');
        if ($request->has('warehouse_id')) {
            $query->where('warehouse_id', $request->get('warehouse_id'));
        }
        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }

    public function store(Request $request)
    {
        $data = $request->all();
        $bin = RobotToteBins::create($data);
        return $this->response($bin);
    }

    public function update(Request $request, $id)
    {
        $bin = RobotToteBins::find($id);
        $bin->update($request->all());
        return $this->response();
    }

    public function destroy($id)
    {
        $bin = RobotToteBins::find($id);
        if (!$bin) {
            throw new LogicException('RobotToteBin not found');
        }
        $bin->delete();
        return $this->response();
    }
}
