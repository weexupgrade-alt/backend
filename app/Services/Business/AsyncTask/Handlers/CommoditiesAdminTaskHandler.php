<?php

namespace App\Services\Business\AsyncTask\Handlers;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Http\Controllers\Admin\CommoditiesController;
use App\Http\Requests\Traits\AdminCommoditiesController\IndexRequest;
use Illuminate\Http\Request;

/**
 * 产品管理员任务处理器
 *
 * 处理管理员权限下的产品数据导出任务
 * 需要管理员身份认证，处理后台产品管理相关的导出操作
 */
class CommoditiesAdminTaskHandler extends BaseTaskHandler
{
    /**
     * 获取管理员产品查询构建器
     *
     * @param Request $request 包含查询条件和管理员ID的HTTP请求
     * @throws LogicException
     */
    public function getTaskData(Request $request)
    {
        $this->authenticateUser($request, 'AdminUserId', 'admin', AdminUser::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/admin/commodities',
            array_merge($request->all(), ['getIds' => true])
        );
        app()->instance('request', $indexRequest);
        return (new CommoditiesController())->index($indexRequest);
    }

    /**
     * 获取管理员产品导出数据
     *
     * @param Request $request HTTP请求对象
     * @param string $orderIds 逗号分隔的订单ID字符串
     * @throws LogicException
     */
    public function getExportData(Request $request, string $orderIds)
    {
        $this->authenticateUser($request, 'AdminUserId', 'admin', AdminUser::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/admin/commodities',
            array_merge($request->all(), ['exportExcel' => true, 'ids' => $orderIds, 'getExportList' => true])
        );
        return (new CommoditiesController())->index($indexRequest);
    }
}
