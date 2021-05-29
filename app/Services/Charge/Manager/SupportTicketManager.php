<?php

namespace App\Services\Charge\Manager;

use App\SupportTicket;
use App\UserBill;
use App\Services\Charge\ChargeItem;

class SupportTicketManager extends ChargeManager
{
    public function __construct(SupportTicket $ticket)
    {
        $this->chargeable = $ticket;
    }

    public function chargeItemsMutiple()
    {
        return collect([
            $this->getTakePhotoCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeMutiple()
    {
        $totalPrice = $this->totalPrice();
        $message = '工单: ' . $this->chargeable->ticket_id . ' 拍照费用';

        return $this->executeAtomicCharge($totalPrice, $message);
    }

    public function createUserBillMutiple()
    {
        $totalPrice = $this->totalPrice();
        $message = '工单:' . $this->chargeable->ticket_id . '拍照费用';

        UserBill::create([
            'user_id' => $this->chargeable->user_id,
            'order_id' => 0,
            'remark' => $message,
            'amount' =>  $totalPrice
        ]);
    }

    public function getTakePhotoCharge()
    {
        $charge = $this->chargeable->imageCount;
        return new ChargeItem(static::CHARGE_NAME_TAKE_PHOTO, $charge);
    }
}
