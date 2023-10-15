<?php

namespace App\Http\Controllers\Robot;

use Auth;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Models\Robots;

class RobotsAdminController extends Controller
{
    public function index(Request $request)
    {
        $query = Robots::query();
        if ($request->has('warehouse_id')) {
            $query->where('warehouse_id', $request->get('warehouse_id'));
        }
        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }

    public function store(Request $request)
    {
        $data = $request->all();
        $robot = Robots::create($data);
        return $this->response($robot);
    }

    public function update(Request $request, $id)
    {
        $robot = Robots::find($id);
        $robot->update($request->all());
        return $this->response();
    }

    public function destroy($id)
    {
        $robot = Robots::find($id);
        if (!$robot) {
            throw new LogicException('Robot not found');
        }
        $robot->delete();
        return $this->response();
    }
}
