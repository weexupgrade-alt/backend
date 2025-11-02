<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Throwable;

class SfUserService extends SfService
{
    // 新增变量
    protected string $typeCreate = 'create';
    // 删除变量
    protected string $typeDelete = 'delete';

    /**
     * @desc 保存顺丰抽象层货主信息
     *
     * @param array $sfUserParams
     * @param int $userId
     *
     * @return bool
     * @throws ValidationException
     * @throws LogicException|Throwable
     */
    public function storeSfUser(array $sfUserParams, int $userId): bool
    {
        $preData = Helper::arrayKeyToSnake($sfUserParams);
        $rules = self::getValidateRules($this->getRules());
        $validatedData = validator($preData, $rules)->validate();

        // 判断仓库编码是否存在
        SfTools::getWarehouse($validatedData['warehouse_code']);
        // 查询货主信息
        $sfUser = SfUser::query()->where([
            'user_id' => $userId,
            'company_code' => $validatedData['company_code'],
        ])->first();

        if ($preData['operator_type'] == $this->typeDelete) {// 删除操作
            // 查询是否已存在该货主 - 如果存在则删除
            if ($sfUser) {
                $res = $sfUser->delete();
                return (bool)$res;
            }
            // 如果不存在，也认为删除成功
            return true;
        } elseif ($preData['operator_type'] == $this->typeCreate) {// 新增|更新操作
            // 新增|更新操作
            $result = SfUser::query()->updateOrCreate(
                [
                    'user_id'      => $userId,
                    'company_code' => $validatedData['company_code'],
                ],
                [
                    'warehouse_code' => $validatedData['warehouse_code'],
                ]
            );
            return (bool)$result;
        }

        throw new LogicException('Operation type error');
    }

    /**
     * @desc 获取验证规则
     *
     * @return array
     */
    public function getRules(): array
    {
        return [
            'company_code'   => ['required', 'string', 'max:255'],   // 货主编码
            'warehouse_code' => ['required', 'string', 'max:255'],   // 仓库编码
        ];
    }
}
