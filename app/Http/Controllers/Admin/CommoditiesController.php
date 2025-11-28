<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\CommodityDiscardRecord;
use App\Exceptions\LogicException;
use App\Http\Controllers\Traits\AdminCommoditiesController;
use App\Http\Requests\Admin\CommoditiesController\DiscardRecordsRequest;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class CommoditiesController extends BaseController
{
    use AdminCommoditiesController;


    public function discardRecords(DiscardRecordsRequest $request)
    {
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode', null);
        $userId = $request->input('user_id', null);
        $container = $request->input('container', null);
        $tracking = $request->input('tracking', null);
        $queryDateRange = $request->input('queryDateRange');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $removeTime = false;
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();

        $query = CommodityDiscardRecord::query()
            ->with('storageContainer')
            ->where('warehouse_id', $warehouseId);

        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
            $removeTime = true; // SKU/条码查询不限制时间
            $query->whereIn('barCode', $multiSkuOrBarCode);
        }

        if ($userId) {
            $query->where('user_id', $userId);
        }

        if ($container) {
            $query->where(function (Builder $query) use ($container) {
                $query->where(function (Builder $query) use ($container) {
                    $query->whereHas('storageContainer', function (Builder $query) use ($container) {
                        $query->where('container_id', $container)
                            ->orWhere('letter_container_id', $container);
                    });
                })
                ->orWhere('container', 'like', "%-$container;%");
            });
        }

        if ($tracking) {
            $removeTime = true; // 跟踪号查询不限制时间
            $query->where('tracking', $tracking);
        }

        if (!$removeTime) {
            if ($queryDateRange) {
                [$startDate, $endDate] = explode(' - ', $queryDateRange);
                $fromDate = Carbon::parse($startDate)->startOfDay();
                $toDate = Carbon::parse($endDate)->endOfDay();

                if ($fromDate->copy()->endOfDay()->diffInMonths($toDate) > 3) {
                    throw new LogicException(Helper::trans('commodity-discard.index.time-range-exceeded'));
                }
            }
            $query->whereBetween('created_at', [$fromDate, $toDate]);
        }

        /** @psalm-suppress UndefinedInterfaceMethod */
        $records = $query->orderBy('id', 'desc')->paginate(request('perPage', 20));
        $recordes = $records->getCollection();
        foreach ($recordes as $record) {
            $record->container = $record->storage_container->join_container_id ?? $record->container;
            unset($record->storage_container);
        }
        $records->setCollection($recordes);
        return $this->response($records);
    }
}
