<?php

namespace App\Services\Business\AsyncTask\Handlers;

use App\Exceptions\LogicException;
use App\Http\Controllers\Home\InventoryLogsController;
use App\Http\Requests\Home\InventoryLogsController\IndexRequest;
use App\User;
use Illuminate\Http\Request;

/**
 * 库存导出任务处理器
 *
 * 处理库存变动日志的导出任务
 * 需要普通用户身份认证，处理库存导出相关的导出操作
 */
class InventoryLogTaskHandler extends BaseTaskHandler
{
    /**
     * 获取库存导出查询构建器
     *
     * @param Request $request 包含查询条件和用户ID的HTTP请求
     * 库存导出查询构建器
     * @throws LogicException
     */
    public function getTaskData(Request $request)
    {
        $this->authenticateUser($request, 'UserId', 'web', User::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/inventory_logs',
            array_merge($request->all(), ['getIds' => true])
        );
        return (new InventoryLogsController())->index($indexRequest);
    }

    /**
     * 获取库存导出数据
     *
     * @param Request $request HTTP请求对象
     * @param string $orderIds 逗号分隔的订单ID字符串
     * 格式化的库存导出数据
     * @throws LogicException
     */
    public function getExportData(Request $request, string $orderIds)
    {
        $this->authenticateUser($request, 'UserId', 'web', User::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/inventory_logs',
            array_merge($request->all(), ['exportExcel' => true, 'ids' => $orderIds, 'getExportList' => true])
        );
        return (new InventoryLogsController())->index($indexRequest);
    }
}
