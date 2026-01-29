<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OrderItem\PutAwayShelvesRequest;
use App\Http\Requests\Admin\OrderItem\ShowRequest;
use App\Http\Requests\Admin\OrderItem\UpdateRequest;
use App\OrderItem;
use App\Services\Business\InboundOrder\PutAway\PutAwayService;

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

        $service = PutAwayService::getService('return_order_put_away', $requestData);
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
