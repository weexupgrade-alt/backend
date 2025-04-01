<?php

namespace App\Services\Business\Inventory\StorageManager;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Services\Inventory\StorageManager\是否转运;
use App\Services\Inventory\StorageManager\清点来源;
use App\Services\Inventory\StorageManager\清点来源ID;

/**
 * 转运头程上架储位推荐管理
 *  当前头程未放满的已占据储位（最多20个储位）+ 1个新的未占据储位（只能是密集区和卡板区）
 */
class TransportShelvesManager extends ShelvesManager
{
    /**
     * @param int $commodityId 产品ID
     * @param int $warehouseId 仓库ID
     * @param int $count 上架的箱子数
     * @param $sourceType       清点来源
     * @param $sourceId         清点来源ID
     * @param $isTransport      是否转运
     * @throws LogicException
     */
    public function __construct(int $commodityId, int $warehouseId, int $count, $sourceType, $sourceId, $sourceUserId, $isTransport = false)
    {
        if (!$isTransport) {
            throw new LogicException('只有转运标识才能调用此ShelvesManager');
        }

        $this->commodityId = $commodityId;
        $this->warehouseId = $warehouseId;
        $this->count = $count;
        $this->sourceType = $sourceType;
        $this->sourceId = $sourceId;
        $this->sourceUserId = $sourceUserId;
        /** @var AdminUser $adminUser */
        $adminUser = auth('admin')->user();
        $this->userId = $adminUser->id;
        if (empty($this->userId)) {
            throw new LogicException('没有查找到当前登陆的账户！');
        }
        $this->isTransport = $isTransport;
        // 实例化仓储管理类
        $this->storageManage = new StorageManager();

        // 创建redis缓存key
        $this->redisCacheKey = vsprintf(self::RECENT_SHELVES_REDIS_KEY_FOR_COMMODITY_ID_AND_WAREHOUSE_ID, [
            $this->sourceType . '-' . $this->sourceId,
            $this->warehouseId,
        ]);

        // 获取商品储位信息
        $this->commodityStorageInfo = $this->storageManage->getTransportStorageInfo($this->sourceId, $this->warehouseId);
    }
}
