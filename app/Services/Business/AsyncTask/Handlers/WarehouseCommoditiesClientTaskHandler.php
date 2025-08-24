<?php

namespace App\Services\Business\AsyncTask\Handlers;

use App\Http\Controllers\Home\WarehouseCommoditiesController;
use App\Http\Requests\Home\WarehouseCommoditiesController\IndexRequest;
use App\User;
use Illuminate\Http\Request;

/**
 * 库存导出Client任务处理器
 *
 * 处理Client用户的库存导出导出任务
 * 需要普通用户身份认证，处理前台库存导出相关的导出操作
 */
class WarehouseCommoditiesClientTaskHandler extends BaseTaskHandler
{
    /**
     * 获取Client库存导出查询构建器
     *
     * @param Request $request 包含查询条件和用户ID的HTTP请求
     */
    public function getTaskData(Request $request)
    {
        $this->authenticateUser($request, 'UserId', 'web', User::class);
        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/warehouse-commodities',
            array_merge($request->all(), ['getIds' => true])
        );
        return (new WarehouseCommoditiesController())->index($indexRequest);
    }

    /**
     * 获取Client库存导出导出数据
     *
     * @param Request $request HTTP请求对象
     * @param string $orderIds 逗号分隔的订单ID字符串
     * 格式化的库存导出导出数据
     */
    public function getExportData(Request $request, string $orderIds)
    {
        $this->authenticateUser($request, 'UserId', 'web', User::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/warehouse-commodities',
            array_merge($request->all(), ['exportExcel' => true, 'ids' => $orderIds, 'getExportList' => true])
        );
        return (new WarehouseCommoditiesController())->index($indexRequest);
    }
}
