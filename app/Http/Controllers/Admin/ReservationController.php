<?php

namespace App\Http\Controllers\Admin;

use App\InboundOrderReservation;
use App\Commodity;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Auth;
use Carbon\Carbon;
use App\Exceptions\LogicException;

class ReservationController extends BaseController
{
    public function index(Request $request)
    {
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        $start = $request->input('start');
        $end = $request->input('end');
        $entryId = $request->input('entry_id');

        $query = InboundOrderReservation::with('reservable')->where('warehouse_id', $warehouseId);

        if (!!$start && !!$end) {
            $query->where(function ($query) use ($start, $end) {
                $query->whereBetween('start_at', [$start, $end])
                  ->orWhereBetween('end_at', [$start, $end]);
            });
        }

        if (!!$entryId) {
            $query->where('entryId', $entryId);
        }

        $reservations = $query->take(150)->get();

        return $this->response($reservations);
    }

    public function store(Request $request)
    {
        $this->validate($request, InboundOrderReservation::$rules);

        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        $data = $request->all();

        $warehouseEntry = InboundOrderReservation::checkEntryIdValid($data['entryId']);

        if (!$warehouseEntry) {
            return $this->response([], "Can't found entry", 404);
        }

        if ($warehouseEntry->reservation) {
            return $this->response([], '订单已预约', 404);
        }

        $exist = InboundOrderReservation::checkTimeRange($warehouseId, $data['location'], $data['start_at'], $data['end_at']);

        if ($exist) {
            return $this->response(['status' => 0], '该时间段已经被占用', '400');
        }

        $reservation = new InboundOrderReservation($data);
        $reservation->is_bulk = $data['entryId'][0] == 'B';
        $warehouseEntry->reservation()->save($reservation);

        return $this->response($warehouseEntry);
    }

    public function update(Request $request, $id)
    {
        $this->validate($request, InboundOrderReservation::$rules);

        $warehouseEntry = InboundOrderReservation::checkEntryIdValid($request->input('entryId'));

        if (!$warehouseEntry) {
            return $this->response([], "Can't found entry", 404);
        }

        $reservation = InboundOrderReservation::find($id);
        $exist = InboundOrderReservation::checkTimeRange(
            $reservation->warehouse_id,
            $request->input('location'),
            $request->input('start_at'),
            $request->input('end_at'),
            $reservation->id
        );

        if ($exist) {
            return $this->response(['status' => 0], '该时间段已经被占用', '400');
        }

        $reservation->update($request->only(['location', 'start_at', 'end_at', 'note']));

        return $this->response();
    }

    public function destroy($id)
    {
        $role = InboundOrderReservation::find($id);
        if ($role) {
            $role->delete();
        }
        return $this->response();
    }
}
