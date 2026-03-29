<?php

namespace App\Services\Business\InboundOrder\Print\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Services\Business\InboundOrder\Print\Validator\AdminPrintValidate;
use App\Services\Business\ServiceAbstract;
use App\Services\Global\ImageService;
use Milon\Barcode\Facades\DNS1DFacade;

class AdminPrintService extends ServiceAbstract
{
    public array $rules = [
        AdminPrintValidate::class,
    ];

    protected $inboundOrder;

    public function run(): array
    {
        $id = $this->data['id'] ?? null;

        $this->inboundOrder = InboundOrder::query()
            ->with([
                'boxes' => function ($query) {
                    $query->orderBy('id', 'asc');
                },
                'boxes.items',
                'boxes.items.commodity'
            ])
            ->find($id);

        if (!$this->inboundOrder) {
            throw new LogicException(Helper::trans('admin-warehouse-entries.print.deleted'));
        }

        $this->formatData();

        return [
            'warehouseEntry' => $this->inboundOrder,
        ];
    }

    protected function formatData(): void
    {
        /** @phpstan-ignore-next-line */
        $this->inboundOrder->entryId_dns1d = DNS1DFacade::getBarcodePNG("{$this->inboundOrder->entryId}", "C128B", 1, 50);

        $this->inboundOrder->boxes->each(function ($box) {
            $box->items->each(function ($item) {
                $item->imageUrl = ImageService::square($item->commodity->image);
                $item->SKU = $item->getSKUAttribute();
            });
        });
    }
}
