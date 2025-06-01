<?php

namespace App\Http\Requests\Admin\ReservationController;

use App\Helper;
use App\InboundOrderReservation;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class DestoryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'bail',
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    if (!$reservation = InboundOrderReservation::query()->find($value)) {
                        return $fail(Helper::trans('reservation.destory.not-exist'));
                    }

                    $this->offsetSet('reservation', $reservation);
                },
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('reservation'),
        ]);
    }
}
