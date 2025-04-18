<?php

namespace App\Console\Commands\Ones;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ConvertLangToJson extends Command
{
    protected $signature = 'ones:convert-lang-to-json {locale}';

    protected $description = '转换 PHP 语言文件为 JSON 格式';

    public function handle()
    {
        $locale = $this->argument('locale') ?: '*';
        $langPath = resource_path('lang');

        if ($locale === '*') {
            $locales = array_map('basename', glob("$langPath/*", GLOB_ONLYDIR));
        } else {
            $locales = [$locale];
        }

        foreach ($locales as $locale) {
            $this->processLocale($locale, $langPath);
        }

        $this->info('转换完成');
    }

    protected function processLocale($locale, $langPath)
    {
        $localePath = "$langPath/$locale";
        $phpFiles = glob("$localePath/*.php");
        $jsonFile = "$langPath/$locale.json";

        // 读取现有JSON内容
        $existingData = [];
        if (File::exists($jsonFile)) {
            $existingData = json_decode(File::get($jsonFile), true) ?: [];
            $this->info("已找到 {$locale}.json 有 " . count($existingData) . " 个条目");
        }

        if (empty($phpFiles)) {
            $this->warn("没有任何文件");
            return;
        }

        $newTranslations = [];

        foreach ($phpFiles as $file) {
            $prefix = basename($file, '.php');
            $translations = require_once($file);
            $this->flattenArray($translations, $prefix, $newTranslations);
        }

        // 合并策略：保留现有JSON数据，只添加PHP文件中新增的key
        $mergedData = $existingData;
        foreach ($newTranslations as $key => $value) {
            if (!array_key_exists($key, $mergedData) || $this->option('force')) {
                $mergedData[$key] = $value;
            }
        }

        File::put($jsonFile, json_encode($mergedData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->info("已更新 {$locale}.json (条目总数: " . count($mergedData) . ")");
    }

    protected function flattenArray(array $array, string $prefix, array &$result)
    {
        foreach ($array as $key => $value) {
            $newKey = "$prefix.$key";
            if (is_array($value)) {
                $this->flattenArray($value, $newKey, $result);
            } else {
                $result[$newKey] = $value;
            }
        }
    }
}
