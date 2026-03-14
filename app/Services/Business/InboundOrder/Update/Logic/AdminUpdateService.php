<?php

namespace App\Services\Business\InboundOrder\Update\Logic;

use App\InboundOrder;
use App\Services\Business\InboundOrder\Update\Validator\AdminUpdateValidate;
use App\Services\Business\ServiceAbstract;

class AdminUpdateService extends ServiceAbstract
{
    public array $rules = [
        AdminUpdateValidate::class,
    ];

    public function run(): InboundOrder
    {
        $data = $this->data;

        $id = $data['id'];
        $requestData = $data['data'] ?? null;

        /** @var InboundOrder $inboundOrder */
        $inboundOrder = InboundOrder::query()->find($id);

        $inboundOrder->update($requestData);

        return $inboundOrder;
    }
}
