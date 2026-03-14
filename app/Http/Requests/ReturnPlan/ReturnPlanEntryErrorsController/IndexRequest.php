<?php

namespace App\Http\Requests\ReturnPlan\ReturnPlanEntryErrorsController;

use App\ReturnPlanEntryError;
use App\Http\Requests\Request;

class IndexRequest extends Request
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
