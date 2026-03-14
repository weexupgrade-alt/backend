<?php

namespace App\Models;

use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\WarehouseShippingChannel
 *
 * @property int $warehouse_id
 * @property string $channel_key
 * @property bool $statusWarehouseBindChannel
 * @property int $id
 * @property bool $is_support_outbound_create true 支持。false 不支持。
 * @property bool $is_support_return_create true 支持。false 不支持。
 * @property array|null $supported_outbound_types 支持的出库单类型(枚举 outbound_order, customer_label, bill_to_third, transfer)，为空表示不区分出库单类型
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property bool $status true 启用。false 禁用。
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class WarehouseShippingChannel extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    public const STATUS_ACTIVE = true;
    public const STATUS_INACTIVE = false;

    protected $fillable = [
        'warehouse_id',
        'channel_key',
        'is_support_outbound_create',
        'is_support_return_create',
        'supported_outbound_types',
    ];

    protected $casts = [
        'is_support_outbound_create' => 'boolean',
        'is_support_return_create' => 'boolean',
        'supported_outbound_types' => 'array',
        'status' => 'boolean',
    ];

    public static function boot()
    {
        parent::boot();

        static::saved(function (WarehouseShippingChannel $model) {
            Cache::forget(self::getCacheKey($model->warehouse_id));
        });

        static::deleted(function (WarehouseShippingChannel $model) {
            Cache::forget(self::getCacheKey($model->warehouse_id));
        });
    }

    public static function getCacheKey($warehouseId)
    {
        return 'warehouse_channels_config:' . $warehouseId;
    }

    /**
     * 获取仓库绑定渠道配置（带缓存）
     * @param $warehouseId
     * @return array
     */
    public static function getWarehouseChannelsConfig($warehouseId)
    {
        return Cache::remember(self::getCacheKey($warehouseId), 86400, function () use ($warehouseId) {
            /** @var Collection|WarehouseShippingChannel[] $channels */
            $channels = self::query()
                ->where([
                    'warehouse_id' => $warehouseId,
                    'status' => self::STATUS_ACTIVE,
                ])
                ->get();

            $config = [];
            foreach ($channels as $channel) {
                $config[$channel->channel_key] = [
                    'is_support_outbound_create' => $channel->is_support_outbound_create,
                    'is_support_return_create' => $channel->is_support_return_create,
                    'supported_outbound_types' => $channel->supported_outbound_types,
                ];
            }
            return $config;
        });
    }

    public static function getWarehouseBindChannelList($warehouseId)
    {
        $config = self::getWarehouseChannelsConfig($warehouseId);
        return array_keys($config);
    }

    /**
     * 检查传入的渠道是否可用
     * @param int $warehouseId 仓库ID
     * @param string $channelKey 渠道KEY
     * @param bool $noException 默认抛异常
     * @return bool
     */
    public static function checkWarehouseBindChannelValid($warehouseId, $channelKey, $noException = false)
    {
        $query = self::where([
            'warehouse_id' => $warehouseId,
            'status' => self::STATUS_ACTIVE,
            'channel_key' => $channelKey,
        ])->count();
        if ($query == 0) {
            if ($noException) {
                return false;
            } else {
                throw new LogicException(Helper::trans('warehouse-shipping-channel.check-warehouse-bind-channel-valid.channel-not-available', ['channel' => $channelKey]));
            }
        }
        return true;
    }
}
