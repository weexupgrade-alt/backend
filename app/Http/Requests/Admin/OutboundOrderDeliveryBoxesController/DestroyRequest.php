<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController;

class DestroyRequest extends OutboundOrderBoxRequest
{
    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('delivery_box'),
        ]);
    }
}
