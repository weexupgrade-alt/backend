<?php

namespace App\Services\Business\Charge;

interface IChargeable
{
    // 业务对应的ChargeManager
    public function getChargeManager();

    // 业务编号ID, 可能没有
    public function getOrderId();

    // 添加扣费任务到队列
    public function charge();

    // 执行扣费
    public function runCharge();

    // 保存计费属性
    public function saveChargedMeta($meta);

    // 回滚扣费
    public function revertCharge($errorMessage);
}
