<?php

namespace App\Models\Tiktok;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int    $id
 * @property int    $user_id
 * @property int    $third_party_shop_info_id
 * @property int    $third_party_product_id
 * @property int    $third_party_sku_id
 * @property string $third_party_seller_sku
 * @property string $third_party_sku_info
 * @property int    $local_sku_id
 * @property string $local_seller_sku
 * @property string $platform
 */
class ThirdPartyShopCommodityMap extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;
    use HasSnowflakePrimary;

    public const PLATFORM_TIKTOK = 'TIKTOK';

    protected $fillable = [
        'user_id',                            // 至美通用户 ID
        'third_party_shop_info_id',           // 第三方店铺信息 ID
        'third_party_product_id',             // 第三方商品 ID
        'third_party_sku_id',                 // 第三方 SKU ID
        'third_party_seller_sku',             // 第三方 SKU 名称
        'third_party_sku_info',               // 第三方 SKU 信息
        'local_sku_id',                       // 本地 SKU ID
        'local_seller_sku',                   // 本地 SKU 名称
        'platform',                           // 第三方店铺类型: TIKTOK
    ];
}
