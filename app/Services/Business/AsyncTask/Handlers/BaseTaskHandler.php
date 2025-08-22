<?php

namespace App\Services\Business\AsyncTask\Handlers;

use App\Services\Business\AsyncTask\TaskHandlerInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * 基础任务处理器抽象类
 *
 * 为所有任务处理器提供通用的功能实现
 * 包含用户认证、请求创建等公共逻辑，避免代码重复
 * 使用模板方法模式，子类只需实现具体的业务逻辑
 */
abstract class BaseTaskHandler implements TaskHandlerInterface
{
    /**
     * 用户身份认证
     *
     * 根据指定的用户ID和认证守卫进行用户登录
     * 确保后续操作在正确的用户上下文中执行，保证数据权限的正确性
     *
     * @param Request $request HTTP请求对象
     * @param string $userIdKey 请求中用户ID的参数名
     * @param string $guard Laravel认证守卫名称（如：web, admin）
     * @param string $userModel 用户模型类名（如：User::class, AdminUser::class）
     * @return void
     * @throws \InvalidArgumentException 当用户ID缺失或用户不存在时抛出异常
     */
    protected function authenticateUser(Request $request, string $userIdKey, string $guard, string $userModel): void
    {
        // 获取用户ID
        $userId = $request->input($userIdKey);
        if (!$userId) {
            throw new \InvalidArgumentException("{$userIdKey} is required");
        }

        // 查找用户
        $user = $userModel::find($userId);

        if (!$user) {
            throw new \InvalidArgumentException("User not found");
        }

        // 使用指定的守卫登录用户
        /** @psalm-suppress InvalidArgument */
        Auth::guard($guard)->login($user);
    }

    /**
     * 创建Laravel Request实例
     *
     * 使用指定的请求类、URI和参数创建Request实例
     * 统一请求创建逻辑，确保所有处理器使用相同的方式创建请求
     *
     * @param string $requestClass Request类的完整类名
     * @param string $uri 请求URI
     * @param array $params 请求参数数组
     */
    protected function createRequest(string $requestClass, string $uri, array $params)
    {
        $indexRequest = $requestClass::create($uri, 'GET', $params);
        $indexRequest->setMethod('GET');
        return $indexRequest;
    }
}
