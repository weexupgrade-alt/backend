<?php

namespace App\Services\Business\InboundOrder\Update\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\Services\Business\InboundOrder\Update\Validator\UpdateBeforeShippingValidate;
use App\Services\Business\ServiceAbstract;
use Illuminate\Support\Facades\DB;

class UpdateBeforeShippingService extends ServiceAbstract
{
    public array $rules = [
        UpdateBeforeShippingValidate::class,
    ];

    public function run(): array
    {
        $data = $this->data;
        /** @var InboundOrder $inboundOrder */
        $inboundOrder = InboundOrder::query()->find($data['id']);

        if (
            $inboundOrder->isPlatformOrder() &&
            in_array($inboundOrder->state, [InboundOrder::STATE_DRAFT, InboundOrder::STATE_SHIPPING])
        ) {
            throw new LogicException(Helper::trans('outbound-orders.change-state.order-sent-to-platform'));
        }

        $updateData = [];

        if (!empty($data['trackingNumber'])) {
            $updateData['trackingNumber'] = $data['trackingNumber'];
        }

        if (!empty($data['boxes'])) {
            $updateData['boxes'] = $data['boxes'];
        }

        if (!empty($data['remark'])) {
            $updateData['remark'] = $data['remark'];
        }

        if (array_key_exists('boxes', $updateData)) {
            InboundOrderBox::validateTooManyBoxes($updateData['boxes']);
        }

        DB::transaction(function () use ($updateData, $inboundOrder) {
            $boxState = $inboundOrder->state == InboundOrder::STATE_DRAFT ?
                InboundOrderBox::STATE_DRAFT :
                InboundOrderBox::STATE_WAIT;

            $inboundOrder->update($updateData);

            if (array_key_exists('boxes', $updateData)) {
                $inboundOrder->items()->chunkById(1000, function ($items) {
                    foreach ($items as $item) {
                        $item->delete();
                    }
                });
                $inboundOrder->boxes()->chunkById(1000, function ($boxes) {
                    foreach ($boxes as $box) {
                        $box->delete();
                    }
                });

                $itemCount = InboundOrderBox::batchInboundBoxAndItems($inboundOrder, $updateData['boxes'], $boxState);

                $inboundOrder->item_count = $itemCount;
                $inboundOrder->save();
            }
        });

        return [];
    }
}
