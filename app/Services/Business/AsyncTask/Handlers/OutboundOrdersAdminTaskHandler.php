<?php

namespace App\Services\Business\AsyncTask\Handlers;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Http\Controllers\Admin\OutboundOrdersController;
use App\Http\Requests\Admin\OutboundOrdersController\IndexRequest;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\Request;

/**
 * 出库订单管理员任务处理器
 *
 * 处理管理员用户的出库订单导出任务
 * 需要进行管理员身份认证，确保具有管理员权限
 */
class OutboundOrdersAdminTaskHandler extends BaseTaskHandler
{
    /**
     * 获取管理员出库订单查询构建器
     *
     * 先进行管理员身份认证，然后创建用于获取出库订单ID列表的请求
     *
     * @param Request $request 包含查询条件和管理员ID的HTTP请求
     * 出库订单查询构建器
     * @throws LogicException
     * @throws BindingResolutionException
     */
    public function getTaskData(Request $request)
    {
        // 进行管理员身份认证
        $this->authenticateUser($request, 'AdminUserId', 'admin', AdminUser::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/admin/outbound-orders',
            array_merge($request->all(), ['getIds' => true])
        );
        // 将请求实例绑定到容器中，供控制器使用
        app()->instance('request', $indexRequest);
        return (new OutboundOrdersController())->index($indexRequest);
    }

    /**
     * 获取管理员出库订单导出数据
     *
     * 根据指定的订单ID获取管理员权限下的出库订单数据用于导出
     *
     * @param Request $request HTTP请求对象
     * @param string $orderIds 逗号分隔的订单ID字符串
     * 格式化的出库订单导出数据
     * @throws BindingResolutionException
     * @throws LogicException
     */
    public function getExportData(Request $request, string $orderIds)
    {
        $this->authenticateUser($request, 'AdminUserId', 'admin', AdminUser::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/outbound-orders',
            array_merge($request->all(), ['exportExcel' => true, 'ids' => $orderIds, 'getExportList' => true])
        );
        return (new OutboundOrdersController())->index($indexRequest);
    }
}
