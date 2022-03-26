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
        $insert_data = is_array($data) ? $data : $data->getRawOriginal();
        $bak->data = json_encode($insert_data,JSON_UNESCAPED_UNICODE);
        $bak->save();
    }
}
