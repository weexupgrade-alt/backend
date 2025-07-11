<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// @codingStandardsIgnoreStart
class ChannelsConfigEnabledParametersSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // 判断是否有这个字段
        if (!DB::getSchemaBuilder()->hasColumn('channels_config', 'enabled_parameters')) {
            // 提示请先 执行迁移
            echo "！！！请先执行迁移：php artisan migrate --path=2025_05_15_171535_add_enabled_parameters_to_channels_config_table.php\n";
            return;
        }
        $channels = config('shipping.channel_config.channels');
        foreach ($channels as $key => $channel) {
            // 判断是否存在 enabled_parameters 字段
            if (DB::getSchemaBuilder()->hasColumn('channels_config', 'enabled_parameters')) {
                DB::table('channels_config')->where('key', $key)->update(
                    ['enabled_parameters' => json_encode($channel['enabled_parameters'] ?? [])]
                );
            } else {
                DB::table('channels_config')->where('key', $key)->update(
                    ['enabled_parameters' => []]
                );
            }
        }
    }
}
// @codingStandardsIgnoreEnd
