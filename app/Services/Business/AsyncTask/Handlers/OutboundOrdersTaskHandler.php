<?php

namespace App\Services\Business\AsyncTask\Handlers;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Home\OutboundOrdersController;
use App\Http\Requests\Home\OutboundOrdersController\IndexRequest;
use App\User;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\Request;

/**
 * 出库订单Client任务处理器
 *
 * 处理Client用户的出库订单导出任务
 * 不需要特殊的用户认证，直接使用当前登录用户的权限
 */
class OutboundOrdersTaskHandler extends BaseTaskHandler
{
    /**
     * 获取出库订单查询构建器
     *
     * 创建用于获取出库订单ID列表的请求，添加getIds标识
     *
     * 出库订单查询构建器
     * @param Request $request 包含查询条件的HTTP请求
     * @throws LogicException
     * @throws BindingResolutionException
     */
    public function getTaskData(Request $request)
    {
        $this->authenticateUser($request, 'UserId', 'web', User::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/outbound-orders',
            array_merge($request->all(), ['getIds' => true])
        );
        return (new OutboundOrdersController())->index($indexRequest);
    }

    /**
     * 获取出库订单导出数据
     *
     * 根据指定的订单ID获取实际的出库订单数据用于导出
     * 格式化的出库订单导出数据
     *
     * @param Request $request HTTP请求对象
     * @param string $orderIds 逗号分隔的订单ID字符串
     * @throws BindingResolutionException
     * @throws LogicException
     */
    public function getExportData(Request $request, string $orderIds)
    {
        $this->authenticateUser($request, 'UserId', 'web', User::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/outbound-orders',
            array_merge($request->all(), ['exportExcel' => true, 'ids' => $orderIds, 'getExportList' => true])
        );
        return (new OutboundOrdersController())->index($indexRequest);
    }
}
