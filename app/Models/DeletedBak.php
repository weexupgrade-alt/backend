<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;

class DeletedBak extends Model
{
    use HasSnowflakePrimary;
    public static function bak($table_name, $user_id,$data){
        $bak = new DeletedBak();
        $bak->table_name = $table_name;
        $bak->user_id = $user_id;
        $bak->data = json_encode($data->toArray(),JSON_UNESCAPED_UNICODE);
        $bak->save();
    }
}
