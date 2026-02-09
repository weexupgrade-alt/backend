<?php

namespace App\Services\ExcelWriter;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStartRow;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

// @codingStandardsIgnoreStart
class UploadFileCompleteStockTakeImport implements ToCollection, WithStartRow, WithMultipleSheets
{
    public string|null $entryId = null;
    public array $parsedData = [];

    // 头程类型
    public string $inboundType = '';
    // 是否卡车
    public mixed $isTruck = false;
    // 卡板数
    public mixed $arrivedTruckCount = 0;
    // 整柜装载类型 load_type
    public mixed $loadType = null;
    // 货柜规格
    public mixed $containerStandard = null;
    // 是否有当场卸柜费
    public mixed $hasLiveUnloadingCharge = false;

    public function startRow(): int
    {
        return 1; // 读取整个工作表（包括第一行）
    }

    public function sheets(): array
    {
        return [
            0 => $this // 只处理第一个sheet
        ];
    }

    public static function inboundTypes()
    {
        return [
            '快递' => InboundOrder::TYPE_EXPRESS,
            '散卡' => InboundOrder::TYPE_PARTLY,
            '整柜' => InboundOrder::TYPE_FULL,
        ];
    }

    public static function loadTypes()
    {
        return [
            '落地柜/地板散装' => InboundOrder::LOAD_TYPE_FLOOR,
            '打板柜/托盘整装' => InboundOrder::LOAD_TYPE_PALLET,
        ];
    }

    public static function containerStandardList()
    {
        return [
            '20GP' => '20GP',
            '40GP' => '40GP',
            '40HQ' => '40HQ',
            '45HQ' => '45HQ',
        ];
    }

    /**
     * @psalm-suppress all
     * @throws LogicException
     */
    public function collection(Collection $rows)
    {
        if ($rows->count() < 7) {
            throw new LogicException(
                Helper::trans('excel.upload_file_complete_stock_take_error_column_headers')
            );
        }
        // 1. 获取头程单号 (E1)
        $this->entryId = $rows->first()->get(4);

        // 获取头程类型，
        $inboundType = $rows[1][2];
        if (!in_array($inboundType, array_keys(self::inboundTypes()))) {
            throw new LogicException(
                Helper::trans('excel.upload_file_complete_stock_take_error_inbound_type')
            );
        }
        $this->inboundType = self::inboundTypes()[$inboundType];

        // 获取是否卡车，是否卡车主要查看卡板数是否进行了填写
        $this->arrivedTruckCount = $rows[2][2] ?? 0;
        if ($this->arrivedTruckCount > 0) {
            $this->isTruck = true;
        }

        // 获取整柜装载类型
        $loadType = $rows[2][5];
        if (!isset($loadType) || $loadType == '无') {
            $this->loadType = null;
        } else {
            if (!in_array($loadType, array_keys(self::loadTypes()))) {
                throw new LogicException(
                    Helper::trans('excel.upload_file_complete_stock_take_error_load_type')
                );
            }
            $this->loadType = self::loadTypes()[$loadType];
        }

        // 获取货柜规格
        $containerStandard = $rows[3][2];
        if (!isset($containerStandard) || $containerStandard == '无') {
            $this->containerStandard = null;
        } else {
            if (!in_array($containerStandard, array_keys(self::containerStandardList()))) {
                throw new LogicException(
                    Helper::trans('excel.upload_file_complete_stock_take_error_container_standard')
                );
            }
            $this->containerStandard = self::containerStandardList()[$containerStandard];
        }

        // 获取是否有当场卸柜费
        $hasLiveUnloadingCharge = $rows[3][2];
        if (!isset($hasLiveUnloadingCharge) || $hasLiveUnloadingCharge == '否') {
            $this->hasLiveUnloadingCharge = false;
        } else {
            $this->hasLiveUnloadingCharge = true;
        }


        // 拿取第二列验证下表头数据
        $columnHeaders = $rows[5];
        if (
            $columnHeaders[1] != 'SKU' ||
            $columnHeaders[2] != '实到数量' ||
            $columnHeaders[3] != '应到数量' ||
            $columnHeaders[4] != '尺寸cm' ||
            $columnHeaders[5] != '重量g'
        ) {
            throw new LogicException(
                Helper::trans('excel.upload_file_complete_stock_take_error_column_headers')
            );
        }

        // 2. 从第7行开始处理数据
        foreach ($rows->slice(6) as $row) { // 跳过前两行（索引0和1）
            // 跳过空行（SKU为空）
            if (empty($row[1])) {
                continue;
            }

            // 处理尺寸字段
            $dimensionParts = explode('*', $row[4] ?? '');
            $length = $dimensionParts[0] ?? 0;
            $width = $dimensionParts[1] ?? 0;
            $height = $dimensionParts[2] ?? 0;

            // 添加到结果集
            $this->parsedData[] = [
                'sku'               => $row[1] ?? '',
                'count'     => intval($row[2] ?? 0),
                'length'            => floatval($length),
                'width'             => floatval($width),
                'height'            => floatval($height),
                'weight'            => floatval($row[5] ?? 0),
            ];
        }
    }
}
// @codingStandardsIgnoreEnd
