<?php

namespace App\Http\Controllers\Api\SfExpress;

use App\Exceptions\LogicException;
use App\Http\Requests\SfExpress\UsersController\UsersControllerRequest;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfUserService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Http\Request;
use App\Models\SfExpress\SfUser;
use Illuminate\Support\Facades\DB;

class UsersController extends SfExpressController
{
    /**
     * @desc 创建｜删除 WMS货主同步接口
     *
     * 3.32 WMS货主同步接口 TRANSFER_ORDER_SERVICE
     *
     * @param Request $request
     * @return array
     *
     * @example 请求示例:
     *  {
     *    "companyCode": "ZMT", // 货主编码
     *    "warehouseCode": "ZIPTO_CA1", // 仓库编码
     *    "operatorType": "create" // 创建｜删除
     *  }
     */
    public function store(Request $request): array
    {
        $params = $request->all();
        $userId = SfTools::getSfUserId();
        $requestValidator = new UsersControllerRequest();
        try {
            $validator = validator($params, $requestValidator->rules(), $requestValidator->messages());
            if ($validator->fails()) {
                throw new LogicException($validator->errors()->first());
            }

            $response = DB::transaction(function () use ($params, $userId) {
                $service = SfService::getService(SfUser::class);
                /** @var SfUserService $service */
                return $service->storeSfUser($params, $userId);
            });

            if ($response) {
                return [
                    'result' => true,
                    'code' => '1',
                    'data' => [],
                    'message' => ''
                ];
            } else {
                return [
                    'result' => false,
                    'code' => '2',
                    'data' => [],
                    'message' => ''
                ];
            }
        } catch (\Throwable $e) {
            return [
                'result' => false,
                'code' => '2',
                'data' => [],
                'message' => $e->getMessage()
            ];
        }
    }
}
