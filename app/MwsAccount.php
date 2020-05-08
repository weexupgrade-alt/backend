<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/3/6
 * Time: 上午7:18
 */

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\MwsAccount
 *
 * @property int $id
 * @property int $user_id
 * @property string $aws_access_key_id
 * @property string $aws_secret_access_key
 * @property string $merchant_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $status
 * @property string|null $account_name
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\MwsAccount newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\MwsAccount newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\MwsAccount query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\MwsAccount whereAccountName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\MwsAccount whereAwsAccessKeyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\MwsAccount whereAwsSecretAccessKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\MwsAccount whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\MwsAccount whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\MwsAccount whereMerchantId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\MwsAccount whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\MwsAccount whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\MwsAccount whereUserId($value)
 * @mixin \Eloquent
 */
class MwsAccount extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'aws_access_key_id',
        'aws_secret_access_key',
        'merchant_id',
        'user_id',
        'account_name',
    ];

    public function hasStatus($userId)
    {
        return $this->where('status', 1)
            ->where('user_id', $userId)
            ->count();
    }
}
