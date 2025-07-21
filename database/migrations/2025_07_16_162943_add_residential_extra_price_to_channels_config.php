<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddResidentialExtraPriceToChannelsConfig extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // 历史问题这里特殊处理一下uniuni渠道的 enabled_parameters 字段的值
        DB::table('channels_config')->where('key', 'UNIUNI')->update([
            'enabled_parameters' => json_encode([
                'api_params',
                'dimension_equation',
                'dimension_limit',
                'dimension_limit_unit',
                'domestic_channel',
                'label_watermark_params',
                'length_limit',
                'outbound_channel',
                'price_table',
                'price_table_weight_unit',
                'remote_extra_price',
                'remote_extra_table',
                'return_channel',
                'use_warehouse_zone',
                'vol_weight_parameter',
                'weight_limit',
                'weight_limit_unit',
                'zone_table',
                'longest_side',
                'volume_equation',
                'volume_limit'
            ])
        ]);

        Schema::table('channels_config', function (Blueprint $table) {
            $table->decimal('residential_extra_price', 10, 2)->default(0)->comment('住宅附加费，单位为元');
            $table->boolean('can_transform_package')->default(false)->comment('是否可以转换渠道');
            $table->boolean('is_dhl')->default(false)->comment('是否是DHL渠道');
            $table->boolean('is_auto_get_label')->default(false)->comment('是否自动获取标签');
            $table->boolean('is_resize_when_get_label_image')->default(false)->comment('获取label图片时是否裁剪图片');
            $table->string('tracking_query_company')->nullable()->comment('物流查询公司，默认为null');
            $table->boolean('is_set_bill_third_party_in_api')->default(false)->comment('是否为api设置bill-third-party信息');
            $table->boolean('is_support_return_order')->default(false)->comment('是否支持退件');
            $table->boolean('is_user_defined')->default(false)->comment('是否为用户自定义渠道');
            $table->boolean('can_edit_order_manually')->default(false)->comment('是否可以手动修改订单');
            $table->boolean('can_sort_with_other_channel')->default(true)->comment('是否可以和其他渠道一起分拣');
            $table->boolean('is_osm_channel')->default(false)->comment('是否是OSM渠道');
            $table->boolean('need_compliance')->default(false)->comment('是否需要合规检查');
        });


        // 1.1 初始化 residential_extra_price
        // FedEx_GRD => 2.2
        // FedEx_GRD_LARGE => 0.6
        // UPS_2_DAY_AIR => 2.2
        // UPS_CAD_GRD => 0
        // UPS_GRD => 2.2
        // UPS_Mail_Innovations_Return => 2.2
        DB::table('channels_config')->where('key', 'FedEx_GRD')->update(['residential_extra_price' => 2.2]);
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update(['residential_extra_price' => 0.6]);
        DB::table('channels_config')->where('key', 'UPS_2_DAY_AIR')->update(['residential_extra_price' => 2.2]);
        DB::table('channels_config')->where('key', 'UPS_CAD_GRD')->update(['residential_extra_price' => 0]);
        DB::table('channels_config')->where('key', 'UPS_GRD')->update(['residential_extra_price' => 2.2]);
        DB::table('channels_config')->where('key', 'UPS_Mail_Innovations_Return')->update(['residential_extra_price' => 2.2]);


        // 2.1 初始化 can_transform_package
        // DHL_EC_EXP =>  true
        // DHL_EC_EXP_PLUS => true
        // ZIPTO_EXP => true
        // ZIPTO_EXP_PLUS => true
        // ZIPTO_LTWT => true
        // ZIPTO_PS => true
        DB::table('channels_config')->where('key', 'DHL_EC_EXP')->update(['can_transform_package' => true]);
        DB::table('channels_config')->where('key', 'DHL_EC_EXP_PLUS')->update(['can_transform_package' => true]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP')->update(['can_transform_package' => true]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP_PLUS')->update(['can_transform_package' => true]);
        DB::table('channels_config')->where('key', 'ZIPTO_LTWT')->update(['can_transform_package' => true]);
        DB::table('channels_config')->where('key', 'ZIPTO_PS')->update(['can_transform_package' => true]);
        // 2.2 添加所有渠道的 enabled_parameters.can_transform_package
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"can_transform_package\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('can_transform_package'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 3.1 初始化 is_dhl
        // DHL_EC_EXP
        // DHL_EC_EXP_PLUS
        // DHL_EC_MAX
        // DHL_PACKET_INT_PKY
        // DHL_PARCEL_INT_DIRECT_PLT
        // DHL_PARCEL_INT_STANDARD_PLY
        DB::table('channels_config')->where('key', 'DHL_EC_EXP')->update(['is_dhl' => true]);
        DB::table('channels_config')->where('key', 'DHL_EC_EXP_PLUS')->update(['is_dhl' => true]);
        DB::table('channels_config')->where('key', 'DHL_EC_MAX')->update(['is_dhl' => true]);
        DB::table('channels_config')->where('key', 'DHL_PACKET_INT_PKY')->update(['is_dhl' => true]);
        DB::table('channels_config')->where('key', 'DHL_PARCEL_INT_DIRECT_PLT')->update(['is_dhl' => true]);
        DB::table('channels_config')->where('key', 'DHL_PARCEL_INT_STANDARD_PLY')->update(['is_dhl' => true]);
        // 3.2 添加所有渠道的 enabled_parameters.is_dhl
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"is_dhl\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('is_dhl'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 4.1 初始化 is_auto_get_label
        // FedEx_GRD => true
        // FedEx_GRD_LARGE => true
        // UPS_GRD => true
        DB::table('channels_config')->where('key', 'FedEx_GRD')->update(['is_auto_get_label' => true]);
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update(['is_auto_get_label' => true]);
        DB::table('channels_config')->where('key', 'UPS_GRD')->update(['is_auto_get_label' => true]);
        // 4.2 添加所有渠道的 enabled_parameters.is_auto_get_label
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"is_auto_get_label\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('is_auto_get_label'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 5.1 初始化 is_resize_when_get_label_image
        // FedEx_GRD => true
        // FedEx_GRD_LARGE => true
        DB::table('channels_config')->where('key', 'FedEx_GRD')->update(['is_resize_when_get_label_image' => true]);
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update(['is_resize_when_get_label_image' => true]);
        // 5.2 添加所有渠道的 enabled_parameters.is_resize_when_get_label_image
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"is_resize_when_get_label_image\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('is_resize_when_get_label_image'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 6.1 初始化 tracking_query_company
        // DHL_EC_EXP => 'dhl'
        // DHL_EC_MAX => 'dhl'
        // DHL_PACKET_INT_PKY => 'dhl'
        // DHL_PARCEL_INT_DIRECT_PLT => 'dhl'
        // DHL_PARCEL_INT_STANDARD_PLY => 'dhl'
        // USPS_PM => 'shippingapis'
        // ZIPTO_EXP => 'osm'
        // ZIPTO_EXP_PLUS => 'osm'
        // ZIPTO_LTWT => 'shippingapis'
        // ZIPTO_PS => 'shippingapis'
        DB::table('channels_config')->where('key', 'DHL_EC_EXP')->update(['tracking_query_company' => 'dhl']);
        DB::table('channels_config')->where('key', 'DHL_EC_MAX')->update(['tracking_query_company' => 'dhl']);
        DB::table('channels_config')->where('key', 'DHL_PACKET_INT_PKY')->update(['tracking_query_company' => 'dhl']);
        DB::table('channels_config')->where('key', 'DHL_PARCEL_INT_DIRECT_PLT')->update(['tracking_query_company' => 'dhl']);
        DB::table('channels_config')->where('key', 'DHL_PARCEL_INT_STANDARD_PLY')->update(['tracking_query_company' => 'dhl']);
        DB::table('channels_config')->where('key', 'USPS_PM')->update(['tracking_query_company' => 'shippingapis']);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP')->update(['tracking_query_company' => 'osm']);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP_PLUS')->update(['tracking_query_company' => 'osm']);
        DB::table('channels_config')->where('key', 'ZIPTO_LTWT')->update(['tracking_query_company' => 'shippingapis']);
        DB::table('channels_config')->where('key', 'ZIPTO_PS')->update(['tracking_query_company' => 'shippingapis']);
        // 6.2 添加所有渠道的 enabled_parameters.tracking_query_company
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"tracking_query_company\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('tracking_query_company'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 7.1 初始化 is_set_bill_third_party_in_api
        // UPS_GRD => true
        DB::table('channels_config')->where('key', 'UPS_GRD')->update(['is_set_bill_third_party_in_api' => true]);
        // 7.2 添加所有渠道的 enabled_parameters.is_set_bill_third_party_in_api
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"is_set_bill_third_party_in_api\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('is_set_bill_third_party_in_api'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 8.1 初始化 is_support_return_order
        // PAC_SS => true
        // UPS_GRD => true
        DB::table('channels_config')->where('key', 'PAC_SS')->update(['is_support_return_order' => true]);
        DB::table('channels_config')->where('key', 'UPS_GRD')->update(['is_support_return_order' => true]);
        // 8.2 添加所有渠道的 enabled_parameters.is_support_return_order
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"is_support_return_order\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('is_support_return_order'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 9.1 初始化 is_user_defined
        // PAC_SS => true
        DB::table('channels_config')->where('key', 'PAC_SS')->update(['is_user_defined' => true]);
        // 9.2 添加所有渠道的 enabled_parameters.is_user_defined
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"is_user_defined\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('is_user_defined'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 10.1 初始化 can_edit_order_manually
        // PAC_SS => true
        // ZIPTO_HD_LTL => true
        DB::table('channels_config')->where('key', 'PAC_SS')->update(['can_edit_order_manually' => true]);
        DB::table('channels_config')->where('key', 'ZIPTO_HD_LTL')->update(['can_edit_order_manually' => true]);
        // 10.2 添加所有渠道的 enabled_parameters.can_edit_order_manually
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"can_edit_order_manually\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('can_edit_order_manually'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 11.1 初始化 can_sort_with_other_channel
        // PAC_SS => false
        // ZIPTO_HD_LTL => false
        DB::table('channels_config')->where('key', 'PAC_SS')->update(['can_sort_with_other_channel' => false]);
        DB::table('channels_config')->where('key', 'ZIPTO_HD_LTL')->update(['can_sort_with_other_channel' => false]);
        // 11.2 添加所有渠道的 enabled_parameters.can_sort_with_other_channel
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"can_sort_with_other_channel\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('can_sort_with_other_channel'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 12.1 初始化 is_osm_channel
        // ZIPTO_EXP => true
        // ZIPTO_EXP_PLUS => true
        DB::table('channels_config')->where('key', 'ZIPTO_EXP')->update(['is_osm_channel' => true]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP_PLUS')->update(['is_osm_channel' => true]);
        // 12.2 添加所有渠道的 enabled_parameters.is_osm_channel
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"is_osm_channel\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('is_osm_channel'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 13.1 初始化 need_compliance
        // ZIPTO_EXP => true
        // ZIPTO_EXP_PLUS => true
        DB::table('channels_config')->where('key', 'ZIPTO_EXP')->update(['need_compliance' => true]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP_PLUS')->update(['need_compliance' => true]);
        // 13.2 添加所有渠道的 enabled_parameters.need_compliance
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"need_compliance\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('need_compliance'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('channels_config', function (Blueprint $table) {
            $table->dropColumn('residential_extra_price');
            $table->dropColumn('can_transform_package');
            $table->dropColumn('is_dhl');
            $table->dropColumn('is_auto_get_label');
            $table->dropColumn('is_resize_when_get_label_image');
            $table->dropColumn('tracking_query_company');
            $table->dropColumn('is_set_bill_third_party_in_api');
            $table->dropColumn('is_support_return_order');
            $table->dropColumn('is_user_defined');
            $table->dropColumn('can_edit_order_manually');
            $table->dropColumn('can_sort_with_other_channel');
            $table->dropColumn('is_osm_channel');
            $table->dropColumn('need_compliance');
        });
    }
}
