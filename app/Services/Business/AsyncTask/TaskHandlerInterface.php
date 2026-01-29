<?php

namespace App\Services\Business\AsyncTask;

use Illuminate\Http\Request;

/**
 * 任务处理器接口
 *
 * 定义了所有任务处理器必须实现的方法
 * 使用策略模式，每种导出类型都有对应的处理器实现此接口
 */
interface TaskHandlerInterface
{
    /**
     * 获取任务查询数据
     *
     * 根据请求参数构建查询构建器，用于获取需要导出的数据ID列表
     * 此方法在数据预处理阶段调用，用于收集所有符合条件的记录ID
     *
     * @param Request $request HTTP请求对象，包含查询条件和参数
     */
    public function getTaskData(Request $request);

    /**
     * 获取导出数据
     *
     * 根据指定的订单ID获取实际的导出数据
     * 此方法在分批导出阶段调用，每次处理一批数据
     *
     * @param Request $request HTTP请求对象，包含导出参数
     * @param string $orderIds 逗号分隔的订单ID字符串
     */
    public function getExportData(Request $request, string $orderIds);
}
