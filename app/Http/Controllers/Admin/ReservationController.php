<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Helper;
use App\Http\Requests\Admin\ReservationController\DestoryRequest;
use App\Http\Requests\Admin\ReservationController\IndexRequest;
use App\Http\Requests\Admin\ReservationController\UpdateRequest;
use App\InboundOrderReservation;
use Illuminate\Http\Request;

class ReservationController extends BaseController
{
    public function index(IndexRequest $request)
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
            return $this->response([], Helper::trans('reservation.store.not-found'), 404);
        }

        if ($warehouseEntry->reservation) {
            return $this->response([], Helper::trans('reservation.store.already-reserved'), 404);
        }

        $exist = InboundOrderReservation::checkTimeRange($warehouseId, $data['location'], $data['start_at'], $data['end_at']);

        if ($exist) {
            return $this->response(['status' => 0], Helper::trans('reservation.store.time-slot-taken'), '400');
        }

        $reservation = new InboundOrderReservation($data);
        $reservation->is_bulk = $data['entryId'][0] == 'B';
        $warehouseEntry->reservation()->save($reservation);

        return $this->response($warehouseEntry);
    }

    public function update(UpdateRequest $request)
    {
        $reservation = $request->input('reservation');

        $exist = InboundOrderReservation::checkTimeRange(
            $reservation->warehouse_id,
            $request->input('location'),
            $request->input('start_at'),
            $request->input('end_at'),
            $reservation->id
        );

        if ($exist) {
            return $this->response(['status' => 0], Helper::trans('reservation.update.time-slot-taken'), '400');
        }

        $reservation->update($request->only(['location', 'start_at', 'end_at', 'note']));

        return $this->response();
    }

    public function destroy(DestoryRequest $request)
    {
        $reservation = $request->input('reservation');
        $reservation->delete();

        return $this->response();
    }
}
