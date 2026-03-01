<?php

namespace App\Services\Business\Inventory\StorageManager;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;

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
     * @param string|mixed $sourceType       清点来源
     * @param string|mixed $sourceId         清点来源ID
     * @param bool|mixed $isTransport      是否转运
     * @throws LogicException
     */
    public function __construct(
        int $commodityId,
        int $warehouseId,
        int $count,
        $sourceType,
        $sourceId,
        $sourceUserId,
        $isTransport = false,
        $isLargeVolume = false
    ) {
        if (!$isTransport) {
            throw new LogicException(Helper::trans('transport-shelves.construct.only-transport-allowed'));
        }

        $this->commodityId = $commodityId;
        $this->warehouseId = $warehouseId;
        $this->count = $count;
        $this->sourceType = $sourceType;
        $this->sourceId = $sourceId;
        $this->sourceUserId = $sourceUserId;
        $this->isLargeVolume = $isLargeVolume;
        /** @var AdminUser $adminUser */
        $adminUser = auth('admin')->user();
        $this->userId = $adminUser->id;
        if (empty($this->userId)) {
            throw new LogicException(Helper::trans('transport-shelves.construct.user-not-found'));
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
        /** @psalm-suppress all */
        $this->commodityStorageInfo = $this->storageManage->getTransportStorageInfo(
            $this->sourceId,
            $this->warehouseId
        );
    }
}
