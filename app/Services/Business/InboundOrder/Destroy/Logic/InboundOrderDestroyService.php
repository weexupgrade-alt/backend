<?php

namespace App\Services\Business\InboundOrder\Destroy\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Services\Business\ServiceAbstract;
use App\Services\Business\InboundOrder\Destroy\Validator\InboundOrderDestroyValidate;

class InboundOrderDestroyService extends ServiceAbstract
{
    public array $rules = [
        InboundOrderDestroyValidate::class,
    ];

    public function run(): array
    {
        $data = $this->data;
        /** @var InboundOrder $inboundOrder */
        $inboundOrder = InboundOrder::query()->find($data['id']);
        $modelName = $data['modelName'] ?? \App\InboundOrder::class;

        if ($inboundOrder->isPlatformOrder()) {
            throw new LogicException(Helper::trans('sf.platform-order-cannot-delete-here'));
        }

        $inboundOrder->delete();

        if ($modelName == 'App\ReturnPlanEntry') {
            $boxes = ReturnPlanEntryBox::where('entry_id', $inboundOrder->id)->get();
            foreach ($boxes as $box) {
                ReturnPlanEntryBoxItem::where('box_id', $box->id)->delete();
                $box->delete();
            }
        }

        return [];
    }
}
