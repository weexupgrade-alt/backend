<?php

namespace App\Services\Business\AsyncTask\Handlers;

use App\Exceptions\LogicException;
use App\Http\Controllers\Home\WarehouseEntriesController;
use App\Http\Requests\Traits\WarehouseEntriesController\IndexRequest;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 入库订单Client任务处理器
 *
 * 处理Client用户的入库订单导出任务
 * 需要普通用户身份认证，处理前台入库订单相关的导出操作
 */
class InboundOrdersClientTaskHandler extends BaseTaskHandler
{
    /**
     * 获取Client入库订单查询构建器
     *
     * @param Request $request 包含查询条件和用户ID的HTTP请求
     * 入库订单查询构建器
     * @throws LogicException
     */
    public function getTaskData(Request $request)
    {
        $this->authenticateUser($request, 'UserId', 'web', User::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/inbound-orders',
            array_merge($request->all(), ['getIds' => true])
        );
        return (new WarehouseEntriesController())->index($indexRequest);
    }

    /**
     * 获取Client入库订单导出数据
     *
     * @param Request $request HTTP请求对象
     * @param string $orderIds 逗号分隔的订单ID字符串
     * 格式化的入库订单导出数据
     * @return array|JsonResponse
     * @throws LogicException
     */
    public function getExportData(Request $request, string $orderIds)
    {
        $this->authenticateUser($request, 'UserId', 'web', User::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/inbound-orders',
            array_merge($request->all(), ['exportExcel' => true, 'ids' => $orderIds, 'getExportList' => true])
        );
        return (new WarehouseEntriesController())->index($indexRequest);
    }
}
