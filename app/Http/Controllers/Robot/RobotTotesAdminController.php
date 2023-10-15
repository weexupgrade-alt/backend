<?php

namespace App\Http\Controllers\Robot;

use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Models\RobotTotes;

class RobotTotesAdminController extends Controller
{
    public function index(Request $request)
    {
        $query = RobotTotes::query()->with('bins');
        if ($request->has('warehouse_id')) {
            $query->where('warehouse_id', $request->get('warehouse_id'));
        }
        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }

    public function store(Request $request)
    {
        $data = $request->all();
        $tote = RobotTotes::create($data);
        return $this->response($tote);
    }

    public function update(Request $request, $id)
    {
        $tote = RobotTotes::find($id);
        $tote->update($request->all());
        return $this->response();
    }

    public function destroy($id)
    {
        $tote = RobotTotes::find($id);
        if (!$tote) {
            throw new LogicException('Tote not found');
        }
        $tote->delete();
        return $this->response();
    }
}
