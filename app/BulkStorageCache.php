<?php

namespace App;

class BulkStorageCache
{
    private $changedStorages = [];

    public function result()
    {
        return $this->changedStorages;
    }

    public function cacheChangedStorage($containerID, $container, $warehouseID, $tracking, $count)
    {
        /*
         * [
         *   [
         *     'container_id' => '',
         *     'tracking' => '',
         *     'warehouse_id' => '',
         *     'count' => ''
         *   ]
         * ]
         */
        $found = null;
        foreach ($this->changedStorages as $key => $storage) {
            if (
                $storage['container_id'] == $containerID &&
                $storage['container'] == $container &&
                $storage['warehouse_id'] == $warehouseID &&
                $storage['tracking'] == $tracking
            ) {
                $found = $key;
                break;
            }
        }

        if (is_null($found)) {
            $this->changedStorages[] = [
                'container_id' => $containerID,
                'container' => $container,
                'warehouse_id' => $warehouseID,
                'tracking' => $tracking,
                'count' => $count,
            ];

            return;
        }

        $this->changedStorages[$found]['count'] += $count;
    }
}
