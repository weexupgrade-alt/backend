<?php

namespace App\Services\Business\InboundOrder\Print\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Services\Business\InboundOrder\Print\Validator\ClientPrintValidate;
use App\Services\Business\ServiceAbstract;
use App\Services\Global\ImageService;
use Milon\Barcode\Facades\DNS1DFacade;
use App\OrderAddress;
use Illuminate\Support\Facades\Auth;

class ClientPrintService extends ServiceAbstract
{
    public array $rules = [
        ClientPrintValidate::class,
    ];

    public function run(): array
    {
        $id = $this->data['id'] ?? null;

        /** @var InboundOrder $inboundOrder */
        $inboundOrder = InboundOrder::query()
            ->with(['boxes' => fn($q) => $q->orderBy('id', 'asc'), 'boxes.items.commodity', 'orders'])
            ->find($id);

        /** @phpstan-ignore-next-line */
        if (!$inboundOrder) {
            throw new LogicException(Helper::trans('warehouse-entries.print.entry-deleted'));
        }

        $this->formatData($inboundOrder);

        $datetime = now()->format('Y-m-d H:i:s');
        $address = OrderAddress::warehouseAddress(Auth::user(), $inboundOrder->warehouse_id);

        return [
            'warehouse_entry' => $inboundOrder,
            'datetime' => $datetime,
            'address' => $address,
        ];
    }

    protected function formatData(InboundOrder $inboundOrder): void
    {
        /** @psalm-suppress UndefinedMagicMethod */
        $inboundOrder->boxes->each(function ($box) use ($inboundOrder) {
            /** @phpstan-ignore-next-line */
            $box->box_dns1d = DNS1DFacade::getBarcodePNG("{$inboundOrder->entryId}.{$box->boxId}", "C128B", 1, 50);
            $box->items->each(fn($item) => $item->imageUrl = ImageService::square($item->commodity->image));
        });
    }
}
