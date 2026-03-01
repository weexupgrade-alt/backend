<?php

namespace App\Services\Business\InboundOrder\Preprocess\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\MessageHelper;
use App\Services\Business\InboundOrder\Preprocess\Validator\BindBoxTrackingValidate;
use App\Services\Business\ServiceAbstract;

class BindBoxTrackingService extends ServiceAbstract
{
    public array $rules = [
        BindBoxTrackingValidate::class,
    ];

    /**
     * @return mixed
     * @throws LogicException
     */
    protected function run(): mixed
    {
        $boxId = $this->data['boxId'];
        /** @var InboundOrderBox $box */
        $box = InboundOrderBox::query()->where('id', $boxId)->first();

        /** @var InboundOrder $inbound */
        $inbound = $box->entry;
        $trackingNo = $this->data['tracking_no'];

        // tracking 在半年内不能重复绑定
        $existe = InboundOrderBox::query()
            ->where('created_at', '>=', now()->subDays(180))
            ->where('tracking_no', $trackingNo)
            ->exists();

        if ($existe) {
            throw new LogicException(
                Helper::trans('warehouse-entries.bind-box-tracking.tracking-repeat')
            );
        }

        $box->tracking_no = $trackingNo;
        $box->tracking_at = now();
        $box->save();

        // 发送站内信
        MessageHelper::bindingBoxTrackingSuccess(
            $inbound->user_id,
            $inbound->entryId,
            $box->boxId,
            $trackingNo,
            $inbound->warehouse_id
        );

        return true;
    }
}
