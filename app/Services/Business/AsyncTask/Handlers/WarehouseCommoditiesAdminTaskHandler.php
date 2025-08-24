<?php

namespace App\Services\Business\AsyncTask\Handlers;

use App\AdminUser;
use App\Http\Controllers\Admin\WarehouseCommoditiesController;
use App\Http\Requests\Admin\WarehouseCommoditiesController\IndexRequest;
use Illuminate\Http\Request;

/**
 * 库存管理员任务处理器
 *
 * 处理管理员权限下的库存导出任务
 * 需要管理员身份认证，处理后台库存管理相关的导出操作
 */
class WarehouseCommoditiesAdminTaskHandler extends BaseTaskHandler
{
    /**
     * 获取管理员库存查询构建器
     *
     * @param Request $request 包含查询条件和管理员ID的HTTP请求
     */
    public function getTaskData(Request $request)
    {
        $this->authenticateUser($request, 'AdminUserId', 'admin', AdminUser::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/admin/warehouse-commodities',
            array_merge($request->all(), ['getIds' => true])
        );
        return (new WarehouseCommoditiesController())->index($indexRequest);
    }

    /**
     * 获取管理员库存导出数据
     *
     * @param Request $request HTTP请求对象
     * @param string $orderIds 逗号分隔的订单ID字符串
     * 格式化的库存导出数据
     */
    public function getExportData(Request $request, string $orderIds)
    {
        $this->authenticateUser($request, 'AdminUserId', 'admin', AdminUser::class);

        $indexRequest = $this->createRequest(
            IndexRequest::class,
            '/admin/warehouse-commodities',
            array_merge($request->all(), ['exportExcel' => true, 'ids' => $orderIds, 'getExportList' => true])
        );
        return (new WarehouseCommoditiesController())->index($indexRequest);
    }
}
