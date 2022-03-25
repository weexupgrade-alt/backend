<?php

namespace App\Console\Commands\MainSplit;

use App\AccountChargeOrder;
use App\BulkCommodity;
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
//        if (!Storage::exists(config('others.migrate_user_file'))) {
//            dd("没有找到迁移用户列表文件");
//        }
//        $users = explode("\n", trim(Storage::get(config('others.migrate_user_file'))));

        $users = $this->option('user_id');
        if (!$users){
            dd("没有用户");
        }
        $table = $this->option('table');
        if (!$table){
            dd("没有table");
        }


        if ($table == 'AccountChargeOrder'){
            var_dump("开始清理 AccountChargeOrder");
            AccountChargeOrder::where("user_id", $users)->chunkById(1000, function ($items) {
                foreach ($items as $item) {
                    DeletedBak::bak('account_charge_orders', $item->user_id, $item);
                    $item->forceDelete();
                }
            });
        }

        if ($table == 'BulkCommodityDiscardRecord'){
            $count = BulkCommodityDiscardRecord::where("user_id", $users)->count();
            var_dump("开始清理 bulk_commodity_discard_records , 数量 {$count}");
            $index = 0;
            BulkCommodityDiscardRecord::where("user_id", $users)->chunkById(1000, function ($items) use ($index) {
                foreach ($items as $item) {
                    DeletedBak::bak('bulk_commodity_discard_records', $item->user_id, $item);
                    $item->forceDelete();
                    $index += 1;
                    Helper::writeLog("clear_log", "AccountChargeOrder {$index}");
                }
            });
        }

        if ($table == "reservable"){
            var_dump("开始清理 Reservation ");
            $reversions = Reservation::with('reservable')->get();
            foreach ($reversions as $reversion) {
                if (!empty($reversion->reservable) && !empty($reversion->reservable->user_id)) {
                    if ($reversion->reservable->user_id == $users) {
                        DeletedBak::bak('reservations', $reversion->reservable->user_id, $reversion);
                        $reversion->forceDelete();
                    }
                }
            }
            unset($reversions);
        }

        if ($table == "WarehouseHandleItem"){
            var_dump("开始清理 warehouse_handle_items");
            $handlerItems = WarehouseHandleItem::with('handleable')->get();
            foreach ($handlerItems as $handlerItem) {
                if (!empty($handlerItem->handleable) && !empty($handlerItem->handleable->user_id)) {
                    if ($handlerItem->handleable->user_id == $users) {
                        DeletedBak::bak('warehouse_handle_items', $handlerItem->handleable->user_id, $handlerItem);
                        $handlerItem->forceDelete();
                    }
                } elseif (!empty($handlerItem->handleable) && !empty($handlerItem->handleable->id)) {
                    if ($handlerItem->handleable->id == $users) {
                        DeletedBak::bak('warehouse_handle_items', $handlerItem->handleable->id, $handlerItem);
                        $handlerItem->forceDelete();
                    }
                }else{
                    var_dump("不属于 {$handlerItem->id}");
                }
            }
            unset($handlerItems);
        }

        if ($table == "OrderAddress"){
            //note：因为关联到订单，需要再订单前删除
            var_dump("开始清理 order_address ");

//            App\ReturnOrder
//            App\OutboundOrder
//            App\BulkOutboundOrderDelivery

            //小包订单地址删除
            $order_ids = OutboundOrder::where("user_id", $users)->get(['id'])->pluck('id');
            foreach ($order_ids as $order_id){
                $addresses = OrderAddress::where("orderable_type","App\OutboundOrder")->where("orderable_id",$order_id)->get();
                foreach ($addresses as $address){
                    DeletedBak::bak('order_addresses',$users,$address);
                    $address->forceDelete();
                }
            }
            $return_ids = ReturnOrder::where("user_id", $users)->get(['id'])->pluck('id');
            foreach ($return_ids as $order_id){
                $addresses = OrderAddress::where("orderable_type","App\ReturnOrder")->where("orderable_id",$order_id)->get();
                foreach ($addresses as $address){
                    DeletedBak::bak('order_addresses',$users,$address);
                    $address->forceDelete();
                }
            }
        }


        if ($table == "ReturnOrder"){
            var_dump("开始清理 return_orders ");
            ReturnOrder::where("user_id", $users)->chunkById(1000, function ($orders) {
                foreach ($orders as $order) {
                    DeletedBak::bak('return_orders', $order->user_id, $order);
                    $order->forceDelete();
                }
            });
        }

        if ($table == "ReturnPlanEntryError"){
            var_dump("开始清理 return_plan_entry_errors ");
            ReturnPlanEntryError::where("user_id", $users)->chunkById(1000, function ($errors) {
                foreach ($errors as $error) {
                    DeletedBak::bak('return_plan_entry_errors', $error->user_id, $error);
                    $error->forceDelete();
                }
            });
        }

        if ($table == "SupportTicket"){
            var_dump("开始清理 support_tickets ");
            SupportTicket::where("user_id", $users)->chunkById(1000, function ($tickes) {
                foreach ($tickes as $ticket) {
                    DeletedBak::bak('return_plan_entry_errors', $ticket->user_id, $ticket);
                    $ticket->forceDelete();
                }
            });
        }



        if ($table == "UserArrearageNotice"){
            var_dump("开始清理 user_arrearage_notices ");
            UserArrearageNotice::where("user_id", $users)->chunkById(1000, function ($notices) {
                foreach ($notices as $notice) {
                    DeletedBak::bak('user_arrearage_notices', $notice->user_id, $notice);
                    $notice->forceDelete();
                }
            });
        }

        if ($table == "ReturnPlanEntry"){
            var_dump("开始清理 return_plan_entries ");
            ReturnPlanEntry::with(['items','boxes'])->where("user_id", $users)->chunkById(1000, function ($entries) {
                foreach ($entries as $entry) {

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
                }
            });
        }

        if ($table == "BulkWarehouseEntry"){
            var_dump("开始清理 bulk_warehouse_entries ");
            BulkWarehouseEntry::with(['items','boxes'])->where("user_id", $users)->chunkById(1000, function ($items) {
                foreach ($items as $entry) {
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
                }
            });
        }

        if ($table == "InventoryLog"){
            var_dump("开始清理 inventory_logs ");
            InventoryLog::where("user_id", $users)->chunkById(1000, function ($inventories) {
                foreach ($inventories as $inventory) {
                    DeletedBak::bak('inventory_logs', $inventory->user_id, $inventory);
                    $inventory->forceDelete();
                }
            });
        }

        if ($table == "ModelLog"){
            var_dump("开始清理 model_logs ");
            ModelLog::where("user_id", $users)->chunkById(1000, function ($model_logs) {
                foreach ($model_logs as $model_log) {
                    DeletedBak::bak('model_logs', $model_log->user_id, $model_log);
                    $model_log->forceDelete();
                }
            });
        }

        if ($table == "WarehouseEntry"){
            var_dump("开始清理 warehouse_entries ");
            WarehouseEntry::with(['items','boxes'])->where("user_id", $users)->chunkById(1000, function ($entries) {
                foreach ($entries as $entry) {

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
                }
            });
        }

        if ($table == "BulkOutboundOrder"){
            var_dump("开始清理 bulk_outbound_orders ");
            BulkOutboundOrder::with(['boxes','boxes.items','items','deliveries'])
                ->where("user_id", $users)->chunkById(50, function ($orders) {
                    foreach ($orders as $order) {

                        //删除 BulkOutboundOrderDeliveryBox
                        $boxes = $order->boxes;
                        foreach ($boxes as $box) {
                            DeletedBak::bak("bulk_outbound_order_delivery_boxes", $order->user_id, $box);
                            //删除 bulk_outbound_order_delivery_box_items
                            $boxitems = $box->items;
                            foreach ($boxitems as $boxItem) {
                                DeletedBak::bak("bulk_outbound_order_delivery_box_items", $order->user_id, $boxItem);
                                $boxItem->forceDelete();
                            }
                            $box->forceDelete();
                        }

                        //删除 BulkOutboundOrderDeliveryItem
                        $deliveryItems = $order->items;
                        foreach ($deliveryItems as $deliveryItem) {
                            DeletedBak::bak("bulk_outbound_order_delivery_items", $order->user_id, $deliveryItem);
                            $deliveryItem->forceDelete();
                        }

                        //删除 deliveries
                        $deliveries = $order->deliveries;
                        foreach ($deliveries as $delivery) {

                            // 先删除deliveries 地址
                            $shipTo = $delivery->shipTo;
                            if (!empty($shipTo)){
                                DeletedBak::bak("order_addresses", $order->user_id, $shipTo);
                                $shipTo->forceDelete();
                            }

                            DeletedBak::bak("bulk_outbound_order_deliveries", $order->user_id, $delivery);
                            $delivery->forceDelete();
                        }

                        DeletedBak::bak("bulk_outbound_orders", $order->user_id, $order);
                        $order->forceDelete();
                    }

                });
        }


        if ($table == "OutboundOrder"){
            var_dump("开始清理 outbound_orders ");
            OutboundOrder::with('items')->where("user_id", $users)->chunkById(100, function ($orders) {
                foreach ($orders as $order) {

                    foreach ($order->items as $item) {
                        DeletedBak::bak("order_items", $order->user_id, $item);
                        $item->forceDelete();
                    }

                    DeletedBak::bak("outbound_orders", $order->user_id, $order);
                    $order->forceDelete();
                }
            });
        }




//        var_dump("开始清理 BulkCommodity ");

//        BulkCommodity::where("user_id", $users)->chunkById(100, function ($items) {
//            foreach ($items as $item) {
//                DeletedBak::bak('bulk_commodities', $item->user_id, $item);
//
//                //删除 bulk_commodity_warehouses
//                $warehouses = $item->warehouses()->withTrashed()->get();
//                foreach ($warehouses as $warehouse) {
//                    DeletedBak::bak('bulk_commodity_warehouses', $item->user_id, $warehouse);
//                    $warehouse->forceDelete();
//                }
//                $item->forceDelete();
//            }
//        });
//
//        Commodity::where("user_id", $users)->chunkById(100, function ($commodities) {
//            foreach ($commodities as $commodity) {
//                DeletedBak::bak('commodity', $commodity->user_id, $commodity);
//
//                //删除 commodity_warehouses
//                $commodity_warehouses = $commodity->warehouses;
//                foreach ($commodity_warehouses as $warehouse) {
//                    DeletedBak::bak('bulk_commodity_warehouses', $commodity->user_id, $warehouse);
//                    $warehouse->forceDelete();
//                }
//                $commodity->forceDelete();
//            }
//        });
//
//        var_dump("开始清理 users ");
//
//        User::where("id", $users)->chunkById(100, function ($users) {
//            foreach ($users as $user) {
//                DeletedBak::bak('users', $user->user_id, $user);
//                $user->forceDelete();
//            }
//        });
    }
}
