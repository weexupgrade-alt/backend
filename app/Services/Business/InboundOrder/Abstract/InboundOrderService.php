<?php

namespace App\Services\Business\InboundOrder\Abstract;

use App\Exceptions\LogicException;
use Illuminate\Validation\ValidationException;

abstract class InboundOrderService
{
    // 各个业务内容的验证规则
    public array $rules = [];

    // 是否针对进来的数据进行验证
    public bool $isValidate = true;

    // 进来的数据
    public array $data;

    /**
     * @throws LogicException
     */
    public function __construct($data)
    {
        // 针对数据进行验证
        if ($this->isValidate) {
            try {
                foreach ($this->rules as $rule) {
                    $data = validator($data, $rule::rules($this->data), $rule::messages($this->data))->validate();
                }
            } catch (ValidationException $e) {
                /** @psalm-suppress InvalidArgument */
                throw new LogicException($e->validator->errors()->first());
            }
        }
        $this->data = $data;
    }
}
