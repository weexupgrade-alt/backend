<?php

namespace App\Http\Requests\Admin\ReservationController;

use App\Helper;
use App\InboundOrder;
use App\InboundOrderReservation;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRequest extends FormRequest
{
    public function rules(): array
    {
        $rules =  InboundOrderReservation::$rules;
        $rules['id'] = [
            'bail',
            'required',
            'integer',
            'min:1',
            new SnowflakeId('id'),
            function ($attribute, $value, $fail) {
                if (!$reservation = InboundOrderReservation::query()->find($value)) {
                    return $fail(Helper::trans('reservation.update.not-exist-or-deleted'));
                }
                $this->offsetSet('reservation', $reservation);
            }
        ];

        $rules['entryId'] = [
            'bail',
            'required',
            'string',
            'min:1',
            function ($attribute, $value, $fail) {
                if (!$inboundOrder = InboundOrder::query()->where('entryId', $value)->first()) {
                    return $fail(Helper::trans('reservation.update.entry-not-found'));
                }
                $this->offsetSet('inboundOrder', $inboundOrder);
            }
        ];

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('reservation'),
        ]);
    }
}
