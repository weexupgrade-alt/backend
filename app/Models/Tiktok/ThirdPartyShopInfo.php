<?php

namespace App\Models\Tiktok;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int    $id
 * @property int    $user_id
 * @property int    $shop_id
 * @property string $shop_name
 * @property string $platform
 * @property string $shop_access_token
 * @property string $shop_refresh_token
 * @property int    $access_token_expire_in
 * @property int    $refresh_token_expire_in
 * @property string $tk_shop_cipher
 * @property string $tk_shop_code
 * @property string $tk_seller_base_region
 * @property string $tk_open_id
 * @property string $tk_seller_name
 * @property string $tk_user_type
 * @property array  $tk_granted_scopes
 * @property array  $tk_warehouse_map
 */
class ThirdPartyShopInfo extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $fillable = [
        'user_id',                            // 至美通用户 ID
        'shop_id',                            // 第三方店铺 ID
        'shop_name',                          // 第三方店铺名称
        'platform',                           // 第三方店铺类型: TIKTOK
        'tk_warehouse_map',                   // tk仓库映射
        'shop_access_token',                  // 第三方店铺访问令牌
        'shop_refresh_token',                 // 第三方店铺刷新令牌
        'access_token_expire_in',             // 第三方店铺令牌过期时间
        'refresh_token_expire_in',            // 第三方店铺刷新令牌过期时间
        'tk_shop_cipher',                     // tk店铺密钥
        'tk_shop_code',                       // tk店铺编码
        'tk_seller_base_region',              // tk卖家注册地区
        'tk_open_id',                         // tk店铺开放平台 ID
        'tk_seller_name',                     // tk卖家名称
        'tk_user_type',                       // tk用户类型
        'tk_granted_scopes',                  // tk授权范围
    ];

    protected $casts = [
        'tk_granted_scopes' => 'array',
        'tk_warehouse_map'  => 'array',
    ];

    public function tkPullOrderUserConfig(): HasOne
    {
        return $this->hasOne(TkPullOrderUserConfig::class);
    }

    public function thirdPartyShopCommodityMap(): HasMany
    {
        return $this->hasMany(ThirdPartyShopCommodityMap::class);
    }
}
