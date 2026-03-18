<?php

namespace App\Services\Business\InboundOrder\CountDetail\Logic;

use App\Helper;
use App\InboundOrder;
use App\Services\Business\InboundOrder\CountDetail\Validator\ClientCountDetailValidate;
use App\Services\Business\ServiceAbstract;

class ClientCountDetailService extends ServiceAbstract
{
    public array $rules = [
        ClientCountDetailValidate::class,
    ];

    public function run(): array
    {
        $inboundOrder = InboundOrder::query()->find($this->data['id']);

        if (!$inboundOrder) {
            return [
                'success' => false,
                'message' => Helper::trans('warehouse-entries.count-detail.not-found'),
                'code' => 400,
            ];
        }

        /** @phpstan-ignore-next-line */
        $items = $inboundOrder->items()
            ->with('commodity')
            ->with('box.entry')
            ->whereHas('box', function ($query) {
                return $query;
            })
            ->whereHas('commodity', function ($query) {
                return $query;
            })
            ->orderBy('id')
            ->get();

        return [
            'success' => true,
            'data' => $items,
        ];
    }
}
