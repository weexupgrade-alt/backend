<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\CommodityDiscardRecord;
use App\Helper;
use App\Http\Controllers\Traits\AdminCommoditiesController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class CommoditiesController extends BaseController
{
    use AdminCommoditiesController;


    public function discardRecords(Request $request)
    {
        $this->validate($request, [
            'user_id' => 'integer|nullable',
        ]);
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode', null);
        $userId = $request->input('user_id', null);
        $container = $request->input('container', null);
        $tracking = $request->input('tracking', null);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $query = CommodityDiscardRecord::query()
            ->with('storageContainer')
            ->where('warehouse_id', $warehouseId);

        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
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
            $query->where('tracking', $tracking);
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
