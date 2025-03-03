<?php

namespace App;

use DB;
use OwenIt\Auditing\Models\Audit as BaseAudit;

/**
 * App\Audit
 *
 * @property User|AdminUser|null $user
 * @property-read \Illuminate\Database\Eloquent\Model|\Eloquent $auditable
 * @property-read mixed $new_values
 * @property-read mixed $old_values
 */
class Audit extends BaseAudit
{
    public static $tableExist = null;

    protected $casts = [
        'old_values' => 'json',
        'new_values' => 'json',
        // Note: Please do not add 'auditable_id' in here, as it will break non-integer PK models
    ];

    public function getTable(): string
    {
        if (date('Y') == 2022) {
            return 'audits';
        }

        return 'audits_' . date('Y');
    }

    public function getOldValuesAttribute()
    {
        return json_encode(
            json_decode($this->attributes["old_values"]),
            JSON_UNESCAPED_UNICODE
        );
    }

    public function getNewValuesAttribute()
    {
        return json_encode(
            json_decode($this->attributes["new_values"]),
            JSON_UNESCAPED_UNICODE
        );
    }

    protected static function booted()
    {
        static::creating(function ($audit) {
            $table = $audit->getTable();

            if (Audit::$tableExist === null) {
                $tableExists = DB::selectOne("select to_regclass('{$table}')");

                Audit::$tableExist = $tableExists->to_regclass;
            }

            if (Audit::$tableExist === null) {
                DB::statement("
                    create table {$table}
                    (
                        id serial primary key,
                        user_type      varchar(255),
                        user_id        bigint,
                        event          varchar(255)                                    not null,
                        auditable_id   varchar(255)                                    not null,
                        auditable_type varchar(255)                                    not null,
                        old_values     text,
                        new_values     text,
                        url            text,
                        ip_address     inet,
                        user_agent     varchar(1024),
                        tags           varchar(255),
                        created_at     timestamp(0),
                        updated_at     timestamp(0)
                    );
                ");
                DB::statement("
                    create index {$table}_auditable_id_auditable_type_index
                        on {$table} (auditable_id, auditable_type);
                ");
                DB::statement("
                    create index {$table}_user_id_user_type_index
                        on {$table} (user_id, user_type);
                ");

                Audit::$tableExist = true;
            }
        });
    }
}
