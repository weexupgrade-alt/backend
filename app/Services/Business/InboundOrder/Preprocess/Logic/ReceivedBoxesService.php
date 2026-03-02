<?php

namespace App\Services\Business\InboundOrder\Preprocess\Logic;

use App\Commodity;
use App\InboundOrderBox;
use App\Services\Business\InboundOrder\Preprocess\Validator\ReceivedBoxesValidate;
use App\Services\Business\ServiceAbstract;
use App\Services\Global\QueryFilter\FeatureFilter\TimeRangeFilter;

class ReceivedBoxesService extends ServiceAbstract
{
    public array $rules = [
        ReceivedBoxesValidate::class,
    ];

    public function run(): mixed
    {
        $data = $this->data;
        $entryId = $data['entryId'] ?? null;
        $trackingNo = $data['trackingNo'] ?? null;
        $warehouseId = $data['warehouseId'] ?? Commodity::currentWarehouse();
        $userId = $data['userId'] ?? null;

        $query = InboundOrderBox::query()
            ->whereNotNull('tracking_no')
            ->with(['entry'])
            ->whereHas('entry', function ($query) use ($warehouseId) {
                $query->where('warehouse_id', $warehouseId);
            })
            ->when($userId, function ($query) use ($userId) {
                $query->whereHas('entry', function ($query2) use ($userId) {
                    $query2->where('user_id', $userId);
                });
            })
            ->orderBy('tracking_at', 'desc');

        if ($entryId) {
            $query->whereHas('entry', function ($query2) use ($entryId) {
                $query2->where('entryId', $entryId);
            });
        }

        if ($trackingNo) {
            $query->where('tracking_no', $trackingNo);
        }

        [$indexFrom, $indexTo, $exportFrom, $exportTo, $shouldApply] = app(TimeRangeFilter::class)
            ->resolve(request(), ['entryId', 'trackingNo'], []);

        if ($shouldApply && $indexFrom && $indexTo) {
            $query->whereBetween('tracking_at', [$indexFrom, $indexTo]);
        }
        /** @psalm-suppress InvalidArgument */
        return $query->paginate(request('perPage', 20));
    }
}
