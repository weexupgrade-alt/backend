<?php

namespace App\Http\Controllers\Admin;

use App\AdminUser;
use App\BulkOutboundOrder;
use App\OutboundOrder;
use App\Services\Notify\Feishu;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;


/**
 * @whj-notice
 */
class ReminderSortingController extends BaseController
{
    public $warehouseUtcList = [
        '1' => 'America/Chicago', // -6
        '2' => 'America/Los_Angeles',  // -8
        '3' => 'America/New_York', // -5
        '11' => 'America/Chicago', // -6
    ];

    // 以下管理员不管什么时候都可以查看到数据
    private $superAdminIds = [
        '483271084863524864', // 鹏程
        '521946982743412736', // 兴辉
        '395049048668770304', // wuhuaji
        '358783088840544256', // 阿亮
        '348691771548770304', // 祝融
    ];

    /**
     * 提醒管理员进行分拣的接口
     */
    public function index()
    {
        // 获取管理员信息
        /** @var AdminUser $adminUser */
        $adminUser = auth('admin')->user();
        $adminWarehouseId = intval($adminUser->default_warehouse);

        $superAdminIds = $this->superAdminIds;
        // 默认返回
        $returnData = [
            'outboundCount' => 0,
            'bulkOutboundCount' => 0,
        ];

        // 缓存数据前的判断
        $adminUserRole = $adminUser->role;
        $adminUserRoleName = $adminUserRole->name;
        // 几个特殊的管理员可以直接看到数据
        $adminId = $adminUser->id;

        $filterRoleName = ['超级管理', 'ROOT', 'OPERATION', 'OPERATION_MANAGER'];
        $filterWarehouseIds = [1, 2, 3, 11];

        // 缓存时间， 暂定1分钟,
        $cacheSeconds = 60;

        // 不是这4个角色则不需要提醒
        if (!in_array($adminUserRoleName, $filterRoleName)) {
            return $this->response($returnData);
        }
        // 不是这4个仓库则不需要提醒
        if (!in_array($adminWarehouseId, $filterWarehouseIds)) {
            return $this->response($returnData);
        }

        // 获取仓库数据
        $warehouseCacheKey = 'warehouse-get-data-for-id-' . $adminWarehouseId;
        /** @var Warehouse $warehouse */
        $warehouse = Cache::remember($warehouseCacheKey, $cacheSeconds, function () use ($adminWarehouseId) {
            return Warehouse::query()->find($adminWarehouseId);
        });

        // 拿取仓库对应时区
        // carbon 可用时区类型为：Etc/GMT+6
        $utcTimezone = $warehouse->gmt_offset;
        if (empty($utcTimezone)) {
            // 仓库未设置时区推送条消息
            Feishu::sendNotifyText('仓库id为：' . $adminWarehouseId . ' 的仓库没有设置GMT时间偏移，请立即处理！！', Feishu::LEVEL_ERROR, []);
            return $this->response($returnData);
        }
        // 数据没变更过来之前，先做个兼容
        if ($utcTimezone == 'gmt-6') {
            $utcTimezone = $this->warehouseUtcList[$adminWarehouseId];
        }

        // 有几个特殊的管理员，时区不一样
        if (in_array($adminId, $superAdminIds)) {
            $utcTimezone = 'Etc/GMT-8';
        }

        // 继续查看当前时间是否符合当地时区的13点到19点
        $nowH = Carbon::now()->setTimezone($utcTimezone)->format('H');
        // 判断小时如果不是处于 13点 到 19点之间，那么不提醒
        // 特殊管理员不受限制
        if (!in_array($adminId, $superAdminIds)) {
            if ($nowH < 13 || $nowH >= 19) {
                return $this->response($returnData);
            }
        }

        // 考虑超级管理员情况, 缓存应该区别开
        $isSuperAdmin = 0;
        if (in_array($adminUser->id, $superAdminIds)) {
            $isSuperAdmin = 1;
        }
        $key = 'reminder-sorting-warehouse-id-' . $adminWarehouseId . '-is-super-' . $isSuperAdmin;
        $returnData = Cache::remember($key, $cacheSeconds, function () use (
            $adminWarehouseId,
            $utcTimezone
        ) {
            // 拿取下对应仓库时区的当前时间, 找到对应的中午12点， 然后转化成系统时区，进行数据库查询
            $nowY = Carbon::now()->setTimezone($utcTimezone)->format('Y');
            $nowM = Carbon::now()->setTimezone($utcTimezone)->format('m');
            $nowD = Carbon::now()->setTimezone($utcTimezone)->format('d');
            $dateTimeInUtc = Carbon::create(
                intval($nowY),
                intval($nowM),
                intval($nowD),
                12,
                0,
                0,
                $utcTimezone
            );

            // 将这个nowData 转换为当前系统时区
            $systemTimezone = config('app.timezone');
            $utcNoonDate = $dateTimeInUtc->setTimezone($systemTimezone);
            // 开始查询小包订单
            $outboundCount = OutboundOrder::query()
                ->where([
                    'warehouse_id' => $adminWarehouseId,
                    'state' => OutboundOrder::STATE_WAITING_FOR_SORT,
                    'stock_sufficiency' => true,
                ])
                ->where('created_at', '<', $utcNoonDate)
                ->count();

            // 开始查询大宗订单
            $bulkOutboundCount = BulkOutboundOrder::query()
                ->where([
                    'warehouse_id' => $adminWarehouseId,
                    'state' => BulkOutboundOrder::STATE_WAITING_FOR_SORT,
                    'stock_sufficiency' => true,
                ])
                ->where('created_at', '<', $utcNoonDate)
                ->count();

            $returnData['outboundCount'] = $outboundCount;
            $returnData['bulkOutboundCount'] = $bulkOutboundCount;

            return $returnData;
        });
        return $this->response($returnData);
    }
}
