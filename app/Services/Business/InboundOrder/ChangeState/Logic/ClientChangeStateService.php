<?php

namespace App\Services\Business\InboundOrder\ChangeState\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Services\Business\ServiceAbstract;
use App\Services\Business\InboundOrder\ChangeState\Validator\ClientChangeStateValidate;

class ClientChangeStateService extends ServiceAbstract
{
    public array $rules = [
        ClientChangeStateValidate::class,
    ];

    public function run(): array
    {
        $data = $this->data;
        /** @var InboundOrder $inboundOrder */
        $inboundOrder = InboundOrder::query()->find($data['id']);
        $eventName = $data['event'];

        if ($eventName == 'confirm' || $eventName == 'confirm_shipping') {
            if ($inboundOrder->is_official_shipper && (!$inboundOrder->commercial_invoice_url || !$inboundOrder->packing_list_url || !$inboundOrder->customs_file_url)) {
                throw new LogicException(Helper::trans('warehouse-entries.change-state.missing-documents'));
            }

            $inboundOrder->runEvent($eventName);
        }

        return [
            'message' => Helper::trans('warehouse-entries.change-state.confirm-success'),
        ];
    }
}
