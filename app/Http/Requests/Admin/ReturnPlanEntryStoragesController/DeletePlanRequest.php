<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryStoragesController;

use App\Helper;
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
                        return $fail(Helper::trans('return-plan-entry-storages.delete-plan.ids-cannot-be-empty'));
                    }
                    foreach ($ids as $id) {
                        if (!ctype_digit($id)) {
                            return $fail(Helper::trans('return-plan-entry-storages.delete-plan.ids-must-be-integers'));
                        }
                    }
                },
            ],
        ];
    }
}
