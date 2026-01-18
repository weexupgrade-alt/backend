<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OrderItem\PutAwayShelvesRequest;
use App\Http\Requests\Admin\OrderItem\ShowRequest;
use App\Http\Requests\Admin\OrderItem\UpdateRequest;
use App\InventoryLog;
use App\OrderItem;
use App\OutboundOrder;
use App\PutawayWarehouseStorageBatch;
use App\ReturnOrder;
use App\Services\Business\Charge\Manager\ChargeManager;
use App\Services\Business\InboundOrder\PutAway\PutAwayService;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Warehouse;
use App\WarehouseStorage;
use Carbon\Carbon;
use Illuminate\Http\Request;

class OrderItemsController extends Controller
{
    public function show($id, ShowRequest $request)
    {
        $item = OrderItem::with('commodity')->find($id);

        $data = [
            'item' => $item,
            'containerId' => null,
        ];

        return $this->response($data);
    }

    public function putAwayShelves($id, PutAwayShelvesRequest $request)
    {
        $requestData = $request->all();
        $requestData['item_id'] = $id;

        $service = PutAwayService::getService('return_order', $requestData);
        $res = $service->handle();

        return $this->response($res);
    }


    public function update($id, UpdateRequest $request)
    {
        $meta = $request->json('meta');
        /** @var OrderItem $item */
        $item = OrderItem::query()->find($id);

        $newMeta = array_merge($item->meta, $meta);
        $item->meta = $newMeta;
        $item->save();

        return $this->response();
    }
}
