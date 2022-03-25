<?php

namespace App\Console\Commands\MainSplit;

use App\Models\DeletedBak;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Splite4 extends Command
{
    protected $signature = 'splite:4-insert_grey';

    protected $description = '把其他表数据复制到Grey';

    public function handle()
    {
        DeletedBak::chunkById(1000, function ($items) {
            //
            foreach ($items as $item) {
                $insert_data = [];
                $values = json_decode($item['data'], true);
                foreach ($values as $key => $value){
                    if (is_array($values[$key])){
                        $insert_data[$key] = json_encode($value,JSON_UNESCAPED_UNICODE);
                    }else{
                        $insert_data[$key] = $value;
                    }
                }
                if ($item['table_name'] == 'reservations'){
                    unset($insert_data['reservable']);
                }
                if ($item['table_name'] == 'warehouse_handle_items'){
                    unset($insert_data['handleable']);
                }
                if ($item['table_name'] == 'return_orders'){
                    unset($insert_data['actions']);
                    unset($insert_data['ship_from']);
                    unset($insert_data['ship_To']);
                    unset($insert_data['items']);
                }

                $b = DB::connection("pg_grey")->table($item['table_name'])->insert($insert_data);
                var_dump($b);
            }
        });
    }
}
