<?php

namespace App\Services\Business\InboundOrder\ChangeState\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Services\Business\InboundOrder\ChangeState\Validator\AdminInboundOrderChangeStateValidate;
use App\Services\Business\ServiceAbstract;

class AdminInboundOrderChangeStateService extends ServiceAbstract
{
    public array $rules = [
        AdminInboundOrderChangeStateValidate::class,
    ];

    public function run(): array
    {
        $data = $this->data;
        /** @var InboundOrder $inboundOrder */
        $inboundOrder = InboundOrder::query()->find($data['id']);
        $eventName = $data['event'];
        $message = null;

        if ($eventName == 'approved') {
            $inboundOrder->runEvent($eventName);
            $message = Helper::trans('admin-warehouse-entries.change-state.approved');
        }

        if ($eventName == 'approve_failed') {
            if ($inboundOrder->isPlatformOrder()) {
                throw new LogicException(Helper::trans('sf.platform-order-cannot-delete-here'));
            }
            $inboundOrder->questionRemark = $data['questionRemark'];
            $inboundOrder->trackingNumber = $data['trackingNumber'];
            $inboundOrder->commercial_invoice_url = $data['commercialInvoiceUrl'];
            $inboundOrder->packing_list_url = $data['packingListUrl'];
            $inboundOrder->customs_file_url = $data['customsFileUrl'];
            $inboundOrder->save();

            $inboundOrder->runEvent($eventName);
            $message = Helper::trans('admin-warehouse-entries.change-state.approve-failed');
        }

        if ($eventName == 'reserved') {
            $inboundOrder->runEvent($eventName);
            $message = Helper::trans('admin-warehouse-entries.change-state.reserved');
        }

        if ($eventName == 'cancel_reserved') {
            $inboundOrder->runEvent($eventName);
            $message = Helper::trans('admin-warehouse-entries.change-state.cancel-reserved');
        }

        return ['message' => $message];
    }
}
