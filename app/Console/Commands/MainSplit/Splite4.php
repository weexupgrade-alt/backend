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
            foreach ($items as $data) {
                DB::connection("pg_grey")->table($data['table_name'])->insert(json_decode($data, true));
            }
        });
    }
}
