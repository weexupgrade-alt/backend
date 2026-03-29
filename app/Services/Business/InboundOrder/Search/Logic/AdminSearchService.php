<?php

namespace App\Services\Business\InboundOrder\Search\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Services\Business\InboundOrder\Search\Validator\AdminSearchValidate;
use App\Services\Business\ServiceAbstract;
use App\Services\Global\Validation\WarehouseAcl;

class AdminSearchService extends ServiceAbstract
{
    public array $rules = [
        AdminSearchValidate::class,
    ];

    protected $entry;
    protected $boxId;
    protected $entryId;

    public function run(): array
    {
        $this->parseEntryId();

        $this->validateEntryExists();

        $this->validateWarehouseOwnership();

        $this->validatePutAwayAllowed();

        if (is_null($this->entry)) {
            return ['type' => 'index'];
        }

        if (is_null($this->boxId)) {
            return ['type' => 'show', 'id' => $this->entry->id];
        }

        return ['type' => 'showOneBox', 'id' => $this->entry->id, 'boxId' => $this->boxId];
    }

    protected function parseEntryId(): void
    {
        $entryId = $this->data['id'] ?? null;

        if (!$entryId) {
            return;
        }

        $entryIdBoxId = explode(".", $entryId);

        if (count($entryIdBoxId) != 1) {
            $this->entryId = $entryIdBoxId[0];
            $this->boxId = $entryIdBoxId[1];
        } else {
            $this->entryId = $entryId;
            $this->boxId = null;
        }
    }

    protected function validateEntryExists(): void
    {
        if (!$this->entryId) {
            return;
        }

        $this->entry = InboundOrder::query()->where('entryId', $this->entryId)->first();

        if (is_null($this->entry)) {
            throw new LogicException(Helper::trans('admin-warehouse-entries.search.not-found'));
        }
    }

    protected function validateWarehouseOwnership(): void
    {
        if (!$this->entry) {
            return;
        }

        WarehouseAcl::validateOrderWarehouseOwnership($this->entry->warehouse_id);
    }

    protected function validatePutAwayAllowed(): void
    {
        if (!$this->entry) {
            return;
        }

        if (!$this->entry->canPutAway()) {
            throw new LogicException(Helper::trans('admin-warehouse-entries.search.cannot-putaway', [
                'state' => $this->entry->state
            ]));
        }

        if ($this->entry->isSfOrder() && $this->entry->sfInboundOrder->isClosed()) {
            throw new LogicException(Helper::trans('admin-warehouse-entries.search.cannot-putaway-sf-closed'));
        }
    }

    public function getEntry()
    {
        return $this->entry;
    }

    public function getBoxId()
    {
        return $this->boxId;
    }
}
