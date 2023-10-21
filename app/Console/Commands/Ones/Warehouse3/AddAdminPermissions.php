<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\AdminRole;
use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AddAdminPermissions extends Command
{
    protected $signature = 'ones:warehouse3:add-admin-permissions';

    protected $description = '储位3.0上线后，处理管理员角色权限问题';

    public function handle()
    {
        // 在这里将需要增加的权限根据类别列好
        // 零星上架
        $addScatteredPutAway = [
            'warehouse-storages' => [
                'admin.warehouse-entries.recommend',  // 推荐储位
                'admin.scattered-put-away.shelves',  // 零星上架
                'admin.warehouse-storage.container'  // 获取储位信息
            ],
        ];
        // 零星下架
        $addScatteredOut = [
            'warehouse-storages' => [
                'admin.storage-task.list', // 下架任务列表
                'admin.storage-task.finish', // 下架任务完成
                'admin.storage-task.show', // 下架任务详情
                'admin.storage-task.cancel', // 下架任务取消
                'admin.storage-task.start', // 下架任务开始
                'admin.storage-task.create-scatterd-deduce', // 创建零星下架任务
                'admin.warehouse-commodities.containers', // 获得商品占据储位
            ],
        ];
        $outTempList = [
            'warehouse-storages' => [
                'admin.storage-task.list', // 下架任务列表
                'admin.storage-task.create-outbound-transfer', // 订单补货
                'admin.storage-task.finish', // 下架任务完成
                'admin.storage-task.finish-bulk-commodity', // 小转大完成
                'admin.storage-task.show', // 下架任务详情
                'admin.storage-task.cancel', // 下架任务取消
                'admin.storage-task.start', // 下架任务开始
                'admin.storage-task.reject', // 下架任务拒绝
                'admin.storage-task.can-transfer-list', // 储位可补货列表
                'admin.storage-task.create-transfer', // 创建手动补货任务
                'admin.storage-task.create-scatterd-deduce', // 创建零星下架任务
                'admin.storage-task.commodity-transfer-search', // 商品转移搜索
                'admin.storage-task.commodity-transfer-create', // 商品转移创建
                'admin.storage-task.commodity-transfer-finish', // 商品转移完成
                'admin.warehouse-commodities.containers', // 获得商品占据储位
                'admin.warehouse-commodities.update-container', // 修改储位最大容量
            ],
        ];
        // 头程上架
        $addDoPutAway = [
            'warehouse-storages' => [
                'admin.warehouse-entries.recommend',  // 推荐储位
                'admin.warehouse-storage.container',  // 获取储位信息
                'admin.warehouse-storage.stock-take', // 提交清点商品数据
                'admin.warehouse-storage.get-stock-take', // 获取对应订单商品清点数据
                'admin.warehouse-storage.stock-take-print', // 修改清点单打印
                'admin.warehouse-entries.put-away',  // 小包头程单上架
            ],
        ];
        // 退件上架
        $addReturn = [
            'warehouse-storages' => [
                'admin.warehouse-entries.recommend',  // 推荐储位
                'admin.scattered-put-away.shelves',  // 零星上架
                'admin.warehouse-storage.container',  // 获取储位信息
                'admin.warehouse-storage.stock-take', // 提交清点商品数据
                'admin.warehouse-storage.get-stock-take', // 获取对应订单商品清点数据
                'admin.warehouse-storage.stock-take-print', // 修改清点单打印
            ],
        ];
        // 小包出库
        $addOutboundOrder = [
            'warehouse-storages' => [
                'admin.storage-task.create-outbound-transfer', // 订单补货
                'admin.storage-task.finish', // 下架任务完成
                'admin.storage-task.show', // 下架任务详情
            ],
        ];
        // 小包储位查询
        $addStorageSearch = [
            'warehouse-storages' => [
                'admin.warehouse-commodities.containers', // 获得商品占据储位
                'admin.warehouse-commodities.update-container', // 修改储位最大容量
            ]
        ];
        // 大转小
        $addBulkToCommodity = [
            'warehouse-storages' => [
                'admin.warehouse-entries.recommend',  // 推荐储位
                'admin.warehouse-storage.container',  // 获取储位信息
                'admin.storage-task.list', // 下架任务列表
                'admin.storage-task.finish-bulk-commodity', // 下架任务完成
                'admin.storage-task.show', // 下架任务详情
                'admin.storage-task.cancel', // 下架任务取消
                'admin.storage-task.start', // 下架任务开始
                'admin.storage-task.reject', // 下架任务拒绝
            ],
        ];
        // 小转大
        $addCommodityToBulk = [
            'warehouse-storages' => [
                'admin.storage-task.list', // 下架任务列表
                'admin.storage-task.create-outbound-transfer', // 订单补货
                'admin.storage-task.finish', // 下架任务完成
                'admin.storage-task.finish-bulk-commodity', // 小转大完成
                'admin.storage-task.show', // 下架任务详情
                'admin.storage-task.cancel', // 下架任务取消
                'admin.storage-task.start', // 下架任务开始
                'admin.storage-task.reject', // 下架任务拒绝
                'admin.storage-task.can-transfer-list', // 储位可补货列表
                'admin.storage-task.create-transfer', // 创建手动补货任务
                'admin.warehouse-commodities.containers', // 获得商品占据储位
            ]
        ];
        $roles = AdminRole::all();
        try {
            DB::transaction(function () use ($roles, $addDoPutAway, $addScatteredPutAway, $addScatteredOut, $addReturn, $addOutboundOrder, $addStorageSearch) {
                foreach ($roles as $role) {
                    $current_permission = $role->permissions;
                    Helper::writeLog("role_add_permission", "当前角色权限：" . json_encode($current_permission));
                    foreach ($current_permission as $warehouse => &$menu) {
                        // 开始循环每一个仓库的权限
                        // 查看头程上架权限是否存在
                        if (isset($menu['warehouse-entries'])) {
                            if (in_array('admin.warehouse-entries.put-away,admin.warehouse-entries.do-put-away,admin.warehouse-entries.change-state,admin.warehouse-entries.search', $menu['warehouse-entries'])) {
                                // 说明有头程上架权限，那么继续新增新的权限
                                $menu = $this->addPermission($addDoPutAway, $menu);
                            }
                        }
                        // 查看零星上架权限是否存在
                        if (isset($menu['warehouse-storages'])) {
                            if (in_array('admin.scattered-put-away.index,admin.scattered-put-away.update', $menu['warehouse-storages'])) {
                                // 零星上架
                                $menu = $this->addPermission($addScatteredPutAway, $menu);
                                // 零星下架
                                $menu = $this->addPermission($addScatteredOut, $menu);
                            }
                        }
                        // 退件上架
                        if (isset($menu['return-orders'])) {
                            if (in_array('admin.order-items.put-away,admin.return-orders.put-away', $menu['return-orders'])) {
                                $menu = $this->addPermission($addReturn, $menu);
                            }
                        }
                        // 小包出库单
                        if (isset($menu['outbound-orders-scan'])) {
                            if (in_array('admin.batch-outbound-orders.create,admin.batch-outbound-orders.store', $menu['outbound-orders-scan'])) {
                                $menu = $this->addPermission($addOutboundOrder, $menu);
                            }
                        }
                        // 小包储位查询
                        if (isset($menu['warehouse-storages'])) {
                            if (in_array('admin.warehouse-commodities.index,admin.warehouse-commodities.index.export-excel', $menu['warehouse-storages'])) {
                                $menu = $this->addPermission($addStorageSearch, $menu);
                            }
                        }
                        // 大转小 or 大转小应该是要指定管理员了
                    }
                    $role->permissions = $current_permission;
                    $role->save();
                    Helper::writeLog("role_add_permission", "更新权限为：" . json_encode($current_permission));
                }
            });
        } catch (\Throwable $e) {
            print_r($e->getMessage());
            echo PHP_EOL;
            print_r($e->getTraceAsString());
            die;
        }

        $this->info('处理完毕');
    }

    private function addPermission($perList, $menu)
    {
        foreach ($perList as $name => $valueArr) {
            foreach ($valueArr as $value) {
                if (in_array($value, $menu[$name])) {
                    // 说明已经有这个权限了，那么跳过
                    continue;
                }
                // 执行添加权限的操作
                $menu[$name][] = $value;
            }
        }
        return $menu;
    }
}
