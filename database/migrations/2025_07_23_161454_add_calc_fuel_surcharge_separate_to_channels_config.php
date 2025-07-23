<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCalcFuelSurchargeSeparateToChannelsConfig extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('channels_config', function (Blueprint $table) {
            $table->boolean('calc_fuel_surcharge_separate')->default(false)->comment('是否单独计算燃油附加费');
            $table->boolean('can_cancel_confirm')->default(true)->comment('是否可以退回草稿');
            $table->boolean('international_channel')->default(false)->comment('是否是国际渠道');
            $table->boolean('domestic_channel')->default(false)->comment('是否是国内渠道');
            $table->boolean('use_price_unit')->default(false)->comment('是否价格表每个区间的价格都是单价，需要乘以克数');
            $table->string('remote_extra_price_type')->nullable()->comment('偏远地区附加费类型，默认为null');
            $table->string('remote_zone_table')->default('default')->comment('偏远地区表名，默认为default');
            $table->string('remote_filter_method')->default('single')->comment('偏远分区筛选条件，默认为single');
            $table->string('volume_equation')->default('L*W*H')->comment('体积计算公式，默认为 L*W*H');
            $table->string('volume_limit')->nullable()->comment('体积限制，默认为 null');
            $table->json('label_image_params')->nullable()->comment('标签图片参数');
            $table->json('label_watermark_params')->nullable()->comment('标签水印参数');
        });
        // 1.1 初始化 calc_fuel_surcharge_separate 字段
        // ZIPTO_HD_LTL => true
        Db::table('channels_config')->where('key', 'ZIPTO_HD_LTL')->update(['calc_fuel_surcharge_separate' => true]);
        // 1.2 添加所有渠道的 enabled_parameters.calc_fuel_surcharge_separate
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"calc_fuel_surcharge_separate\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('calc_fuel_surcharge_separate'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 2.1 初始化 can_cancel_confirm 字段
        // US_USPS => false
        // USPS_PM => false
        // USPS_PM_FR_LB => false
        DB::table('channels_config')->where('key', 'US_USPS')->update(['can_cancel_confirm' => false]);
        DB::table('channels_config')->where('key', 'USPS_PM')->update(['can_cancel_confirm' => false]);
        DB::table('channels_config')->where('key', 'USPS_PM_FR_LB')->update(['can_cancel_confirm' => false]);
        // 2.2 添加所有渠道的 enabled_parameters.can_cancel_confirm
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"can_cancel_confirm\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('can_cancel_confirm'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 3.1 初始化 international_channel 字段
        // DHL_PACKET_INT_PKY => true
        // DHL_PARCEL_INT_DIRECT_PLT => true
        // DHL_PARCEL_INT_STANDARD_PLY => true
        // E-PAQ-PLUS => true
        // E-PAQ-SELECT => true
        // E-PAQ-STANDARD => true
        // PAC_SS => true
        DB::table('channels_config')->where('key', 'DHL_PACKET_INT_PKY')->update(['international_channel' => true]);
        DB::table('channels_config')->where('key', 'DHL_PARCEL_INT_DIRECT_PLT')->update(['international_channel' => true]);
        DB::table('channels_config')->where('key', 'DHL_PARCEL_INT_STANDARD_PLY')->update(['international_channel' => true]);
        DB::table('channels_config')->where('key', 'E-PAQ-PLUS')->update(['international_channel' => true]);
        DB::table('channels_config')->where('key', 'E-PAQ-SELECT')->update(['international_channel' => true]);
        DB::table('channels_config')->where('key', 'E-PAQ-STANDARD')->update(['international_channel' => true]);
        DB::table('channels_config')->where('key', 'PAC_SS')->update(['international_channel' => true]);
        // 3.2 添加所有渠道的 enabled_parameters.international_channel
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"international_channel\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('international_channel'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 4.1 初始化 domestic_channel 字段
        // PAC_SS => true
        // POST_CAD => true
        // UNIUNI => true
        DB::table('channels_config')->where('key', 'PAC_SS')->update(['domestic_channel' => true]);
        DB::table('channels_config')->where('key', 'POST_CAD')->update(['domestic_channel' => true]);
        DB::table('channels_config')->where('key', 'UNIUNI')->update(['domestic_channel' => true]);
        // 4.2 添加所有渠道的 enabled_parameters.domestic_channel
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"domestic_channel\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('domestic_channel'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 5.1 初始化 use_price_unit 字段
        // ZIPTO_HD_LTL => true
        DB::table('channels_config')->where('key', 'ZIPTO_HD_LTL')->update(['use_price_unit' => true]);
        // 5.2 添加所有渠道的 enabled_parameters.use_price_unit
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"use_price_unit\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('use_price_unit'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );

        // 6.1 初始化 remote_extra_price_type 字段
        // ZIPTO_HD_LTL => 'by_weight'
        DB::table('channels_config')->where('key', 'ZIPTO_HD_LTL')->update(['remote_extra_price_type' => 'by_weight']);
        // 6.2 添加所有渠道的 enabled_parameters.remote_extra_price_type
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"remote_extra_price_type\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('remote_extra_price_type'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 7.1 初始化 remote_zone_table 字段
        // UPS_CAD_GRD => 'ups_cad_ground'
        DB::table('channels_config')->where('key', 'UPS_CAD_GRD')->update(['remote_zone_table' => 'ups_cad_ground']);
        // 7.2 添加所有渠道的 enabled_parameters.remote_zone_table
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"remote_zone_table\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('remote_zone_table'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 8.1 初始化 remote_filter_method 字段
        // UPS_CAD_GRD => interval
        DB::table('channels_config')->where('key', 'UPS_CAD_GRD')->update(['remote_filter_method' => 'interval']);
        // 8.2 添加所有渠道的 enabled_parameters.remote_filter_method
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"remote_filter_method\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('remote_filter_method'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );

        // 9.2 添加所有渠道的 enabled_parameters.volume_equation
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"volume_equation\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('volume_equation'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 10.1 初始化 volume_limit 字段
        // DHL_EC_EXP <55000
        // DHL_EC_EXP_PLUS <55000
        // DHL_EC_MAX <55000
        // UNIUNI <27000
        // ZIPTO_EXP <55000
        // ZIPTO_EXP_PLUS <55000
        DB::table('channels_config')->where('key', 'DHL_EC_EXP')->update(['volume_limit' => '<55000']);
        DB::table('channels_config')->where('key', 'DHL_EC_EXP_PLUS')->update(['volume_limit' => '<55000']);
        DB::table('channels_config')->where('key', 'DHL_EC_MAX')->update(['volume_limit' => '<55000']);
        DB::table('channels_config')->where('key', 'UNIUNI')->update(['volume_limit' => '<27000']);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP')->update(['volume_limit' => '<55000']);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP_PLUS')->update(['volume_limit' => '<55000']);
        // 10.2 添加所有渠道的 enabled_parameters.volume_limit
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"volume_limit\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('volume_limit'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 11.1 初始化 label_image_params 字段
        // UPS_2_DAY_AIR => ['rotate' => '90']
        // UPS_CAD_GRD => ['rotate' => '90']
        // UPS_GRD => ['rotate' => '90']
        // UPS_Mail_Innovations_Return => ['rotate' => '90']
        DB::table('channels_config')->where('key', 'UPS_2_DAY_AIR')->update(['label_image_params' => json_encode(['rotate' => '90'])]);
        DB::table('channels_config')->where('key', 'UPS_CAD_GRD')->update(['label_image_params' => json_encode(['rotate' => '90'])]);
        DB::table('channels_config')->where('key', 'UPS_GRD')->update(['label_image_params' => json_encode(['rotate' => '90'])]);
        DB::table('channels_config')->where('key', 'UPS_Mail_Innovations_Return')->update(['label_image_params' => json_encode(['rotate' => '90'])]);
        // 11.2 添加所有渠道的 enabled_parameters.label_image_params
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"label_image_params\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('label_image_params'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );


        // 12.1 初始化 label_watermark_params 字段
        // DHL_EC_EXP => ['g' => 'ne', 'x' => '-5', 'y' => '120']
        // DHL_EC_EXP_PLUS => ['g' => 'ne', 'x' => '-5', 'y' => '120']
        // DHL_EC_MAX => ['g' => 'ne', 'x' => '-5', 'y' => '120']
        // DHL_PACKET_INT_PKY => ['g' => 'ne', 'x' => '-5', 'y' => '200']
        // E-PAQ-PLUS => ['fontsize' => 700, 'g' => 'ne', 'x' => '-5', 'y' => '260']
        // E-PAQ-SELECT => ['fontsize' => 700, 'g' => 'ne', 'x' => '-5', 'y' => '260']
        // E-PAQ-STANDARD => ['fontsize' => 700, 'g' => 'ne', 'x' => '-5', 'y' => '260']
        // FedEx_GRD => ['g' => 'sw', 'x' => '5', 'y' => '190']
        // FedEx_GRD_LARGE => ['g' => 'sw', 'x' => '5', 'y' => '190']
        // PAC_SS => ['g' => 'sw']
        // POST_CAD => ['g' => 'sw', 'x' => '5', 'y' => '165']
        // UNIUNI => ['g' => 'sw','x' => '5','y' => '25']
        // UPS_2_DAY_AIR => ['g' => 'sw', 'x' => '5', 'y' => '25']
        // UPS_CAD_GRD => ['g' => 'sw', 'x' => '5', 'y' => '25']
        // UPS_GRD => ['g' => 'sw', 'x' => '5', 'y' => '25']
        // UPS_Mail_Innovations_Return => ['g' => 'sw', 'x' => '5', 'y' => '25']
        // USPS_FC_PACKAGE => ['g' => 'ne', 'x' => '-5', 'y' => '140']
        // USPS_PM => ['g' => 'ne', 'x' => '-5', 'y' => '140']
        // USPS_PM_FR_LB => ['g' => 'ne', 'x' => '-5', 'y' => '140']
        // ZIPTO_EXP => ['g' => 'ne', 'x' => '-5', 'y' => '130']
        // ZIPTO_EXP_PLUS => ['g' => 'ne', 'x' => '-5', 'y' => '130']
        // ZIPTO_EXP_PLUS_SP => ['g' => 'ne', 'x' => '-5', 'y' => '130']
        // ZIPTO_LTWT => ['g' => 'ne','x' => '-5','y' => '170']
        // ZIPTO_PS => ['g' => 'ne', 'x' => '-5', 'y' => '170']
        // ZIPTO_USPS => ['g' => 'ne', 'x' => '-5', 'y' => '130']
        DB::table('channels_config')->where('key', 'DHL_EC_EXP')->update(['label_watermark_params' => json_encode(['g' => 'ne', 'x' => '-5', 'y' => '120'])]);
        DB::table('channels_config')->where('key', 'DHL_EC_EXP_PLUS')->update(['label_watermark_params' => json_encode(['g' => 'ne', 'x' => '-5', 'y' => '120'])]);
        DB::table('channels_config')->where('key', 'DHL_EC_MAX')->update(['label_watermark_params' => json_encode(['g' => 'ne', 'x' => '-5', 'y' => '120'])]);
        DB::table('channels_config')->where('key', 'DHL_PACKET_INT_PKY')->update(['label_watermark_params' => json_encode(['g' => 'ne', 'x' => '-5', 'y' => '200'])]);
        DB::table('channels_config')->where('key', 'E-PAQ-PLUS')->update(['label_watermark_params' => json_encode(['fontsize' => 700, 'g' => 'ne', 'x' => '-5', 'y' => '260'])]);
        DB::table('channels_config')->where('key', 'E-PAQ-SELECT')->update(['label_watermark_params' => json_encode(['fontsize' => 700, 'g' => 'ne', 'x' => '-5', 'y' => '260'])]);
        DB::table('channels_config')->where('key', 'E-PAQ-STANDARD')->update(['label_watermark_params' => json_encode(['fontsize' => 700, 'g' => 'ne', 'x' => '-5', 'y' => '260'])]);
        DB::table('channels_config')->where('key', 'FedEx_GRD')->update(['label_watermark_params' => json_encode(['g' => 'sw', 'x' => '5', 'y' => '190'])]);
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update(['label_watermark_params' => json_encode(['g' => 'sw', 'x' => '5', 'y' => '190'])]);
        DB::table('channels_config')->where('key', 'PAC_SS')->update(['label_watermark_params' => json_encode(['g' => 'sw'])]);
        DB::table('channels_config')->where('key', 'POST_CAD')->update(['label_watermark_params' => json_encode(['g' => 'sw', 'x' => '5', 'y' => '165'])]);
        DB::table('channels_config')->where('key', 'UNIUNI')->update(['label_watermark_params' => json_encode(['g' => 'sw', 'x' => '5', 'y' => '25'])]);
        DB::table('channels_config')->where('key', 'UPS_2_DAY_AIR')->update(['label_watermark_params' => json_encode(['g' => 'sw', 'x' => '5', 'y' => '25'])]);
        DB::table('channels_config')->where('key', 'UPS_CAD_GRD')->update(['label_watermark_params' => json_encode(['g' => 'sw', 'x' => '5', 'y' => '25'])]);
        DB::table('channels_config')->where('key', 'UPS_GRD')->update(['label_watermark_params' => json_encode(['g' => 'sw', 'x' => '5', 'y' => '25'])]);
        DB::table('channels_config')->where('key', 'UPS_Mail_Innovations_Return')->update(['label_watermark_params' => json_encode(['g' => 'sw', 'x' => '5', 'y' => '25'])]);
        DB::table('channels_config')->where('key', 'USPS_FC_PACKAGE')->update(['label_watermark_params' => json_encode(['g' => 'ne', 'x' => '-5', 'y' => '140'])]);
        DB::table('channels_config')->where('key', 'USPS_PM')->update(['label_watermark_params' => json_encode(['g' => 'ne', 'x' => '-5', 'y' => '140'])]);
        DB::table('channels_config')->where('key', 'USPS_PM_FR_LB')->update(['label_watermark_params' => json_encode(['g' => 'ne', 'x' => '-5', 'y' => '140'])]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP')->update(['label_watermark_params' => json_encode(['g' => 'ne', 'x' => '-5', 'y' => '130'])]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP_PLUS')->update(['label_watermark_params' => json_encode(['g' => 'ne', 'x' => '-5', 'y' => '130'])]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP_PLUS_SP')->update(['label_watermark_params' => json_encode(['g' => 'ne', 'x' => '-5', 'y' => '130'])]);
        DB::table('channels_config')->where('key', 'ZIPTO_LTWT')->update(['label_watermark_params' => json_encode(['g' => 'ne', 'x' => '-5', 'y' => '170'])]);
        DB::table('channels_config')->where('key', 'ZIPTO_PS')->update(['label_watermark_params' => json_encode(['g' => 'ne', 'x' => '-5', 'y' => '170'])]);
        DB::table('channels_config')->where('key', 'ZIPTO_USPS')->update(['label_watermark_params' => json_encode(['g' => 'ne', 'x' => '-5', 'y' => '130'])]);
        // 12.2 添加所有渠道的 enabled_parameters.label_watermark_params
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"label_watermark_params\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('label_watermark_params'))::json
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
            $table->dropColumn('calc_fuel_surcharge_separate');
            $table->dropColumn('can_cancel_confirm');
            $table->dropColumn('international_channel');
            $table->dropColumn('domestic_channel');
            $table->dropColumn('use_price_unit');
            $table->dropColumn('remote_extra_price_type');
            $table->dropColumn('remote_zone_table');
            $table->dropColumn('remote_filter_method');
            $table->dropColumn('volume_equation');
            $table->dropColumn('volume_limit');
            $table->dropColumn('label_image_params');
            $table->dropColumn('label_watermark_params');
        });
    }
}
