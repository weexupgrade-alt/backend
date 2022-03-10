<?php

namespace App\Services\BusinessEvents;


use App\BulkWarehouseStorage;
use App\WarehouseStorageRake;

class BusinessEventsContainer extends BusinessEventsAbstract
{
    public static $commodityholds = [];
    public static $commodityReleases = [];
    public static $bulkHolds = [];
    public static $bulkReleases = [];

    public static function appEnd()
    {
        static::dealBulkHoldAfter();
        static::dealBulkReleaseAfter();
        static::dealCommodityHoldAfter();
        static::dealCommodityReleaseAfter();

    }

    protected static function dealBulkHoldAfter()
    {
        if (empty(static::$bulkHolds)) {
            return;
        }
        //获取最新的储位信息
        $containers = self::getBulkWarehouseStorage(static::$bulkHolds);
        $service = app('dispatch_service');
        $service->bulkStorageCheck($containers);
        //清理
        static::$bulkHolds = null;
        static::$bulkHolds = [];
    }

    protected static function dealBulkReleaseAfter()
    {

        if (empty(static::$bulkReleases)) {
            return;
        }
        //获取最新的储位信息
        $containers = self::getBulkWarehouseStorage(static::$bulkReleases);

        //把最新的数据$containers，一次性发给dispatch，让dispatch检查校正。
        $service = app('dispatch_service');
        $service->bulkStorageCheck($containers);

        //清理
        static::$bulkReleases = null;
        static::$bulkReleases = [];
    }

    protected static function dealCommodityHoldAfter()
    {
        if (empty(static::$commodityholds)) {
            return;
        }
        //获取最新的储位信息
        $containers = self::getRakeStorage(static::$commodityholds);
        $service = app('dispatch_service');
        $service->commodityStorageCheck($containers);
        //清理
        static::$commodityholds = null;
        static::$commodityholds = [];
    }

    protected static function dealCommodityReleaseAfter()
    {

        if (empty(static::$commodityReleases)) {
            return;
        }
        //获取最新的储位信息
        $containers = self::getRakeStorage(static::$commodityReleases);

        //把最新的数据$containers，一次性发给dispatch，让dispatch检查校正。
        $service = app('dispatch_service');
        $service->commodityStorageCheck($containers);

        //清理
        static::$commodityReleases = null;
        static::$commodityReleases = [];
    }

    public static function addBulkHold(array $data)
    {
        static::$bulkHolds[] = $data;
    }

    public static function addBulkReleases(array $data)
    {
        static::$bulkReleases[] = $data;
    }


    public static function addCommodityHold(array $data)
    {
        static::$commodityholds[] = $data;
    }

    public static function addCommodityReleases(array $data)
    {
        static::$commodityReleases[] = $data;
    }

    private static function getBulkWarehouseStorage($data)
    {
        $containers = [];
        foreach ($data as $k => $c) {
            $_container = BulkWarehouseStorage::where(
                [
                    'container_id' => $c['container_id'],
                    'warehouse_id' => $c['warehouse_id'],
                ]
            )->first();
            $containers[$k] = [
                'id' =>   $_container->id,
                'container_id' => $_container->container_id,
                'type' => $_container->type,
                'warehouse_id' => $_container->warehouse_id,
                'user_id' => $_container->user_id,
            ];
        }

        return $containers;
    }


    /**
     * 获取小包流通区储位信息
     *
     * @param [type] $data
     * @return void
     */
    private static function getRakeStorage($data) {
        $containers = [];
        foreach ($data as $k => $c) {
            $_container = WarehouseStorageRake::where(
                [
                    'container_id' => $c['container_id'],
                    'warehouse_id' => $c['warehouse_id'],
                ]
            )->first();
            $containers[$k] = [
                'id' =>   $_container->id,
                'container_id' => $_container->container_id,
                'commodity_id' => $_container->commodity_id,
                'warehouse_id' => $_container->warehouse_id,
            ];
        }

        return $containers;
    }
}
