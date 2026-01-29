<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// @codingStandardsIgnoreStart
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('channels_remote_area_table') && !Schema::hasTable('channels_block_area')) {
            Schema::rename('channels_remote_area_table', 'channels_block_area');
        }

        if (Schema::hasTable('channels_block_area') && Schema::hasColumn('channels_block_area', 'remote_area') && !Schema::hasColumn('channels_block_area', 'block_area')) {
            Schema::table('channels_block_area', function (Blueprint $table) {
                $table->renameColumn('remote_area', 'block_area');
            });
        }

        Schema::table('channels_config', function (Blueprint $table) {
            if (Schema::hasColumn('channels_config', 'use_remote_zone') && !Schema::hasColumn('channels_config', 'has_block_area')) {
                $table->renameColumn('use_remote_zone', 'has_block_area');
            }
            if (Schema::hasColumn('channels_config', 'remote_zone_table') && !Schema::hasColumn('channels_config', 'block_area_table')) {
                $table->renameColumn('remote_zone_table', 'block_area_table');
            }
        });

        // 更新 enabled_parameters 字段里的相关标识
        DB::statement("
            UPDATE channels_config
            SET enabled_parameters = (
                SELECT COALESCE(
                    jsonb_agg(
                        CASE
                            WHEN value = 'use_remote_zone' THEN 'has_block_area'
                            WHEN value = 'remote_zone_table' THEN 'block_area_table'
                            ELSE value
                        END
                    ),
                    '[]'::jsonb
                )
                FROM jsonb_array_elements_text(enabled_parameters::jsonb) AS value
            )
            WHERE enabled_parameters IS NOT NULL
        ");
    }

    public function down(): void
    {
        Schema::table('channels_config', function (Blueprint $table) {
            if (Schema::hasColumn('channels_config', 'has_block_area') && !Schema::hasColumn('channels_config', 'use_remote_zone')) {
                $table->renameColumn('has_block_area', 'use_remote_zone');
            }
            if (Schema::hasColumn('channels_config', 'block_area_table') && !Schema::hasColumn('channels_config', 'remote_zone_table')) {
                $table->renameColumn('block_area_table', 'remote_zone_table');
            }
        });

        if (Schema::hasTable('channels_block_area') && Schema::hasColumn('channels_block_area', 'block_area') && !Schema::hasColumn('channels_block_area', 'remote_area')) {
            Schema::table('channels_block_area', function (Blueprint $table) {
                $table->renameColumn('block_area', 'remote_area');
            });
        }

        if (!Schema::hasTable('channels_remote_area_table') && Schema::hasTable('channels_block_area')) {
            Schema::rename('channels_block_area', 'channels_remote_area_table');
        }

        DB::statement("
            UPDATE channels_config
            SET enabled_parameters = (
                SELECT COALESCE(
                    jsonb_agg(
                        CASE
                            WHEN value = 'has_block_area' THEN 'use_remote_zone'
                            WHEN value = 'block_area_table' THEN 'remote_zone_table'
                            ELSE value
                        END
                    ),
                    '[]'::jsonb
                )
                FROM jsonb_array_elements_text(enabled_parameters::jsonb) AS value
            )
            WHERE enabled_parameters IS NOT NULL
        ");
    }
};
// @codingStandardsIgnoreEnd
