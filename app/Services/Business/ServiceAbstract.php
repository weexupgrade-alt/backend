<?php

namespace App\Services\Business;

use App\Exceptions\LogicException;
use Illuminate\Validation\ValidationException;
use Throwable;

abstract class ServiceAbstract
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

    // 统一入口
    public function handle()
    {
        $this->beforeHandle();
        try {
            $result = $this->run();
            $this->afterHandle($result);
            return $result;
        } catch (Throwable $e) {
            $this->onFailed($e);
            throw $e;
        }
    }

    // 具体业务内容
    protected function run(): mixed
    {
        return 0;
    }

    // 加锁、 某些 特殊校验、
    protected function beforeHandle(): void {}

    protected function afterHandle($result): void {}

    // 释放资源（锁）、 日志记录、
    protected function onFailed(Throwable $e): void {}
}
