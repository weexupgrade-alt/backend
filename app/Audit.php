<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * App\Audit
 *
 * @property int $id
 * @property string|null $user_type
 * @property int|null $user_id
 * @property string $event
 * @property string $auditable_id
 * @property string $auditable_type
 * @property string|null $old_values
 * @property string|null $new_values
 * @property string|null $url
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $tags
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit whereAuditableId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit whereAuditableType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit whereEvent($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit whereIpAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit whereNewValues($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit whereOldValues($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit whereTags($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit whereUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit whereUserAgent($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Audit whereUserType($value)
 * @mixin \Eloquent
 */
class Audit extends Model
{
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
}
