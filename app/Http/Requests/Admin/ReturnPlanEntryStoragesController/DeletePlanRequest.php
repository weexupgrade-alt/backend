<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryStoragesController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class DeletePlanRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'ids' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    $ids = explode(',', $value);
                    /** @phpstan-ignore-next-line */
                    if (empty($ids)) {
                        return $fail('ids 不能为空');
                    }
                    foreach ($ids as $id) {
                        if (!ctype_digit($id)) {
                            return $fail("ids 必须是逗号分隔的整数");
                        }
                    }
                },
            ],
        ];
    }
}
