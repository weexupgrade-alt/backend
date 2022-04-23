<?php

namespace App\Console\Commands\GreySplit;

use App\WarehouseStorageRake;
use App\WarehouseStorageStack;
use Illuminate\Console\Command;

class RestoreCommand extends Command
{
    protected $signature = 'restore:storage';

    protected $description = '恢复库存';

    private $field = [
        'id', 'user_type', 'user_id', 'event', 'auditable_id', 'auditable_type', 'old_values', 'new_values', 'url', 'ip_address', 'user_agent', 'tags', 'created_at', 'updated_at'
    ];

    private $log_process = "restore_storage_process";
    private $log_data = "restore_storage_data";

    public function getAuditData()
    {
        $csv = \Storage::get("rake-plus-stack-audits-5.csv");
        $items = explode("\n", trim($csv));
        $data = [];
        foreach ($items as $item) {
            $column = explode(",", $item);
            if (count($column) != count($this->field)) {
                dd("字段不对应");
            }
            $record = [];
            foreach ($this->field as $index => $filed) {
                $record[$filed] = $column[$index];
            }
            $record['count'] = $this->getOldCount($record['old_values']);
            $data[] = $record;
        }
        return $data;
    }

    public function getOldCount($string)
    {
        //"{""count"":1}" , audit 存的 json 数据是这样，需要去掉前后引号，并把 "" 修改为 "
        $string = substr($string, 1, -1); //去掉前后多余双引号
        $string = str_replace('""', '"', $string);

        $data = json_decode($string, true);
        if (!isset($data['count'])) {
            dd("找不到count");
        }
        return $data['count'];
    }

    public function dealRake($auditRecord)
    {
        // 祝：不再支持WarehouseStorageRake

        // var_dump("查找流通区数据");
        // \App\Helper::writeLog($this->log_process, "查找流通区数据 {$auditRecord['auditable_id']}");
        // $rake = WarehouseStorageRake::find($auditRecord['auditable_id']);
        // if (!$rake) {
        //     dd("找不到对应流通区");
        // }

        // $mainRake = \DB::connection("pgsql_main")->table("warehouse_storage_rakes")->find($auditRecord['auditable_id']);
        // // grey rake 储位里的商品id ,要么是null(被清理了),要么应该和main一样； 更新，数据都能对上
        // if (!empty($rake['commodity_id']) && $mainRake->commodity_id != $rake['commodity_id']) {
        //     dd("数据对应不上", $rake);
        // }

        // // grey rake 储位里的数量，要么是0(被清理了) ,要么应该和old_value里的一样； 更新，数量都能对上
        // if ($rake['count'] > 0 && $auditRecord['count'] != $rake['count']) {
        //     dd("数量对应不上", $rake, $auditRecord);
        // }

        // if ($rake['count'] > 0 && $auditRecord['count'] == $rake['count']) {
        //     var_dump("数量能对应上，没被修改过 {$rake['id']}  {$rake['commodity_id']}");
        //     \App\Helper::writeLog($this->log_process, "数量能对应上，没被修改过 {$rake['id']}  {$rake['commodity_id']}");
        // } else {
        //     var_dump("准备更新 {$rake['id']}  {$rake['commodity_id']} {$rake['count']}为 {$mainRake->commodity_id} {$auditRecord['count']}");
        //     \App\Helper::writeLog($this->log_process, "准备更新 {$rake['id']}  {$rake['commodity_id']} {$rake['count']}为 {$mainRake->commodity_id} {$auditRecord['count']}");
        //     \App\Helper::writeLog($this->log_process, json_encode($rake) . json_encode($mainRake) . json_encode($auditRecord));
        //     $rake->commodity_id = $mainRake->commodity_id;
        //     $rake->count = $auditRecord['count'];
        //     $rake->save();
        //     \App\Helper::writeLog($this->log_process, "更新后的数据为：" . json_encode($rake));
        // }
    }

    public function dealStack($auditRecord)
    {
        // 祝：不再支持WarehouseStorageStack

        // var_dump("查找密集区数据 {$auditRecord['auditable_id']}");
        // \App\Helper::writeLog($this->log_process, "查找密集区数据 {$auditRecord['auditable_id']}");
        // $stack = WarehouseStorageStack::find($auditRecord['auditable_id']);
        // if (!$stack){
        //     dd("找不到对应密集区");
        // }
        // $mainStack = \DB::connection("pgsql_main")->table("warehouse_storage_stacks")->where('container_id',$auditRecord['auditable_id'])->first();
        // // grey rake 储位里的商品id ,要么是null(被清理了),要么应该和main一样: 更新，数据都能对上
        // if (!empty($stack['commodity_id']) && $mainStack->commodity_id != $stack['commodity_id']){
        //     dd("数据对应不上",$stack);
        // }
        // // grey rake 储位里的数量，要么是0(被清理了) ,要么应该和 old_value 里的一样； 更新，数据都能对上
        // if ($stack['count'] > 0 && $auditRecord['count'] != $stack['count']){
        //     dd("数量对应不上",$stack,$auditRecord);
        // }
        // if ($stack['count'] > 0 && $auditRecord['count'] == $stack['count']){
        //     var_dump("数量能对应上，没被修改过 {$stack['container_id']}  {$stack['commodity_id']}");
        // }else{
        //     var_dump("准备更新 {$stack['container_id']}  {$stack['commodity_id']} {$stack['count']} 为 {$mainStack->commodity_id} {$auditRecord['count']}");
        //     \App\Helper::writeLog($this->log_process, "准备更新 {$stack['container_id']}  {$stack['commodity_id']} {$stack['count']} 为 {$mainStack->commodity_id} {$auditRecord['count']}");
        //     \App\Helper::writeLog($this->log_process, json_encode($stack).json_encode($mainStack).json_encode($auditRecord));
        //     \App\Helper::writeLog($this->log_data, json_encode($stack));

        //     $stack->commodity_id = $mainStack->commodity_id;
        //     $stack->count = $auditRecord['count'];
        //     $stack->save();

        //     \App\Helper::writeLog($this->log_process, "更新后的数据为：".json_encode($stack));
        //     \App\Helper::writeLog($this->log_data, json_encode($stack));
        // }
    }

    public function handle()
    {
        $audits = $this->getAuditData();
        foreach ($audits as $auditRecord) {
            if ($auditRecord['auditable_type'] == "App\WarehouseStorageRake") {
                $this->dealRake($auditRecord);
            } else if ($auditRecord['auditable_type'] == "App\WarehouseStorageStack") {
                $this->dealStack($auditRecord);
            }
        }
    }
}
