<?php

namespace App\Services\Business\Inventory;

class AssignWarehouseObserver
{
    public function creating($model)
    {
        if (!$model->autoAssignWarehouse()) {
            return;
        }

        $model->assignWarehouseID();
    }

    public function updating($model)
    {
        if (!$model->autoAssignWarehouse()) {
            return;
        }

        // 2019-08-14 更新时不再使用当前默认仓库覆盖已有仓库
        // $model->assignWarehouseID();
    }
}
