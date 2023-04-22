<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;

class DeletedBak extends Model
{
    use HasSnowflakePrimary;

    public static function bak($table_name, $user_id, $data, $type = 'bulk')
    {
        $bak = new DeletedBak();
        $bak->table_name = $table_name;
        $bak->user_id = $user_id;

        $insert_data = $data;

        if (method_exists($data, 'getRawOriginal')) {
            $insert_data = $data->getRawOriginal();
        }

        $bak->data = json_encode($insert_data, JSON_UNESCAPED_UNICODE);
        $bak->save();
    }
}
