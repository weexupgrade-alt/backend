<?php

namespace App\Console\Commands\MainSplit;

use App\AccountChargeOrder;
use App\BulkCommodity;
use App\Commodity;
use App\BulkCommodityDiscardRecord;
use App\BulkOutboundOrder;
use App\Helper;
use App\ModelLog;
use App\OrderAddress;
use App\BulkWarehouseEntry;
use App\OutboundOrder;
use App\ReturnOrder;
use App\InventoryLog;
use App\Models\DeletedBak;
use App\Reservation;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryError;
use App\SupportTicket;
use App\User;
use App\UserArrearageNotice;
use App\WarehouseEntry;
use App\WarehouseHandleItem;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * 第三步，清除这5个用户的其他表的所有数据
 */
class Splite3 extends Command
{
//    use IlluminateDatabaseCapsuleManager;
    protected $signature = 'splite:3-deleted_all {--user_id=0} {--table=""}';

    protected $description = 'Command description';

    public function handle()
    {
        $users = $this->option('user_id');
        if (!$users) {
            dd("没有用户");
        }
        $table = $this->option('table');
        if (!$table) {
            dd("没有table");
        }


        if ($table == 'AccountChargeOrder') {
            var_dump("开始清理 AccountChargeOrder");
            AccountChargeOrder::where("user_id", $users)->chunkById(1000, function ($items) {
                foreach ($items as $item) {
                    DB::beginTransaction();
                    try {
                        DeletedBak::bak('account_charge_orders', $item->user_id, $item);
                        $item->forceDelete();
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            });
        }

        if ($table == 'BulkCommodityDiscardRecord') {
            var_dump("开始清理 bulk_commodity_discard_records ");
            BulkCommodityDiscardRecord::where("user_id", $users)->chunkById(1000, function ($items) {
                foreach ($items as $item) {
                    DB::beginTransaction();
                    try {
                        DeletedBak::bak('bulk_commodity_discard_records', $item->user_id, $item);
                        $item->forceDelete();
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            });
        }

        if ($table == "reservable") {
            var_dump("开始清理 Reservation ");
            $reversions = Reservation::with('reservable')->get();
            foreach ($reversions as $reversion) {
                if (!empty($reversion->reservable) && !empty($reversion->reservable->user_id)) {
                    if ($reversion->reservable->user_id == $users) {
                        DB::beginTransaction();
                        try {
                            DeletedBak::bak('reservations', $reversion->reservable->user_id, $reversion);
                            $reversion->forceDelete();
                            DB::commit();
                        } catch (QueryException $e) {
                            DB::rollback();
                            throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                        }
                    }
                }
            }
            unset($reversions);
        }

        if ($table == "WarehouseHandleItem") {
            var_dump("开始清理 warehouse_handle_items");
            $handlerItems = WarehouseHandleItem::with('handleable')->get();
            foreach ($handlerItems as $handlerItem) {
                if (!empty($handlerItem->handleable) && !empty($handlerItem->handleable->user_id)) {
                    if ($handlerItem->handleable->user_id == $users) {
                        DB::beginTransaction();
                        try {
                            DeletedBak::bak('warehouse_handle_items', $handlerItem->handleable->user_id, $handlerItem);
                            $handlerItem->forceDelete();
                            DB::commit();
                        } catch (QueryException $e) {
                            DB::rollback();
                            throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                        }

                    }
                } elseif (!empty($handlerItem->handleable) && !empty($handlerItem->handleable->id)) {
                    if ($handlerItem->handleable->id == $users) {
                        DB::beginTransaction();
                        try {
                            DeletedBak::bak('warehouse_handle_items', $handlerItem->handleable->id, $handlerItem);
                            $handlerItem->forceDelete();
                            DB::commit();
                        } catch (QueryException $e) {
                            DB::rollback();
                            throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                        }
                    }
                }
            }
            unset($handlerItems);
        }

        if ($table == "OrderAddress") {
            //note：因为关联到订单，需要再订单前删除
            var_dump("开始清理 order_address ");
            //小包订单地址删除
            $order_ids = OutboundOrder::where("user_id", $users)->get(['id'])->pluck('id');
            foreach ($order_ids as $order_id) {
                $addresses = OrderAddress::where("orderable_type", "App\OutboundOrder")->where("orderable_id", $order_id)->get();
                foreach ($addresses as $address) {
                    DB::beginTransaction();
                    try {
                        DeletedBak::bak('order_addresses', $users, $address);
                        $address->forceDelete();
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            }
            $return_ids = ReturnOrder::where("user_id", $users)->get(['id'])->pluck('id');
            foreach ($return_ids as $order_id) {
                $addresses = OrderAddress::where("orderable_type", "App\ReturnOrder")->where("orderable_id", $order_id)->get();
                foreach ($addresses as $address) {
                    DB::beginTransaction();
                    try {
                        DeletedBak::bak('order_addresses', $users, $address);
                        $address->forceDelete();
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            }
        }


        if ($table == "ReturnOrder") {
            var_dump("开始清理 return_orders ");
            ReturnOrder::withTrashed()->where("user_id", $users)->chunkById(1000, function ($orders) {
                foreach ($orders as $order) {
                    DB::beginTransaction();
                    try {

                        $order_items = DB::table('order_items')
                            ->where("orderable_type","App\ReturnOrder")
                            ->where("orderable_id",$order->id)->get();
                        foreach ($order_items as $order_item){
                            DeletedBak::bak("order_items", $order->user_id, $order_item);
                            DB::delete("delete from order_items where id = {$order_item->id}");
                        }

                        DeletedBak::bak('return_orders', $order->user_id, $order);
                        $order->forceDelete();
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            });
        }

        if ($table == "ReturnPlanEntryError") {
            var_dump("开始清理 return_plan_entry_errors ");
            ReturnPlanEntryError::where("user_id", $users)->chunkById(1000, function ($errors) {
                foreach ($errors as $error) {
                    DB::beginTransaction();
                    try {
                        DeletedBak::bak('return_plan_entry_errors', $error->user_id, $error);
                        $error->forceDelete();
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            });
        }

        if ($table == "SupportTicket") {
            var_dump("开始清理 support_tickets ");
            SupportTicket::where("user_id", $users)->chunkById(1000, function ($tickes) {
                foreach ($tickes as $ticket) {
                    DB::beginTransaction();
                    try {
                        DeletedBak::bak('support_tickets', $ticket->user_id, $ticket);
                        $ticket->forceDelete();
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            });
        }

        if ($table == "UserArrearageNotice") {
            var_dump("开始清理 user_arrearage_notices ");
            UserArrearageNotice::where("user_id", $users)->chunkById(1000, function ($notices) {
                foreach ($notices as $notice) {
                    DB::beginTransaction();
                    try {
                        DeletedBak::bak('user_arrearage_notices', $notice->user_id, $notice);
                        $notice->forceDelete();
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            });
        }

        if ($table == "ReturnPlanEntry") {
            var_dump("开始清理 return_plan_entries ");
            ReturnPlanEntry::with(['items', 'boxes'])->where("user_id", $users)->chunkById(1000, function ($entries) {
                foreach ($entries as $entry) {
                    DB::beginTransaction();
                    try {
                        foreach ($entry->items as $item) {
                            DeletedBak::bak('return_plan_entry_box_items', $entry->user_id, $item);
                            $item->forceDelete();
                        }
                        foreach ($entry->boxes as $box) {
                            DeletedBak::bak('return_plan_entry_boxes', $entry->user_id, $box);
                            $box->forceDelete();
                        }

                        DeletedBak::bak('return_plan_entries', $entry->user_id, $entry);
                        $entry->forceDelete();
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            });
        }

        if ($table == "BulkWarehouseEntry") {
            var_dump("开始清理 bulk_warehouse_entries ");
            BulkWarehouseEntry::withTrashed()->with(['items', 'boxes'])->where("user_id", $users)->chunkById(1000, function ($items) {
                foreach ($items as $entry) {
                    DB::beginTransaction();
                    try {
                        DeletedBak::bak('bulk_warehouse_entries', $entry->user_id, $entry);
                        foreach ($entry->items as $item) {
                            DeletedBak::bak('bulk_warehouse_entry_box_items', $entry->user_id, $item);
                            $item->forceDelete();
                        }
                        foreach ($entry->boxes as $box) {
                            DeletedBak::bak('bulk_warehouse_entry_boxes', $entry->user_id, $box);
                            $box->forceDelete();
                        }
                        $entry->forceDelete();
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            });
        }

        if ($table == "InventoryLog") {
            var_dump("开始清理 inventory_logs ");
            InventoryLog::where("user_id", $users)->chunkById(1000, function ($inventories) {
                foreach ($inventories as $inventory) {
                    DB::beginTransaction();
                    try {
                        DeletedBak::bak('inventory_logs', $inventory->user_id, $inventory);
                        $inventory->forceDelete();
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            });
        }

        if ($table == "ModelLog") {
            var_dump("开始清理 model_logs ");
            ModelLog::where("user_id", $users)->chunkById(1000, function ($model_logs) {
                foreach ($model_logs as $model_log) {
                    DB::beginTransaction();
                    try {
                        DeletedBak::bak('model_logs', $model_log->user_id, $model_log);
                        $model_log->forceDelete();
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            });
        }

        if ($table == "WarehouseEntry") {
            var_dump("开始清理 warehouse_entries ");
            WarehouseEntry::withTrashed()->with(['items', 'boxes'])->where("user_id", $users)->chunkById(1000, function ($entries) {
                foreach ($entries as $entry) {
                    DB::beginTransaction();
                    try {
                        foreach ($entry->items as $item) {
                            DeletedBak::bak('warehouse_entry_box_items', $entry->user_id, $item);
                            $item->forceDelete();
                        }
                        foreach ($entry->boxes as $box) {
                            DeletedBak::bak('warehouse_entry_boxes', $entry->user_id, $box);
                            $box->forceDelete();
                        }
                        DeletedBak::bak('warehouse_entries', $entry->user_id, $entry);
                        $entry->forceDelete();
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            });
        }

        if ($table == "BulkOutboundOrder") {
            var_dump("开始清理 bulk_outbound_orders ");
            $bulk_outbound_ids = DB::table('bulk_outbound_orders')->where("user_id", $users)->get('id')->pluck('id');
            foreach ($bulk_outbound_ids as $bulk_outbound_id) {
                DB::beginTransaction();
                try {
                    $bulk_outbound = DB::table('bulk_outbound_orders')->where("id", $bulk_outbound_id)->first();

                    //查找 delivery
                    $deliveries = DB::table('bulk_outbound_order_deliveries')->where("order_id", $bulk_outbound_id)->get();
                    foreach ($deliveries as $delivery) {
                        //查找其 box;
                        $delivery_boxes = DB::table('bulk_outbound_order_delivery_boxes')->where("delivery_id", $delivery->id)->get();
                        //查找box下面的 item
                        foreach ($delivery_boxes as $delivery_box) {
                            $delivery_boxe_items = DB::table('bulk_outbound_order_delivery_box_items')->where("box_id", $delivery_box->id)->get();
                            foreach ($delivery_boxe_items as $delivery_boxe_item) {
                                DeletedBak::bak("bulk_outbound_order_delivery_box_items", $users, $delivery_boxe_item);
                                DB::delete("delete from bulk_outbound_order_delivery_box_items where id = {$delivery_boxe_item->id}");
                            }
                            //删除box
                            DeletedBak::bak("bulk_outbound_order_delivery_boxes", $users, $delivery_box);
                            DB::delete("delete from bulk_outbound_order_delivery_boxes where id = {$delivery_box->id}");
                        }

                        //查找 bulk_outbound_order_delivery_items
                        $delivery_items = DB::table('bulk_outbound_order_delivery_items')->where("delivery_id", $delivery->id)->get();
                        foreach ($delivery_items as $delivery_item){
                            DeletedBak::bak("bulk_outbound_order_delivery_items", $users, $delivery_item);
                            DB::delete("delete from bulk_outbound_order_delivery_items where id = {$delivery_item->id}");
                        }

                        //删除 delivery address
                        $delivery_addresses = DB::table('order_addresses')
                            ->where("orderable_type", "App\BulkOutboundOrderDelivery")
                            ->where("orderable_type",$delivery->id)
                            ->get();
                        foreach ($delivery_addresses as $delivery_address){
                            DeletedBak::bak("order_addresses", $users, $delivery_address);
                            DB::delete("delete from order_addresses where id = {$delivery_address->id}");
                        }

                        //删除 $delivery
                        DeletedBak::bak("bulk_outbound_order_deliveries", $users, $delivery);
                        DB::delete("delete from bulk_outbound_order_deliveries where id = {$delivery->id}");

                    }

                    //删除 bulk_outbound
                    DeletedBak::bak("bulk_outbound_orders", $users, $bulk_outbound);
                    DB::delete("delete from bulk_outbound_orders where id = {$bulk_outbound_id}");

                    DB::commit();
                } catch (QueryException $e) {
                    DB::rollback();
                    throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                }
                //读取其下的
            }
        }


        if ($table == "OutboundOrder") {
            var_dump("开始清理 outbound_orders ");

            $outbound_ids = DB::table('outbound_orders')->where("user_id", $users)->get('id')->pluck('id');
            foreach ($outbound_ids as $outbound_id){
                DB::beginTransaction();
                try {

                    $order_items = DB::table('order_items')
                        ->where("orderable_type","App\OutboundOrder")
                        ->where("orderable_id",$outbound_id)->get();
                    foreach ($order_items as $order_item){
                        DeletedBak::bak("order_items", $users, $order_item);
                        DB::delete("delete from order_items where id = {$order_item->id}");
                    }
                    $outbound_order = DB::table('outbound_orders')->where("id", $outbound_id)->first();
                    DeletedBak::bak("outbound_orders", $users, $outbound_order);
                    DB::delete("delete from outbound_orders where id = {$outbound_id}");

                    DB::commit();
                } catch (QueryException $e) {
                    DB::rollback();
                    throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                }
            }
        }


        if ($table == "BulkCommodity") {
            var_dump("开始清理 BulkCommodity ");
            BulkCommodity::where("user_id", $users)->chunkById(100, function ($items) {
                foreach ($items as $item) {

                    DB::beginTransaction();
                    try {
                        //删除 bulk_commodity_warehouses
                        $warehouses = $item->warehouses()->withTrashed()->get();
                        foreach ($warehouses as $warehouse) {
                            DeletedBak::bak('bulk_commodity_warehouses', $item->user_id, $warehouse);
                            $warehouse->forceDelete();
                        }
                        DeletedBak::bak('bulk_commodities', $item->user_id, $item);
                        $item->forceDelete();

                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            });
        }


        if ($table == "Commodity") {
            var_dump("开始清理 Commodity ");
            Commodity::where("user_id", $users)->chunkById(100, function ($commodities) {
                foreach ($commodities as $commodity) {


                    DB::beginTransaction();
                    try {
                        //删除 bulk_commodity_warehouses
                        DeletedBak::bak('commodities', $commodity->user_id, $commodity);
                        $commodity->forceDelete();
                        //删除 commodity_warehouses
                        $commodity_warehouses = $commodity->warehouses;
                        foreach ($commodity_warehouses as $warehouse) {
                            DeletedBak::bak('commodity_warehouses', $commodity->user_id, $warehouse);
                            $warehouse->forceDelete();
                        }
                        DB::commit();
                    } catch (QueryException $e) {
                        DB::rollback();
                        throw $e; //将exception继续抛出  生产环境可以修改为报错后的操作
                    }
                }
            });
        }

//        if ($table == "User") {
//            var_dump("开始清理 users ");
//            User::where("id", $users)->chunkById(100, function ($users) {
//                foreach ($users as $user) {
//                    DeletedBak::bak('users', $user['id'], $user);
//                    $user->forceDelete();
//                }
//            });
//        }
    }
}
