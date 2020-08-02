<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/5/17
 * Time: 上午9:37
 */

namespace App\Http\Controllers\WeChat;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\Commodity;
use App\Http\Controllers\Controller;
use App\OutboundOrder;
use App\ReturnPlanEntry;
use App\WarehouseEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Traits\ChainQuerySearch;

class SearchController extends Controller
{
    use ChainQuerySearch;

    public function __construct()
    {
        // Auth::loginUsingId(81001);
    }

    public function index()
    {
        $title = '首页';
        return view('wechat.search', compact('title'));
    }

    public function warehouseCommodities(Request $request)
    {
        $barCode = $request->input('barCode');
        $categoryId = $request->input('categoryId');

        $commodityQuery = Commodity::orderBy('id')->select(DB::raw("*,
            ( select sum(count) from order_items
              left join outbound_orders on order_items.orderable_id = outbound_orders.id and order_items.orderable_type = 'App\OutboundOrder'
              where order_items.commodity_id = commodities.id
              and outbound_orders.state = 'waiting_for_sort'
              and outbound_orders.deleted_at IS NULL
              and order_items.orderable_type = 'App\OutboundOrder'
            ) as need_count
        "))->where('user_id', Auth::user()->id)->with(['racks', 'stacks'])->where(function ($query) {
            $query->orWhereHas('racks');
            $query->orWhereHas('stacks');
        });

        if ($barCode) {
            $commodityQuery->bySKU($barCode);
        }

        if ($categoryId) {
            $commodityQuery->where('category_id', $categoryId);
        }

        $resources = $commodityQuery->get();
        $title = '小包库存';
        return view('wechat.warehouse-commodities.index', compact(
            'resources',
            'barCode',
            'storageArea',
            'categoryId',
            'title'
        ));
    }

    public function bulkCommodities(Request $request)
    {
        $barCode = $request->input('barCode');
        $categoryId = $request->input('categoryId');

        $commoditiesQuery = BulkCommodity::where('user_id', Auth::user()->id)->orderBy('id');


        if ($barCode) {
            $commoditiesQuery = $commoditiesQuery->bySKU($barCode);
        }

        if ($categoryId) {
            $commoditiesQuery = $commoditiesQuery->where('category_id', $categoryId);
        }

        $commodities = $commoditiesQuery->paginate(50);
        $title = '大宗库存';

        $data = compact('commodities', 'barCode', 'categoryId', 'title');
        return view('wechat.bulk-commodities.index', $data);
    }

    public function warehouseEntries(Request $request)
    {
        $state = $request->input('state', 'shipping');
        $entryId = $request->input('entryId', null);
        $resourcesQuery = WarehouseEntry::where(['user_id' => Auth::user()->id]);
        $resources = $this->getWarehouseEntry($resourcesQuery, $state, $entryId);
        $title = '头程入库订单';
        return view('wechat.warehouse-entries.index', compact('resources', 'state', 'entryId', 'title'));
    }

    public function bulkWarehouseEntries(Request $request)
    {
        $state = $request->input('state', 'shipping');
        $entryId = $request->input('entryId', null);
        $resourcesQuery = BulkWarehouseEntry::where(['user_id' => Auth::user()->id]);
        $resources = $this->getWarehouseEntry($resourcesQuery, $state, $entryId);
        $title = '大宗入库订单';

        return view('wechat.warehouse-entries.index', compact('resources', 'state', 'entryId', 'title'));
    }


    protected function getWarehouseEntry($resourcesQuery, $state, $entryId)
    {
        if (isset($entryId)) {
            $resourcesQuery->where('entryId', 'like', '%' . $entryId . '%');
        }

        $count_query = clone $resourcesQuery;
        if ($state == 'deleted') {
            $resources =
                $resourcesQuery->orderBy('id', 'desc')->withTrashed()->whereNotNull('deleted_at')->paginate(50);
        } else {
            $resources = $resourcesQuery->orderBy('id', 'desc')->where('state', $state)->paginate(50);
        }

        return $resources;
    }

    public function outboundOrders(Request $request)
    {
        $currentState = $request->input('currentState');
        $queryOrderId = $request->input('queryOrderId');

        $SKU = $request->input('SKU');
        $barCode = $request->input('barCode');
        $queryShopName = $request->input('queryShopName');
        $queryChannel = $request->input('queryChannel');
        $queryDateRange = $request->input('queryDateRange');
        $queryRefNo = $request->input('queryRefNo');
        $queryContactName = $request->input('queryContactName');

        $ordersQuery = OutboundOrder::query()->where('user_id', Auth::user()->id)->with(['items', 'shipTo'])->orderBy('created_at', 'desc')->orderBy('id', 'desc');

        if ($SKU) {
            $ordersQuery->whereHas('items.commodity', function ($query) use ($SKU) {
                $query->where('SKU', 'like', '%' . $SKU . '%')->orWhere('barCode', 'like', '%' . $SKU . '%');
            });
        }

        if ($queryShopName) {
            $ordersQuery->where('shop_name', 'like', '%' . $queryShopName . '%');
        }

        if ($queryChannel) {
            $ordersQuery->where('shipping_channel_key', $queryChannel);
        }

        if ($queryOrderId) {
            $ordersQuery->byTracking($queryOrderId);
        }

        if ($queryRefNo) {
            $ordersQuery->byRefNo($queryRefNo);
        }

        if ($queryContactName) {
            $ordersQuery->whereHas('shipTo', function ($query) use ($queryContactName) {
                $query->where('contact_name', 'like', '%' . $queryContactName . '%');
            });
        }

        $startDate = null;
        $endDate = null;

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $ordersQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($currentState == 'confirmed') {
            $ordersQuery->confirmed();
        } elseif ($currentState == 'deleted') {
            $ordersQuery->withTrashed()->whereNotNull('deleted_at');
        } elseif ($currentState) {
            $ordersQuery->where('state', $currentState);
        } else {
            $ordersQuery->withTrashed();
        }


        $orders = $ordersQuery->paginate(50);
        $title = '头程出库订单';

        return view("wechat.outbound-orders.index", compact(
            'orders',
            'currentState',
            'queryOrderId',
            'queryShopName',
            'SKU',
            'barCode',
            'queryChannel',
            'queryDateRange',
            'startDate',
            'endDate',
            'queryRefNo',
            'queryContactName',
            'forceShowStockOut',
            'viewTitle',
            'title'
        ));
    }


    public function bulkOutboundOrders(Request $request)
    {
        $search = $request->input('search');
        $orders = $this->chainQueryFromSearch(BulkOutboundOrder::query()->where('user_id', \Auth::user()->id), $search)
            ->where('is_mws', false)
            ->orderBy('created_at', 'desc')
            ->paginate(20);
        $title = '大宗出库订单';

        return view('wechat.bulk-outbound-orders.index', [
            'orders' => $orders,
            'search' => $search, 'title' => $title
        ]);
    }


    public function returnPlan(Request $request)
    {
        $state = $request->input('state', 'draft');
        $entryId = $request->input('entryId', null);

        $resourcesQuery = ReturnPlanEntry::where(['user_id' => Auth::user()->id]);

        if (isset($entryId)) {
            $resourcesQuery->where('entryId', 'like', '%' . $entryId . '%');
        }

        if ($state == 'deleted') {
            $resources = $resourcesQuery->orderBy('id', 'desc')->withTrashed()->whereNotNull('deleted_at')->paginate(50);
        } else {
            $resources = $resourcesQuery->orderBy('id', 'desc')->where('state', $state)->paginate(50);
        }

        $title = '退仓订单';

        return view('wechat.return-plan-entries.index', compact(
            'resources',
            'state',
            'entryId',
            'title'
        ));
    }
}
