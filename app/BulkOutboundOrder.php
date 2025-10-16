<?php

namespace App;

use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\Charge\IChargeable;
use OwenIt\Auditing\Contracts\Auditable;

class BulkOutboundOrder extends OutboundOrder implements Auditable, IChargeable
{
    protected $table = 'outbound_orders';

    public function getOrderType()
    {
        return OutboundOrder::class;
    }

    /**
     * 重写 getMorphClass 方法，使多态关联时使用 OutboundOrder 作为 orderable_type
     * @return string
     */
    public function getMorphClass()
    {
        return OutboundOrder::class;
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
    }


    /**
     * @deprecated
     */
    protected function getBackendTaskMark($reload = false)
    {
        Helper::deprecatedLog("BulkOutboundOrder::getBackendTaskMark");
        if (!isset($this->backendTaskMarkLoaded) || $reload) {
            $this->backendTaskMark = BackendTaskService::getJobMark(OutboundOrder::class, $this->id);
            $this->backendTaskMarkLoaded = true;
            if (empty($this->backendTaskMark)) {
                $this->backendTaskMark = [
                    'action' => null,
                ];
            }
        }
        return $this->backendTaskMark;
    }


    /**
     * @deprecated 经测试，没有调用到该函数，走的是：OutboundOrder::getUserActions()
     */
    protected function getUserActions()
    {
        Helper::deprecatedLog("BulkOutboundOrder::getUserActions");
        $backendTaskMark = $this->getBackendTaskMark();
        if ($backendTaskMark['action'] === 'delete') {
            return [];  //大宗订单目前controller是无法看到或处理被删除的订单。
        }
        if ($this->deleted_at) {
            return ['view'];
        }
        $actions = ['view', 'edit-mark'];

        if ($this->state == static::STATE_DRAFT) {
            if ($backendTaskMark['action'] !== 'confirming') {
                $actions = array_merge($actions, ['confirm']);
                if (!$this->isSfOrder()) {
                    $actions = array_merge($actions, ['edit']);
                }
            }
        }

        if ($this->state == static::STATE_WAITING_FOR_SORT && !$this->isPlatformOrder()) {
            $actions = array_merge($actions, ['cancel_confirm']);
        }

        if ($this->state == static::STATE_WAITING_FOR_CONFIRM_SUB_BOX) {
            $actions = array_merge($actions, ['show-box', 'confirm-box', 'revert-box']);
        }

        if ($this->state == static::STATE_WAITING_FOR_PACKING_SLIP) {
            $actions[] = 'upload-packing-slip';
        }

        if ($this->canExportSubox()) {
            $actions[] = 'export-box';
        }

        if ($this->canDelete() && !$this->isPlatformOrder()) {
            $actions[] = 'delete';
        }

        return $actions;
    }

    /**
     * @deprecated 经测试，没有调用到该函数，走的是：OutboundOrder::getAdminActions()
     */
    protected function getAdminActions()
    {
        Helper::deprecatedLog("BulkOutboundOrder::getAdminActions");
        $backendTaskMark = $this->getBackendTaskMark();
        if ($backendTaskMark['action'] === 'delete') {
            return [];  //大宗订单目前controller是无法看到或处理被删除的订单。
        }
        if ($this->deleted_at) {
            return ['view'];
        }
        $actions = ['view'];

        if ($this->canAdminDelete() && $backendTaskMark['action'] !== 'delete' && !$this->isSfOrder()) {
            $actions[] = 'delete';
        }

        return $actions;
    }


    public static function boot()
    {
        parent::boot();
    }
}
