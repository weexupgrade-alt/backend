<?php

namespace App\Services\Business\AsyncTask\Handlers;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Http\Controllers\Admin\WarehouseEntriesController;
use App\Http\Requests\Traits\AdminWarehouseEntriesController\IndexRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 入库订单管理员任务处理器
 *
 * 处理管理员权限下的入库订单导出任务
 * 需要管理员身份认证，处理后台入库订单管理相关的导出操作
 */
class InboundOrdersAdminTaskHandler extends BaseTaskHandler
{
    /**
     * 获取管理员入库订单查询构建器
     *
     * @param Request $request 包含查询条件和管理员ID的HTTP请求
     * 入库订单查询构建器
     * @throws LogicException
     */
    public function getTaskData(Request $request)
    {
        $this->authenticateUser($request, 'AdminUserId', 'admin', AdminUser::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/admin/inbound-orders',
            array_merge($request->all(), ['getIds' => true])
        );
        app()->instance('request', $indexRequest);
        return (new WarehouseEntriesController())->index($indexRequest);
    }

    /**
     * 获取管理员入库订单导出数据
     *
     * @param Request $request HTTP请求对象
     * @param string $orderIds 逗号分隔的订单ID字符串
     * 格式化的入库订单导出数据
     * @return array|JsonResponse
     * @throws LogicException
     */
    public function getExportData(Request $request, string $orderIds)
    {
        $this->authenticateUser($request, 'AdminUserId', 'admin', AdminUser::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/admin/inbound-orders',
            array_merge($request->all(), ['exportExcel' => true, 'ids' => $orderIds, 'getExportList' => true])
        );
        return (new WarehouseEntriesController())->index($indexRequest);
    }
}
