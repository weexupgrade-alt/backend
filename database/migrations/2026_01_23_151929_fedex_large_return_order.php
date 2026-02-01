<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class FedexLargeReturnOrder extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //update channels_config set return_channel=true where key='FedEx_GRD_LARGE';
        //update channels_config set outbound_channel=true where key='FedEx_GRD_LARGE';
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update([
            'return_channel' => true,
            'outbound_channel' => true
        ]);
        //enabled_parameters 加入 return_channel / outbound_channel
        DB::statement("
            UPDATE channels_config
            SET enabled_parameters =
                (enabled_parameters::jsonb ||
                 '[\"return_channel\",\"outbound_channel\"]'::jsonb
                )::json
            WHERE key = 'FedEx_GRD_LARGE';
        ");

        //api_params Service下加入 ReturnLabelType:RETURN_ORDER
        DB::statement("
            UPDATE channels_config
            SET api_params = jsonb_set(
                api_params,
                '{Service}',
                api_params->'Service' || '{\"ReturnLabelType\":\"RETURN_ORDER\"}'::jsonb,
                true
            )
            WHERE key = 'FedEx_GRD_LARGE';
        ");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //update channels_config set return_channel=false where key='FedEx_GRD_LARGE';
        //update channels_config set outbound_channel=false where key='FedEx_GRD_LARGE';
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update([
            'return_channel' => false,
            'outbound_channel' => false
        ]);

        //回滚 enabled_parameters
        DB::statement("
            UPDATE channels_config
            SET enabled_parameters =
                (
                  SELECT jsonb_agg(e)
                  FROM jsonb_array_elements_text(enabled_parameters::jsonb) AS t(e)
                  WHERE e NOT IN ('return_channel', 'outbound_channel')
                )::json
            WHERE key = 'FedEx_GRD_LARGE';
        ");

        //回滚 api_params
        DB::statement("
            UPDATE channels_config
            SET api_params = api_params #- '{Service,ReturnLabelType}'
            WHERE key = 'FedEx_GRD_LARGE';
        ");


    }
}
