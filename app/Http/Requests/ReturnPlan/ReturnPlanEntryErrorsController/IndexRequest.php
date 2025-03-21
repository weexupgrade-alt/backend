<?php

namespace App\Http\Requests\ReturnPlan\ReturnPlanEntryErrorsController;

use App\ReturnPlanEntryError;
use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'state' => [
                'required',
                'string',
                'in:' .
                    implode(
                        ',',
                        [ReturnPlanEntryError::STATE_WAITING_FOR_PROCESS,'finished']
                    ),
            ],
        ];
    }
}
