<?php

namespace App;

use App\Exceptions\LogicException;
use App\Helper;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\OrderAddress
 *
 * @property int $id
 * @property string|null $country
 * @property string|null $contact_name
 * @property string|null $phone
 * @property string|null $fax
 * @property string|null $email
 * @property string|null $company_name
 * @property string|null $street1
 * @property string|null $street2
 * @property string|null $street3
 * @property string|null $city
 * @property string|null $state
 * @property string|null $postal_code
 * @property int $orderable_id
 * @property string $orderable_type
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $is_residence 是否是住宅地址
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read Model|\Eloquent $order
 */
class OrderAddress extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use SoftDeletes;
    use \OwenIt\Auditing\Auditable;

    private $sourceEncode = 'UTF-8,GBK,GB2312,BIG5,ISO-8859-1,SJIS';

    protected $fillable = [
        'country',
        'contact_name',
        'phone',
        'fax',
        'email',
        'company_name',
        'street1',
        'street2',
        'street3',
        'city',
        'state',
        'postal_code',
    ];

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 订单号, 请求批次uuid,操作人名称，操作人角色名
        if (get_class($this->order) == OutboundOrderDelivery::class) {
            /** @phpstan-ignore-next-line */
            $identifier = $this->order?->order?->orderId;
        } else {
            /** @phpstan-ignore-next-line */
            $identifier = $this->order?->orderId;
        }
        return [
            $identifier,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public static function fullStateToAbbr($fullState)
    {
        $data = config('shipping.state_abbr');

        foreach ($data as $row) {
            $full = strtolower(trim($row['full']));
            $abbr = $row['abbr'];

            if ($full == strtolower(trim($fullState))) {
                return $abbr;
            }
        }

        return $fullState;
    }

    public function getPhoneAttribute($value)
    {
        $value = trim($value, chr(0xC2) . chr(0xA0) . " \t\n\r");
        return mb_convert_encoding($value, 'UTF-8', $this->sourceEncode);
    }

    public function getStreet1Attribute($value)
    {
        $value = trim($value, chr(0xC2) . chr(0xA0) . " \t\n\r");
        return mb_convert_encoding($value, 'UTF-8', $this->sourceEncode);
    }

    public function getStreet2Attribute($value)
    {
        $value = trim($value, chr(0xC2) . chr(0xA0) . " \t\n\r");
        return mb_convert_encoding($value, 'UTF-8', $this->sourceEncode);
    }

    public function getStreet3Attribute($value)
    {
        $value = trim($value, chr(0xC2) . chr(0xA0) . " \t\n\r");
        return mb_convert_encoding($value, 'UTF-8', $this->sourceEncode);
    }

    // 清除nbsp、空格、制表符等各种空白字符
    public function getPostalCodeAttribute()
    {
        if (!isset($this->attributes['postal_code'])) {
            return null;
        }
        $postalCode = $this->attributes['postal_code'];
        $postalCode = str_replace(' ', '', $postalCode); // 去除邮编中间的空格
        return trim(str_replace('-', '', $postalCode), chr(0xC2) . chr(0xA0) . " \t\n\r");
    }


    /**
     * @return \Illuminate\Database\Eloquent\Relations\MorphTo
     */
    public function order()
    {
        return $this->morphTo('orderable');
    }

    public static function warehouse($user, $forceid = null)
    {
        return array_merge(static::warehouseAddress($user, $forceid), [
            'contact_name' => $user->nameToString() . '-' . $user->id,
        ]);
    }

    public static function custom($user, $custom, $forceid = null)
    {
        return array_merge(static::warehouseAddress($user, $forceid), [
            'contact_name' => $custom['contact_name'],
            'phone' => $custom['phone'],
        ]);
    }

    // 强制指定仓库ID时，使用强制仓库
    // 没强制指定仓库ID时，使用用户当前所在仓库
    public static function warehouseAddress($user, $forceid = null)
    {
        $warehouseId = $forceid ?: $user->default_warehouse;
        return Warehouse::find($warehouseId)->toArray();
    }

    public static function boot()
    {
        parent::boot();

        self::saving(function ($model) {
            $state = $model->state;
            $model->state = OrderAddress::fullStateToAbbr($state);

            $country = trim($model->country);
            $order = $model->order;

            if (!$country && $model->orderable_type == OutboundOrder::class && $order->order_type == OutboundOrder::TYPE_OUTBOUND_ORDER) {
                throw new LogicException(Helper::trans('order-address.boot.country-required'));
            }

            // 美国邮编必须为纯数字
            if ($model->country == 'US' && !empty($model->postal_code)) {
                $postalCode = $model->postal_code;
                $regex = preg_match_all('/\d+/', $postalCode, $match);
                if ($regex === 0 || $regex === false || $postalCode != implode('', $match[0])) {
                    throw new LogicException(Helper::trans('order-address.boot.postal-code-must-be-number'));
                }
            }

            $model->country = $country;
        });
    }
}
