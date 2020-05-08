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
        "))->where('user_id', Auth::user()->id)->with(['rack', 'stack'])->where(function ($query) {
            $query->orWhereHas('rack');
            $query->orWhereHas('stack');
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
        $barCode    = $request->input('barCode');
        $categoryId = $request->input('categoryId');

        $commodities_query = BulkCommodity::where('user_id', Auth::user()->id)->orderBy('id');


        if ($barCode) {
            $commodities_query = $commodities_query->bySKU($barCode);
        }

        if ($categoryId) {
            $commodities_query = $commodities_query->where('category_id', $categoryId);
        }

        $commodities = $commodities_query->paginate(50);
        $title = '大宗库存';

        $data        = compact('commodities', 'barCode', 'categoryId', 'title');
        return view('wechat.bulk-commodities.index', $data);
    }

    public function warehouseEntries(Request $request)
    {
        $state   = $request->input('state', 'shipping');
        $entryId = $request->input('entryId', null);
        $resources_query = WarehouseEntry::where(['user_id' => Auth::user()->id]);
        $resources = $this->getWarehouseEntry($resources_query, $state, $entryId);
        $title = '头程入库订单';
        return view('wechat.warehouse-entries.index', compact('resources', 'state', 'entryId', 'title'));
    }

    public function bulkWarehouseEntries(Request $request)
    {
        $state   = $request->input('state', 'shipping');
        $entryId = $request->input('entryId', null);
        $resources_query = BulkWarehouseEntry::where(['user_id' => Auth::user()->id]);
        $resources = $this->getWarehouseEntry($resources_query, $state, $entryId);
        $title = '大宗入库订单';

        return view('wechat.warehouse-entries.index', compact('resources', 'state', 'entryId', 'title'));
    }


    protected function getWarehouseEntry($resources_query, $state, $entryId)
    {
        if (isset($entryId)) {
            $resources_query->where('entryId', 'like', '%' . $entryId . '%');
        }

        $count_query = clone $resources_query;
        if ($state == 'deleted') {
            $resources =
                $resources_query->orderBy('id', 'desc')->withTrashed()->whereNotNull('deleted_at')->paginate(50);
        } else {
            $resources = $resources_query->orderBy('id', 'desc')->where('state', $state)->paginate(50);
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

        $orders_query = OutboundOrder::query()->where('user_id', Auth::user()->id)->with(['items', 'shipTo'])->orderBy('created_at', 'desc')->orderBy('id', 'desc');

        if ($SKU) {
            $orders_query->whereHas('items.commodity', function ($query) use ($SKU) {
                $query->where('SKU', 'like', '%' . $SKU . '%')->orWhere('barCode', 'like', '%' . $SKU . '%');
            });
        }

        if ($queryShopName) {
            $orders_query->where('shop_name', 'like', '%' . $queryShopName . '%');
        }

        if ($queryChannel) {
            $orders_query->where('shipping_channel_key', $queryChannel);
        }

        if ($queryOrderId) {
            $orders_query->byTracking($queryOrderId);
        }

        if ($queryRefNo) {
            $orders_query->byRefNo($queryRefNo);
        }

        if ($queryContactName) {
            $orders_query->whereHas('shipTo', function ($query) use ($queryContactName) {
                $query->where('contact_name', 'like', '%' . $queryContactName . '%');
            });
        }

        $startDate = null;
        $endDate = null;

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $orders_query->whereBetween('created_at', [$from, $to]);
        }

        if ($currentState == 'confirmed') {
            $orders_query->confirmed();
        } elseif ($currentState == 'deleted') {
            $orders_query->withTrashed()->whereNotNull('deleted_at');
        } elseif ($currentState) {
            $orders_query->where('state', $currentState);
        } else {
            $orders_query->withTrashed();
        }


        $orders = $orders_query->paginate(50);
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

        $resources_query = ReturnPlanEntry::where(['user_id' => Auth::user()->id]);

        if (isset($entryId)) {
            $resources_query->where('entryId', 'like', '%' . $entryId . '%');
        }

        if ($state == 'deleted') {
            $resources = $resources_query->orderBy('id', 'desc')->withTrashed()->whereNotNull('deleted_at')->paginate(50);
        } else {
            $resources = $resources_query->orderBy('id', 'desc')->where('state', $state)->paginate(50);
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
