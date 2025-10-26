<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class SfUserService extends SfService
{
    /**
     * @desc 保存顺丰抽象层货主信息
     *
     * @param  array  $sfUser
     * @param  int    $userId
     *
     * @return Builder|Model
     * @throws ValidationException
     * @throws LogicException
     */
    public function storeSfUser(array $sfUser, int $userId): Model|Builder
    {
        $preData = Helper::arrayKeyToSnake($sfUser);
        $rules = self::getValidateRules($this->getRules());
        $validatedData = validator($preData, $rules)->validate();

        // 业务规则验证
        $this->check($validatedData);

        $validatedData['user_id'] = $userId;
        $validatedData['active'] = $this->getActive($validatedData);

        return SfUser::query()->updateOrCreate(
            [
                'company_code' => $validatedData['company_code'],
            ],
            $validatedData
        );
    }

    /**
     * @desc 获取验证规则
     *
     * @return array
     */
    public function getRules(): array
    {
        $yesNoRule = 'in:Y,N';

        $rules = [
            'transaction_id'        => ['required', 'string', 'max:32'],   // 事务ID，用于重复请求去重
            'company_code'          => ['required', 'string', 'max:32'],   // 货主编码
            'vendor_code'           => ['required', 'string', 'max:32'],   // 供应商编码
            'vendor_name'           => ['required', 'string', 'max:256'],  // 供应商名称
            // todo 是否继承的供应商（文档必选，示例非必选）
            'vendor_name_inherited' => ['nullable', 'string', 'max:1'],
            // todo 国家（文档必选，示例非必选）
            'country'               => ['nullable', 'string', 'max:64'],
            // todo 省份（文档必选，示例非必选）
            'province'              => ['nullable', 'string', 'max:128'],
            // todo 城市（文档必选，示例非必选）
            'city'                  => ['nullable', 'string', 'max:128'],
            // todo 是否有效（文档字段 active，示例字段 is_active）
            'active'                => ['nullable', 'string', 'max:1', $yesNoRule],
            'is_active'             => ['nullable', 'string', 'max:1', $yesNoRule],
            'attention_to'          => ['nullable', 'string', 'max:64'],   // 联系人
            'phone_num'             => ['nullable', 'string', 'max:64'],   // 电话
            'fax_num'               => ['nullable', 'string', 'max:32'],   // 传真
            'email_address'         => ['nullable', 'string', 'email', 'max:64'], // 邮箱
            'address1'              => ['nullable', 'string', 'max:512'],  // 地址1
            'address2'              => ['nullable', 'string', 'max:512'],  // 地址2
            'address3'              => ['nullable', 'string', 'max:512'],  // 地址3
            'area'                  => ['nullable', 'string', 'max:128'],  // 区/县
            'zip_code'              => ['nullable', 'string', 'max:32'],   // 邮编
        ];

        // 动态添加 user_def1 ~ user_def8
        $userDefRules = [];
        for ($i = 1; $i <= 8; $i++) {
            $userDefRules["user_def{$i}"] = ['nullable', 'string', 'max:512']; // 用户自定义字段
        }
        return array_merge($rules, $userDefRules);
    }

    /**
     * @param $validatedData
     *
     * @return string
     *
     * 获取状态
     */
    public function getActive($validatedData): string
    {
        // todo 是否有效（文档字段 active，示例字段 is_active）
        if (isset($validatedData['active'])) {
            return $validatedData['active'] === 'Y' ? 'Y' : 'N';
        }
        if (isset($validatedData['is_active'])) {
            return $validatedData['is_active'] === 'Y' ? 'Y' : 'N';
        }
        return 'Y';
    }

    /**
     * @desc 业务规则验证
     *
     * @param $validatedData
     *
     * @return void
     * @throws LogicException
     */
    private function check($validatedData): void
    {
        // TODO 根据实际情况看是抛异常还是返回成功
        $transactionId = $validatedData['transaction_id'] ?? '';
        if (SfUser::query()->where('transaction_id', $transactionId)->exists()) {
            throw new LogicException('Duplicate TransactionId: ' . $transactionId);
        }
    }
}
