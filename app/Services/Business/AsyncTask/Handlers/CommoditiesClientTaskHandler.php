<?php

namespace App\Services\Business\AsyncTask\Handlers;

use App\Exceptions\LogicException;
use App\Http\Controllers\Home\CommoditiesController;
use App\Http\Requests\Traits\CommoditiesController\IndexRequest;
use App\User;
use Illuminate\Http\Request;

/**
 * 产品Client任务处理器
 *
 * 处理Client用户的产品数据导出任务
 * 需要用户身份认证，处理前台产品相关的导出操作
 */
class CommoditiesClientTaskHandler extends BaseTaskHandler
{
    /**
     * 获取Client产品查询构建器
     *
     * @param Request $request 包含查询条件和用户ID的HTTP请求
     * 产品查询构建器
     * @throws LogicException
     */
    public function getTaskData(Request $request)
    {
        $this->authenticateUser($request, 'UserId', 'web', User::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/commodities',
            array_merge($request->all(), ['getIds' => true])
        );
        app()->instance('request', $indexRequest);
        return (new CommoditiesController())->index($indexRequest);
    }

    /**
     * 获取Client产品导出数据
     *
     * @param Request $request HTTP请求对象
     * @param string $orderIds 逗号分隔的订单ID字符串
     * 格式化的产品导出数据
     * @throws LogicException
     */
    public function getExportData(Request $request, string $orderIds)
    {
        $this->authenticateUser($request, 'UserId', 'web', User::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/commodities',
            array_merge($request->all(), ['exportExcel' => true, 'ids' => $orderIds, 'getExportList' => true])
        );
        return (new CommoditiesController())->index($indexRequest);
    }
}
