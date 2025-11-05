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

        if ($preData['operator_type'] === $this->typeDelete) {
            // 删除操作
            if ($sfUser) {
                $existingCodes = $sfUser->warehouse_code ?? [];
                $toDeleteCodes = (array) $validatedData['warehouse_code'];

                $newCodes = array_values(array_diff($existingCodes, $toDeleteCodes));

                if (empty($newCodes)) {
                    $res = $sfUser->delete();
                } else {
                    $sfUser->warehouse_code = $newCodes;
                    $res = $sfUser->save();
                }

                return (bool) $res;
            }

            return true;
        }

        if ($preData['operator_type'] === $this->typeCreate) {
            // 新增操作
            $newCodes = (array) $validatedData['warehouse_code'];

            if ($sfUser) {
                $existingCodes = $sfUser->warehouse_code ?? [];
                $merged = array_values(array_unique(array_merge($existingCodes, $newCodes)));

                $sfUser->warehouse_code = $merged;
                $res = $sfUser->save();
            } else {
                $res = SfUser::query()->create([
                    'user_id'        => $userId,
                    'company_code'   => $validatedData['company_code'],
                    'warehouse_code' => $newCodes,
                ]);
            }

            return (bool) $res;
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
