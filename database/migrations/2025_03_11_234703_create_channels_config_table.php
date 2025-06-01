<?php
// phpcs:ignoreFile

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class CreateChannelsConfigTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('channels_config', function (Blueprint $table) {
            $table->id();  // 默认自增主键
            $table->string('key', 50)->comment('渠道唯一标识');  // 渠道唯一标识
            $table->string('name', 100)->comment('渠道名称');  // 渠道名称
            $table->string('english_name', 100)->comment('渠道英文名称');  // 渠道英文名称
            $table->string('chinese_name', 100)->comment('渠道中文名称');  // 渠道中文名称
            $table->string('api', 50)->comment('渠道API对接标识');  // 渠道API对接标识
            $table->jsonb('api_params')->default('[]')->comment('API参数');  // API参数
            $table->jsonb('extra_params')->default('[]')->comment('附加参数');  // 附加参数

            // 尺寸与重量限制
            $table->string('weight_limit', 20)->nullable()->comment('重量限制');  // 重量限制
            $table->string('length_limit', 20)->nullable()->comment('长度限制');  // 长度限制
            $table->string('width_limit', 20)->nullable()->comment('宽度限制');  // 宽度限制
            $table->string('height_limit', 20)->nullable()->comment('高度限制');  // 高度限制
            $table->string('longest_side', 256)->nullable()->comment('三边最长');  // 三边最长
            $table->string('second_long_side', 20)->nullable()->comment('第二长边');  // 第二长边
            $table->string('third_long_side', 20)->nullable()->comment('第三长边');  // 第三长边
            $table->string('dimension_equation', 20)->default('L+W+H')->comment('尺寸计算公式');  // 尺寸计算公式
            $table->string('dimension_limit', 20)->nullable()->comment('尺寸限制');  // 尺寸限制
            $table->integer('vol_weight_parameter')->nullable()->comment('体积重量参数');  // 体积重量参数
            $table->string('price_table_weight_unit',10)->default('g')->comment('尺寸单位');  // 体积重量参数

            // 费用相关
            $table->decimal('price', 10)->nullable()->comment('价格');  // 价格
            $table->decimal('fule_rate', 10, 3)->nullable()->comment('燃油费用率');  // 燃油费用率

            // 关联区域 & 价格表
            $table->string('zone_table', 50)->nullable()->comment('区域表');  // 区域表
            $table->string('price_table', 50)->nullable()->comment('价格表');  // 价格表
            $table->string('remote_extra_table', 50)->nullable()->comment('偏远区域表');  // 偏远区域表
            $table->jsonb('remote_extra_price')->default('[]')->comment('偏远区域费用');  // 偏远区域费用

            // 功能支持
            $table->boolean('use_remote_zone')->default(false)->comment('是否支持偏远地区');  // 是否支持偏远地区
            $table->boolean('use_warehouse_zone')->default(false)->comment('是否支持仓库区域');  // 是否支持仓库区域
            $table->boolean('outbound_channel')->default(false)->comment('是否支持出库');  // 是否支持出库
            $table->boolean('return_channel')->default(false)->comment('是否支持退件');  // 是否支持退件
            $table->boolean('disabled')->default(false)->comment('是否禁用');  // 是否禁用

            // 时间戳
            $table->timestamps();  // 默认当前时间

            // 添加普通索引
            $table->index('key');  // 为 key 字段添加普通索引
        });

        // 数据填充
        DB::table('channels_config')->insert([
            'key' => 'ZIPTO_EXP',
            'name' => 'ZIPTO EXP',
            'chinese_name' => '至美通快速小包（EXP)',
            'english_name' => 'ZIPTO EXP',
            'api' => 'zipto_exp',
            'api_params' => json_encode([]),
            'extra_params' => json_encode([]),
            'weight_limit' => '0-450)',
            'longest_side' => '0-54)',
            'second_long_side' => '0-42)',
            'third_long_side' => '0-35)',
            'dimension_limit' => '<55000',
            'vol_weight_parameter' => null,
            'price' => null,
            'fule_rate' => null,
            'zone_table' => 'osm_zone',
            'price_table' => 'zipto_exp',
            'remote_extra_table' => 'osm_zone',
            'remote_extra_price' => json_encode(['default' => 1.25]),
            'use_remote_zone' => true,
            'use_warehouse_zone' => true,
            'outbound_channel' => false,
            'return_channel' => false,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key' => 'FedEx_GRD',
            'name' => 'FedEx GROUND SMALL',
            'chinese_name' => 'FedEx 地面服务 小货',
            'english_name' => 'FedEx GROUND Small',
            'api' => 'fedex',
            'api_params' => json_encode([
                'Service' => [
                    'Code' => 'ULC',
                ],
                // 自有FedEx渠道，支持签名费
                'sigconPrice' => 6,
                'requiredMeta' => ['service'],
                'switch' => [
                    [
                        'class' => ['App\BulkOutboundOrder', 'App\OutboundOrder'],
                        'users' => ['*'],
                        // 随机返回接口；random随机；percent百分比概率
                        'rule' => 'percent',
                        'api' => [100 => 'fedex', 0 => 'ck1_fedex'],
                    ],
                ],
            ]),
            'extra_params' => json_encode([]),
            'weight_limit' => '0-67500)',
            'length_limit' => '<274',
            'width_limit' => '<274',
            'height_limit' => '<274',
            'dimension_equation' => 'L+2(W+H)',
            'dimension_limit' => '<419',
            'vol_weight_parameter' => 7000,
            'price' => null,
            'fule_rate' => null,
            'zone_table' => 'fedex_zone',
            'price_table' => 'fedex_ground',
            'remote_extra_table' => 'fedex_zone',
            'remote_extra_price' => json_encode([
                'zonea' => 6.5,
                'zoneb' => 8.5,
                'mountainous' => 16,
            ]),
            'use_remote_zone' => true,
            'use_warehouse_zone' => true,
            'outbound_channel' => false,
            'return_channel' => false,
            'disabled' => true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'FedEx_GRD_LARGE',
            'name'=> 'FedEx GROUND LARGE',
            'english_name'=> 'FedEx GROUND Large',
            'chinese_name'=> 'FedEx 地面服务 大货',
            'api'=> 'fedex_large',
            'api_params'=> json_encode([
                'Service' => [
                    'Code' => 'ULC',
                ],
                // 自有FedEx渠道，支持签名费
                'sigconPrice' => 5,
                'requiredMeta' => ['service'],
                'switch' => [],
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-67500)',
            'length_limit'=> '<272',
            'width_limit'=> '<272',
            'height_limit'=> '<272',
            'dimension_equation'=> 'L+2(W+H)',
            'dimension_limit'=> '<=407',
            'vol_weight_parameter'=> 8000,
            'price'=> null,
            'fule_rate' => null,
            'zone_table'=> 'fedex_zone',
            'price_table'=> 'fedex_ground_large',
            'remote_extra_table'=> 'fedex_zone',
            'remote_extra_price'=> json_encode([
                'zonea' => 3.5,
                'zoneb' => 4,
                'mountainous' => 18,
            ]),
            'use_remote_zone'=> true,
            'use_warehouse_zone'=> true,
            'outbound_channel'=> false,
            'return_channel'=> false,
            'disabled'=> false,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'POST_CAD',
            'name'=> 'POST CAD',
            'english_name'=> 'POST CAD Ground',
            'chinese_name'=> 'POST CAD 地面服务',
            'api'=> 'post_cad',
            'api_params'=> json_encode([
                'Service' => [
                    'Code' => '03',
                    'ReturnLabelType' => 'RETURN_ORDER',
                ],
                'sigconPrice' => 3.5,
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-30000)',
            'length_limit'=> '<200',
            'dimension_equation'=> 'L+2(W+H)',
            'dimension_limit'=> '<300',
            'vol_weight_parameter'=> 5000,
            'zone_table'=> 'post_cad_ground',
            'price_table'=> 'post_cad_ground',
            'remote_extra_table'=> 'ups_zone',
            'remote_extra_price'=> json_encode([]),
            'use_warehouse_zone'=> true,
            'outbound_channel'=> true,
            'return_channel'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'UPS_CAD_GRD',
            'name'=> 'UPS Ground CAD',
            'english_name'=> 'UPS Ground CAD',
            'chinese_name'=> 'UPS 地面服务',
            'api'=> 'ups_cad',
            'api_params'=> json_encode([
                'Service' => [
                    'Code' => '11',
                    'ReturnLabelType' => 'RETURN_ORDER',
                ],
                'sigconPrice' => 5,
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-67500)',
            'length_limit'=> '<274',
            'dimension_equation'=> 'L+2(W+H)',
            'dimension_limit'=> '<419',
            'vol_weight_parameter'=> 5000,
            'zone_table'=> 'ups_cad_ground',
            'price_table'=> 'ups_cad_ground',
            'remote_extra_table'=> 'ups_cad_zone',
            'remote_extra_price'=> json_encode([
                'zonea' => 4,
                'zoneb' => 4,
                'zonec' => 16,
                'zoned' => 40,
            ]),
            'use_remote_zone'=> true,
            'use_warehouse_zone'=> true,
            'outbound_channel'=> true,
            'return_channel'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'E-PAQ-SELECT',
            'name'=> 'E-PAQ-SELECT',
            'english_name'=> 'E-PAQ-SELECT',
            'chinese_name'=> 'E-PAQ-SELECT',
            'api'=> 'asendia',
            'api_params'=> json_encode([
                'ProductCode' => 'A123'
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-29700',
            'length_limit'=> '<78.5',
            'dimension_equation'=> 'L+2(W+H)',
            'dimension_limit'=> '<137',
            'zone_table'=> 'asendia_e_paq_zone',
            'price_table'=> 'asendia_e_paq_select',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'E-PAQ-STANDARD',
            'name'=> 'E-PAQ-STANDARD',
            'english_name'=> 'E-PAQ-STANDARD',
            'chinese_name'=> 'E-PAQ-STANDARD',
            'api'=> 'asendia',
            'api_params'=> json_encode([
                'ProductCode' => 'PAR'
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-1996',
            'length_limit'=> '(15-60)',
            'height_limit'=> '>10',
            'dimension_equation'=> 'L+W+H',
            'dimension_limit'=> '<91',
            'zone_table'=> 'asendia_e_paq_zone',
            'price_table'=> 'asendia_e_paq_standard',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'E-PAQ-PLUS',
            'name'=> 'E-PAQ-PLUS',
            'english_name'=> 'E-PAQ-PLUS',
            'chinese_name'=> 'E-PAQ-PLUS',
            'api'=> 'asendia',
            'api_params'=> json_encode([
                'ProductCode' => 'SDU'
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-1996',
            'length_limit'=> '(15-60)',
            'height_limit'=> '>10',
            'dimension_equation'=> 'L+W+H',
            'dimension_limit'=> '<91',
            'zone_table'=> 'asendia_e_paq_zone',
            'price_table'=> 'asendia_e_paq_plus',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'DHL_EC_EXP',
            'name'=> 'DHL EC EXP',
            'english_name'=> 'DHL EC EXP',
            'chinese_name'=> 'DHL快速小包（EXP)',
            'api'=> 'dhl',
            'api_params'=> json_encode([
                'orderedProduct' => 'EXP',
                'sigconPrice' => 3.25,
                'requiredMeta' => ['service'],
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-450)',
            'longest_side'=> '0-54)',
            'second_long_side'=> '0-42)',
            'third_long_side'=> '0-35)',
            'vol_weight_parameter'=> null,
            'zone_table'=> 'dhl_ec_zone',
            'price_table'=> 'dhl_ec_exp',
            'remote_extra_table'=> 'dhl_zone',
            'remote_extra_price'=> json_encode([
                'default' => 1.75,
            ]),
            'use_warehouse_zone'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'DHL_EC_EXP_PLUS',
            'name'=> 'DHL EC EXP PLUS',
            'english_name'=> 'DHL EC EXP PLUS',
            'chinese_name'=> 'DHL快速大包（EXP)',
            'api'=> 'dhl',
            'api_params'=> json_encode([
                'orderedProduct' => 'EXP',
                'sigconPrice' => 3.25,
                'requiredMeta' => ['service'],
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '450-11250)',
            'longest_side'=> '0-54)',
            'second_long_side'=> '0-42)',
            'third_long_side'=> '0-35)',
            'vol_weight_parameter'=> 6000,
            'zone_table'=> 'dhl_ec_zone',
            'price_table'=> 'dhl_ec_exp_plus',
            'remote_extra_table'=> 'dhl_zone',
            'remote_extra_price'=> json_encode([
                'default' => 1.75,
            ]),
            'use_warehouse_zone'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'DHL_EC_MAX',
            'name'=> 'DHL EC MAX',
            'english_name'=> 'DHL EC MAX',
            'chinese_name'=> 'DHL急速大/小包（MAX)',
            'api'=> 'dhl',
            'api_params'=> json_encode([
                'orderedProduct' => 'MAX',
                'sigconPrice' => 3.25,
                'requiredMeta' => ['service'],
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-11250)',
            'longest_side'=> '0-54)',
            'second_long_side'=> '0-42)',
            'third_long_side'=> '0-35)',
            'vol_weight_parameter'=> 6000,
            'zone_table'=> 'dhl_ec_zone',
            'price_table'=> 'dhl_ec_exp_max',
            'remote_extra_table'=> 'dhl_zone',
            'remote_extra_price'=> json_encode([
                'default' => 1.75,
            ]),
            'use_remote_zone'=> true,
            'use_warehouse_zone'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'DHL_PARCEL_INT_DIRECT_PLT',
            'name'=> 'DHL PARCEL INT DIRECT PLT',
            'english_name'=> 'DHL PARCEL INT DIRECT PLT',
            'chinese_name'=> 'DHL PARCEL INT DIRECT PLT',
            'api'=> 'dhl',
            'api_params'=> json_encode([
                'orderedProduct' => 'PLT',
                'requiredMeta' => [],
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-18900)',
            'longest_side'=> '0-100)',
            'dimension_equation'=> 'L+(W+H)*2',
            'dimension_limit'=> '<=200',
            'zone_table'=> 'dhl_parcel_int_direct_plt_zone',
            'price_table'=> 'dhl_parcel_int_direct_plt',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'DHL_PARCEL_INT_STANDARD_PLY',
            'name'=> 'DHL PARCEL INT STANDARD PLY',
            'english_name'=> 'DHL PARCEL INT STANDARD PLY',
            'chinese_name'=> 'DHL PARCEL INT STANDARD PLY',
            'api'=> 'dhl',
            'api_params'=> json_encode([
                'orderedProduct' => 'PLY',
                'requiredMeta' => [],
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-18900)',
            'longest_side'=> '0-115)',
            'second_long_side'=> '0-55)',
            'third_long_side'=> '0-55)',
            'dimension_equation'=> 'L+(W+H)*2',
            'dimension_limit'=> '<=290',
            'zone_table'=> 'dhl_parcel_int_standard_ply_zone',
            'price_table'=> 'dhl_parcel_int_standard_ply',
            'disabled'=> false,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'DHL_PACKET_INT_PKY',
            'name'=> 'DHL_PACKET_INT_PKY',
            'english_name'=> 'DHL_PACKET_INT_PKY',
            'chinese_name'=> 'DHL_PACKET_INT_PKY',
            'api'=> 'dhl',
            'api_params'=> json_encode([
                'orderedProduct' => 'PKY',
                'requiredMeta' => [],
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-1980)',
            'longest_side'=> '0-55)',
            'second_long_side'=> '0-55)',
            'third_long_side'=> '0-55)',
            'dimension_equation'=> 'L+W+H',
            'dimension_limit'=> '<=85',
            'zone_table'=> 'dhl_parcel_int_pky_zone',
            'price_table'=> 'dhl_parcel_int_pky',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'ZIPTO_LTWT',
            'name'=> 'ZIPTO Lightweight Parcel',
            'english_name'=> 'ZIPTO Lightweight Parcel',
            'chinese_name'=> '至美通自营虚拟仓小包',
            'api'=> 'osm',
            'api_params'=> json_encode([]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-450',
            'vol_weight_parameter'=> 7000,
            'zone_table'=> 'osm_zone',
            'price_table'=> 'zipto_ltwt',
            'price_table_weight_unit' => 'oz',
            'use_remote_zone'=> true,
            'use_warehouse_zone'=> true,
            'disabled'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'ZIPTO_PS',
            'name'=> 'ZIPTO Parcel Select',
            'english_name'=> 'ZIPTO Parcel Select',
            'chinese_name'=> '至美通自营虚拟仓大包',
            'api'=> 'osm',
            'api_params'=> json_encode([]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '450-4500',
            'vol_weight_parameter'=> 7000,
            'zone_table'=> 'osm_zone',
            'price_table'=> 'zipto_ps',
            'price_table_weight_unit'=> 'lb',
            'use_remote_zone'=> true,
            'use_warehouse_zone'=> true,
            'disabled'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'UPS_2_DAY_AIR',
            'name'=> 'UPS 2 DAY AIR',
            'english_name'=> 'UPS 2 DAY AIR',
            'chinese_name'=> 'UPS 两日达服务',
            'api'=> 'ups',
            'api_params'=> json_encode([
                'Service' => [
                    'Code' => '02',
                ],
                'sigconPrice' => 6,
                'requiredMeta' => ['service'],
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-67500',
            'vol_weight_parameter'=> 5000,
            'zone_table'=> 'ups_ground',
            'price_table'=> 'ups_2nd',
            'remote_extra_table'=> 'ups_zone',
            'remote_extra_price'=> json_encode([
                'zonea' => 5.5,
                'zoneb' => 6.5,
                'mountainous' => 13.5,
                'alaska' => 38,
                'hawaii' => 16.5,
            ]),
            'use_warehouse_zone'=> true,
            'outbound_channel'=> true,
            'disabled'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'UPS_GRD',
            'name'=> 'UPS Ground',
            'english_name'=> 'UPS Ground',
            'chinese_name'=> 'UPS 地面服务',
            'api'=> 'ups',
            'api_params'=> json_encode([
                'Service' => [
                    'Code' => '03',
                    'ReturnLabelType' => 'RETURN_ORDER',
                ],
                'sigconPrice' => 6.5,
                'requiredMeta' => ['service'],
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-67500)',
            'vol_weight_parameter'=> 7000,
            'zone_table'=> 'ups_ground',
            'price_table'=> 'ups_ground',
            'remote_extra_table'=> 'ups_zone',
            'remote_extra_price'=> json_encode( [
                'zonea' => 6,
                'zoneb' => 7,
                'mountainous' => 14.5,
                'alaska' => 40.5,
                'hawaii' => 17.5,
            ]),
            'use_warehouse_zone'=> true,
            'outbound_channel'=> true,
            'return_channel'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'UPS_Mail_Innovations_Return',
            'name'=> 'UPS Mail Innovations Return',
            'english_name'=> 'UPS Mail Innovations Return',
            'chinese_name'=> '邮政退件渠道',
            'api'=> 'ups',
            'api_params'=> json_encode([
                'Service' => [
                    'Code' => 'M7',
                    'ReturnLabelType' => 'SINGLE_MAIL_INNOVATIONS_RETURN',
                ]
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-31751.465',
            'vol_weight_parameter'=> 10000,
            'zone_table'=> 'ups_mail_return',
            'price_table'=> 'ups_mail_return',
            'use_remote_zone'=> true,
            'use_warehouse_zone'=> true,
            'return_channel'=> true,
            'disabled'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'USPS_FC_PACKAGE',
            'name'=> 'United State Postal Service',
            'english_name'=> 'USPS First Class (Package)',
            'chinese_name'=> '美国邮政小包',
            'api'=> 'kcl_usps',
            'api_params'=> json_encode([
                'Service' => [
                    'Code' => [
                        ['eVS PriorityMail'], // >=455g
                        ['eVS FirstClass'] // <455g
                    ]
                ],
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-453.308',
            'length_limit'=> '<34',
            'width_limit'=> '<17',
            'height_limit'=> '<17',
            'zone_table'=> 'usps_zone',
            'price_table'=> 'usps_fc_pkg',
            'price_table_weight_unit' => 'oz',
            'use_warehouse_zone'=> true,
            'outbound_channel'=> true,
            'disabled'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'USPS_PM',
            'name'=> 'USPS Priority Mail',
            'english_name'=> 'USPS Priority Mail',
            'chinese_name'=> '美国邮政大包',
            'api'=> 'kcl_usps',
            'api_params'=> json_encode([
                'Service' => [
                    'Code' => [
                        ['eVS PriorityMail'], // >=455g
                        ['eVS FirstClass'] // <455g
                    ]
                ],
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-31751.465',
            'dimension_equation'=> 'L+2(W+H)',
            'dimension_limit'=> '<274.32',
            'vol_weight_parameter'=> 5000,
            'fule_rate' => 0.21,
            'zone_table'=> 'usps_zone',
            'price_table'=> 'usps_pm',
            'price_table_weight_unit'=> 'lb',
            'use_warehouse_zone'=> true,
            'outbound_channel'=> true,
            'disabled'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'USPS_PM_FR_LB',
            'name'=> 'United State Postal Service',
            'english_name'=> 'USPS Priority Mail Flat Rate Large Box',
            'chinese_name'=> '美国邮政PM大号盒子',
            'api'=> 'endicia',
            'api_params'=> json_encode([
                'MailClass' => 'Priority',
                'MailpieceShape' => 'LargeFlatRateBox'
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-31751.465',
            'price'=> 17.05,
            'zone_table'=> 'usps_zone',
            'price_table'=> 'usps_pm',
            'use_warehouse_zone'=> true,
            'disabled'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'ZIPTO_EXP_PLUS',
            'name'=> 'ZIPTO EXP PLUS',
            'english_name'=> 'ZIPTO EXP PLUS',
            'chinese_name'=> '至美通快速大包（EXP)',
            'api'=> 'zipto_exp',
            'api_params'=> json_encode([]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '450-11250)',
            'longest_side'=> '0-54)',
            'second_long_side'=> '0-42)',
            'third_long_side'=> '0-35)',
            'vol_weight_parameter'=> 6000,
            'zone_table'=> 'osm_zone',
            'price_table'=> 'zipto_exp_plus',
            'remote_extra_table'=> 'osm_zone',
            'remote_extra_price'=> json_encode([
                'default' => 1.25,
            ]),
            'use_remote_zone'=> true,
            'use_warehouse_zone'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'ZIPTO_EXP_PLUS_SP',
            'name'=> 'ZIPTO EXP PLUS SP',
            'english_name'=> 'ZIPTO EXP PLUS SP',
            'chinese_name'=> '至美通自营指定大包',
            'api'=> 'zipto_exp',
            'api_params'=> json_encode([]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '900-3150',
            'length_limit'=> '<152.4',
            'dimension_equation'=> 'L+2(W+H)',
            'dimension_limit'=> '<533.4',
            'vol_weight_parameter'=> 7000,
            'zone_table'=> 'osm_zone',
            'price_table'=> 'zipto_exp_plus_sp',
            'use_remote_zone'=> true,
            'use_warehouse_zone'=> true,
            'disabled'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'ZIPTO_HD_LTL',
            'name'=> 'ZIPTO HD LTL',
            'english_name'=> 'ZIPTO HD LTL',
            'chinese_name'=> '至美通住宅地址卡车',
            'api'=> 'void',
            'api_params'=> json_encode([]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-67500)',
            'vol_weight_parameter'=> 6600,
            'fule_rate' => 0.356,
            'zone_table'=> 'zipto_ltl_zone',
            'price_table'=> 'zipto_ltl',
            'price_table_weight_unit' => 'kg',
            'remote_extra_table'=> 'exp_zone',
            'remote_extra_price'=> json_encode([ //偏远地区附加费
                                                 'zonea' => [
                                                     'per_kg' => 0.38, //每kg附加费
                                                     'min_price' => 50, //最小附加费金额
                                                 ],
                                                 'zoneb' => [
                                                     'per_kg' => 0.55,
                                                     'min_price' => 75,
                                                 ],
            ]),
            'use_warehouse_zone'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'ZIPTO_USPS',
            'name'=> 'ZIPTO USPS',
            'english_name'=> 'ZIPTO Post Special Service',
            'chinese_name'=> '至美通邮政专线',
            'api'=> 'kcl_usps',
            'api_params'=> json_encode([
                'Service' => [
                    'Code' => [
                        ['eVS PriorityMail'], // >=455g
                        ['eVS FirstClass'] // <455g
                    ]
                ],
            ]),
            'extra_params'=> json_encode([]),
            'weight_limit'=> '0-2267.96',
            'dimension_equation'=> 'L+2(W+H)',
            'dimension_limit'=> '<274.32',
            'zone_table'=> 'usps_zone',
            'price_table'=> 'zipto_usps',
            'price_table_weight_unit' => 'oz',
            'use_remote_zone'=> true,
            'use_warehouse_zone'=> true,
            'disabled'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::table('channels_config')->insert([
            'key'=> 'PAC_SS',
            'name'=> 'PAC Special Service',
            'english_name'=> 'PAC Special Service',
            'chinese_name'=> '自选特殊渠道',
            'api'=> 'void',
            'api_params'=> json_encode([]),
            'extra_params'=> json_encode([]),
            'outbound_channel'=> true,
            'return_channel'=> true,
            // 'disabled'=> true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('channels_config');
    }
}
