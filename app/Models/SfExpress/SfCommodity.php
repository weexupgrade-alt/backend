<?php

namespace App\Models\SfExpress;

use App\Commodity;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class SfCommodity
 * * @package App\Models\SfExpress
 *
 * @property int         $id
 * @property int         $sf_user_id
 * @property int         $user_id                    关联用户id
 * @property int|null    $commodity_id               关联商品id
 * @property int|null    $transaction_id             关联交易id
 * @property string|null $company_code               公司代码
 * @property string      $sku_no                     商品SKU
 * @property string      $item_name                  商品名称
 * @property string      $state                      状态
 * @property string|null $description                商品描述
 * @property string|null $standard_description       标准描述
 * @property int|null    $qc                         质检要求 0-不质检 1-质检
 * @property float|null  $length                     长度
 * @property float|null  $width                      宽度
 * @property float|null  $height                     高度
 * @property float|null  $weight                     重量
 * @property string|null $weight_um                  重量单位
 * @property string|null $quantity_um                数量单位
 * @property float|null  $quality_proportion         质检比例
 * @property int|null    $is_present                 是否为赠品 0-否 1-是
 * @property int|null    $is_virtual_product         是否为虚拟商品 0-否 1-是
 * @property string|null $transport_property         运输属性
 * @property int|null    $is_fragile                 是否易碎 0-否 1-是
 * @property string|null $item_class                 商品类别
 * @property string|null $item_style                 商品款式
 * @property string|null $item_color                 商品颜色
 * @property string|null $item_size                  商品尺寸
 * @property string|null $english_name               英文名称
 * @property string|null $freight_class              运费类别
 * @property string|null $battery_type               电池类型
 * @property string|null $ean                        EAN
 * @property string|null $upc                        UPC
 * @property string|null $gtin                       GTIN
 * @property string|null $storage_temperature        存储温度
 * @property string|null $transport_temperature      运输温度
 * @property int|null    $expiration_date_days       保质期天数
 * @property string|null $shelf_life                 保质期
 * @property int|null    $qtymin                     最小包装数量
 * @property string|null $lot_template               批次模板
 * @property int|null    $serial_num_track_inbound   入库序列号跟踪 0-否 1-是
 * @property int|null    $serial_num_track_outbound  出库序列号跟踪 0-否 1-是
 * @property int|null    $serial_num_track_inventory 库存序列号跟踪 0-否 1-是
 * @property string|null $bom_action                 BOM操作
 * @property string|null $item_classify1             商品分类1
 * @property string|null $item_classify2             商品分类2
 * @property string|null $item_classify3             商品分类3
 * @property string|null $user_def1                  自定义字段1
 * @property string|null $user_def2                  自定义字段2
 * @property string|null $user_def3                  自定义字段3
 * @property string|null $user_def4                  自定义字段4
 * @property string|null $user_def5                  自定义字段5
 * @property string|null $user_def6                  自定义字段6
 * @property string|null $user_def7                  自定义字段7
 * @property string|null $user_def8                  自定义字段8
 * @property string|null $user_def9                  自定义字段9
 * @property string|null $user_def10                 自定义字段10
 * @property string|null $user_def11                 自定义字段11
 * @property string|null $user_def12                 自定义字段12
 * @property string|null $user_def13                 自定义字段13
 * @property string|null $user_def14                 自定义字段14
 * @property string|null $user_def15                 自定义字段15
 * @property string|null $user_def16                 自定义字段16
 * @property string|null $user_def17                 自定义字段17
 * @property string|null $user_def18                 自定义字段18
 * @property string|null $user_def19                 自定义字段19
 * @property string|null $user_def20                 自定义字段20
 * @property string|null $user_def21                 自定义字段21
 * @property string|null $user_def22                 自定义字段22
 * @property string|null $barcode1                   条形码1
 * @property string|null $barcode2                   条形码2
 * @property string|null $barcode3                   条形码3
 * @property string|null $barcode4                   条形码4
 * @property string|null $barcode5                   条形码5
 * @property string|null $item_category1             商品类别1
 * @property string|null $item_category2             商品类别2
 * @property string|null $item_category3             商品类别3
 * @property string|null $item_category4             商品类别4
 * @property string|null $item_category5             商品类别5
 * @property string|null $item_category6             商品类别6
 * @property string|null $item_category7             商品类别7
 * @property string|null $item_category8             商品类别8
 * @property string|null $item_category9             商品类别9
 * @property string|null $item_category10            商品类别10
 * @property string|null $ori_country                原产国
 * @property int|null    $default_vendor_id          默认供应商ID
 * @property string|null $inv_uom                    库存单位
 * @property string|null $storage_temp_type          存储温度类型
 * @property int|null    $is_import                  是否进口 0-否 1-是
 * @property int|null    $storage_layers_per_pallet  每托盘存储层数
 * @property int|null    $storage_cases_per_layer    每层存储箱数
 * @property int|null    $storage_cases_per_pallet   每托盘存储箱数
 * @property int|null    $shelf_life_ind             保质期标识 0-否 1-是
 * @property string|null $shelf_life_type            保质期类型
 * @property int|null    $shelf_life_buf_days        保质期缓冲天数
 * @property int|null    $near_validity_days         临近有效期天数
 * @property int|null    $in_life_days               入库后保质期天数
 * @property int|null    $out_life_days              出库后保质期天数
 * @property int|null    $shelf_life_month           保质期月数
 * @property string|null $remark                     备注
 * @property string|null $approval_number            批准文号
 * @property string|null $manufacturer               生产厂家
 * @property int|null    $is_high_value              是否高价值 0-否 1-是
 * @property string|null $seller_no                  卖家编号
 * @property float|null  $reg_gross_weight           注册毛重
 * @property float|null  $reg_sku_length             注册长度
 * @property float|null  $reg_sku_width              注册宽度
 * @property float|null  $reg_sku_high               注册高度
 * @property int|null    $include_package            含包装 0-否 1-是
 * @property int|null    $with_battery               含电池 0  -否 1-是
 * @property string|null $assembly_use_code          组装用途代码
 * @property string|null $technical_size             技术尺寸
 * @property string|null $sku_file_list              SKU文件列表
 * @property int|null    $active_flag                是否有效 0-否 1-是
 * @property string|null $length_picture_list        长度图片列表
 * @property float|null  $price                      价格
 * @property array|null  $containers                 包装规格
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class SfCommodity extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use softDeletes;
    use AuditableTrait;
    use StateMachine;

    public const STATE_DRAFT = 'draft';
    public const STATE_ACCEPTED = 'created';

    protected $table = 'sf_commodities';

    protected $fillable = [
        'sf_user_id',
        'user_id',
        'commodity_id',
        'transaction_id',
        'company_code',
        'sku_no',
        'item_name',
        'state',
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
        'user_def9',
        'user_def10',
        'user_def11',
        'user_def12',
        'user_def13',
        'user_def14',
        'user_def15',
        'user_def16',
        'user_def17',
        'user_def18',
        'user_def19',
        'user_def20',
        'user_def21',
        'user_def22',
        'barcode1',
        'barcode2',
        'barcode3',
        'barcode4',
        'barcode5',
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
        'ori_country',
        'default_vendor_id',
        'inv_uom',
        'storage_temp_type',
        'is_import',
        'storage_layers_per_pallet',
        'storage_cases_per_layer',
        'storage_cases_per_pallet',
        'shelf_life_ind',
        'shelf_life_type',
        'shelf_life_buf_days',
        'near_validity_days',
        'in_life_days',
        'out_life_days',
        'shelf_life_month',
        'remark',
        'approval_number',
        'manufacturer',
        'is_high_value',
        'seller_no',
        'reg_gross_weight',
        'reg_sku_length',
        'reg_sku_width',
        'reg_sku_high',
        'include_package',
        'with_battery',
        'assembly_use_code',
        'technical_size',
        'sku_file_list',
        'active_flag',
        'length_picture_list',
        'price',
        'containers',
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


    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $events = [
            [
                'name' => 'accept',
                'from' => static::STATE_DRAFT,
                'to'   => static::STATE_ACCEPTED
            ]
        ];

        $this->createMachine(self::getStatesList(), self::STATE_DRAFT, $events);
    }

    public static function getStatesList(): array
    {
        return [
            self::STATE_DRAFT,
            self::STATE_ACCEPTED
        ];
    }

    public function sfUser(): BelongsTo
    {
        return $this->belongsTo(SfUser::class, 'sf_user_id', 'id');
    }

    public function commodity(): HasOne
    {
        return $this->hasOne(Commodity::class, 'id', 'commodity_id');
    }

    /**
     * 用于顺丰汇总账号使用方式-根据 SKU 模糊查询
     *
     * 1. 产品列表 （单 SKU 查询目前支持模糊查询则不额外处理）
     * 2. 入库单列表 （需要额外处理）
     * 3. 库存列表 （单 SKU 查询目前支持模糊查询则不额外处理）
     * 4. 出入库记录 （需要额外处理）
     * 5. 出库单列表（单 SKU 查询目前支持模糊查询则不额外处理）
     */
    public static function sFBySKU($query, $SKU)
    {
        return $query->where('SKU', 'like', '%' . $SKU . '%');
    }
}
