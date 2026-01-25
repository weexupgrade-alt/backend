<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\ReservationController\DestoryRequest;
use App\Http\Requests\Admin\ReservationController\IndexRequest;
use App\Http\Requests\Admin\ReservationController\UpdateRequest;
use App\InboundOrderReservation;
use App\Services\Business\InboundOrder\Reservation\ReservationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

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

    /**
     * @throws LogicException
     * @throws ValidationException
     * @throws Throwable
     */
    public function store(Request $request)
    {
        $this->validate($request, InboundOrderReservation::$rules);

        // 整理数据
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        $data = $request->all();
        $data['warehouse_id'] = $warehouseId;

        $service = ReservationService::getService('reservation', $data);
        $warehouseEntry = $service->handle();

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
