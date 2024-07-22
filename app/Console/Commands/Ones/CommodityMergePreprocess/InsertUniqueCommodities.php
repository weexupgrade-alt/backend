<?php

namespace App\Console\Commands\Ones\CommodityMergePreprocess;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class InsertUniqueCommodities extends Command
{
    use ConfirmableTrait;

    protected $signature = 'ones:commodityMergePreprocess:insert-unique-commodities';
    protected $description = '将 SKU 不重复的商品插入「唯一产品」表和「产品合并计划表」';

    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        DB::transaction(function () {
            // Step 1: Insert unique commodities and commodity plans
            DB::statement(<<<EOF
                WITH sku_counts AS (
                    SELECT
                        id,
                        "SKU",
                        "barCode",
                        "declareEnglishName",
                        "declareChineseName",
                        description,
                        "declareValue",
                        weight,
                        length,
                        width,
                        height,
                        "platformSKU",
                        "platformSKUs",
                        "hsCode",
                        provenance,
                        "hasBattery",
                        state,
                        image,
                        url,
                        category_id,
                        sorting_count,
                        deprecated_storage_count,
                        user_id,
                        lower_than,
                        return_scan,
                        shopify_id,
                        merged_at,
                        merged_commodity_id,
                        created_at,
                        updated_at,
                        deleted_at,
                        COUNT(*) OVER (PARTITION BY user_id, "SKU") AS sku_count
                    FROM
                        public.v2_commodities
                    WHERE
                        deleted_at IS NULL
                ),
                inserted_commodities AS (
                    INSERT INTO public.unique_commodities (
                        id,
                        "SKU",
                        "barCode",
                        "declareEnglishName",
                        "declareChineseName",
                        description,
                        "declareValue",
                        weight,
                        length,
                        width,
                        height,
                        "platformSKU",
                        "platformSKUs",
                        "hsCode",
                        provenance,
                        "hasBattery",
                        state,
                        image,
                        url,
                        category_id,
                        sorting_count,
                        deprecated_storage_count,
                        user_id,
                        lower_than,
                        return_scan,
                        shopify_id,
                        merged_at,
                        merged_commodity_id,
                        created_at,
                        updated_at,
                        deleted_at
                    )
                    SELECT
                        id,
                        "SKU",
                        "barCode",
                        "declareEnglishName",
                        "declareChineseName",
                        description,
                        "declareValue",
                        weight,
                        length,
                        width,
                        height,
                        "platformSKU",
                        "platformSKUs",
                        "hsCode",
                        provenance,
                        "hasBattery",
                        state,
                        image,
                        url,
                        category_id,
                        sorting_count,
                        deprecated_storage_count,
                        user_id,
                        lower_than,
                        return_scan,
                        shopify_id,
                        merged_at,
                        merged_commodity_id,
                        created_at,
                        updated_at,
                        deleted_at
                    FROM sku_counts
                    WHERE sku_count = 1
                    RETURNING id, user_id
                )
                INSERT INTO public.commodity_plans (
                    plan_type,
                    user_id,
                    from_commodity_id,
                    to_commodity_id,
                    state,
                    created_at,
                    updated_at
                )
                SELECT
                    'preserve' AS plan_type,
                    ic.user_id,
                    ic.id AS from_commodity_id,
                    ic.id AS to_commodity_id,
                    'processed' AS state,
                    now() AS created_at,
                    now() AS updated_at
                FROM inserted_commodities ic;
            EOF);

            $this->handelMsg('Unique commodities and corresponding plans have been inserted successfully.');
        });

        // Step 2: Check for duplicates in unique_commodities
        $duplicates = DB::select(<<<EOF
            SELECT user_id, "SKU", COUNT(*) AS sku_count
            FROM public.unique_commodities
            GROUP BY user_id, "SKU"
            HAVING COUNT(*) > 1;
        EOF);

        if (empty($duplicates)) {
            $this->handelMsg('No duplicate records found in unique_commodities.');
        } else {
            $this->handelMsg('Duplicate records found in unique_commodities:', 'error');
            foreach ($duplicates as $duplicate) {
                $this->handelMsg("User ID: {$duplicate->user_id}, SKU: {$duplicate->SKU}, Count: {$duplicate->sku_count}");
            }
        }
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('commodity-merge-pre-process-insert-unique-commodities', $msg);
    }
}
