<?php

namespace App\Models\SfExpress;

use App\Commodity;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class SfCommodity extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use softDeletes;
    use AuditableTrait;

    protected $table = 'sf_commodities';

    protected $fillable = [
        'sf_user_id',
        'commodity_id',
        'transaction_id',
        'company_code',
        'sku_no',
        'item_name',
        'description',
        'standard_description',
        'qc',
        'length',
        'width',
        'height',
        'weight',
        'weight_um',
        'quantity_um',
        'quality_proportion',
        'is_present',
        'is_virtual_product',
        'transport_property',
        'is_fragile',
        'item_class',
        'item_style',
        'item_color',
        'item_size',
        'english_name',
        'freight_class',
        'battery_type',
        'ean',
        'upc',
        'gtin',
        'storage_temperature',
        'transport_temperature',
        'expiration_date_days',
        'shelf_life',
        'qtymin',
        'lot_template',
        'serial_num_track_inbound',
        'serial_num_track_outbound',
        'serial_num_track_inventory',
        'bom_action',
        'item_classify1',
        'item_classify2',
        'item_classify3',
        'user_def1',
        'user_def2',
        'user_def3',
        'user_def4',
        'user_def5',
        'user_def6',
        'user_def7',
        'user_def8',
        'barcode1',
        'barcode2',
        'barcode3',
        'barcode4',
        'item_category1',
        'item_category2',
        'item_category3',
        'item_category4',
        'item_category5',
        'item_category6',
        'item_category7',
        'item_category8',
        'item_category9',
        'item_category10',
        'containers'
    ];


    /*
     * containers 示例
     * [
        {
        "Sequence": 1,
        "PackUm": "CS",
        "UmDescr": "箱",
        "ConversionQty": 10,
        "Height": 20.5,
        "Width": 15.5,
        "Length": 30.0,
        "DimensionUm": "CM",
        "Weight": 2.5,
        "WeightUm": "KG",
        "UserDef1": "",
        "UserDef2": "",
        "UserDef3": "",
        "UserDef4": "",
        "UserDef5": "",
        "UserDef6": "",
        "UserDef7": "",
        "UserDef8": ""
        }
    ]
     */
    protected $casts = [
        'containers' => 'array'
    ];

    public function sfUser(): BelongsTo
    {
        return $this->belongsTo(SfUser::class, 'sf_user_id', 'id');
    }

    public function commodity(): HasOne
    {
        return $this->hasOne(Commodity::class, 'id', 'commodity_id');
    }
}
