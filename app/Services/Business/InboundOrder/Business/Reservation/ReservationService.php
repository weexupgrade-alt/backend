<?php

namespace App\Services\Business\InboundOrder\Business\Reservation;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderReservation;
use App\Services\Business\InboundOrder\Abstract\InboundOrderService;
use App\Services\Business\InboundOrder\Validator\Reservation\ReservationValidate;

class ReservationService extends InboundOrderService
{
    // 设置数据验证规则
    public array $rules = [
        ReservationValidate::class
    ];

    /**
     * 预约服务
     * @throws LogicException
     */
    public function reservation(): InboundOrder|array
    {
        // 获取数据
        $data = $this->data;
        $entryId = $data['entryId'];
        $warehouseId = $data['warehouse_id'];
        $location = $data['location'];
        $startAt = $data['start_at'];
        $endAt = $data['end_at'];

        /** @var InboundOrder $inboundOrder */
        $inboundOrder = InboundOrderReservation::checkEntryIdValid($entryId);

        if (!$inboundOrder) {
            throw new LogicException(Helper::trans('reservation.store.not-found'));
        }

        if ($inboundOrder->reservation) {
            throw new LogicException(Helper::trans('reservation.store.already-reserved'));
        }

        $exist = InboundOrderReservation::checkTimeRange(
            $warehouseId,
            $location,
            $startAt,
            $endAt
        );

        if ($exist) {
            throw new LogicException(Helper::trans('reservation.store.time-slot-taken'));
        }

        // 存储预约数据
        $reservation = new InboundOrderReservation($data);
        $reservation->is_bulk = $data['entryId'][0] == 'B';
        $inboundOrder->reservation()->save($reservation);

        return $inboundOrder;
    }
}
