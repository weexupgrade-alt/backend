<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * App\SmsCode
 *
 * @property int $id
 * @property string $phone
 * @property string $code
 * @property int $status
 * @property int $expire_time
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SmsCode newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SmsCode newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SmsCode query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SmsCode whereCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SmsCode whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SmsCode whereExpireTime($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SmsCode whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SmsCode wherePhone($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SmsCode whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SmsCode whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class SmsCode extends Model
{
    protected $fillable = ['phone', 'code', 'status', 'expire_date'];
}
