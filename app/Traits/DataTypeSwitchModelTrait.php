<?php

namespace App\Traits;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\WarehouseEntry;
use App\WarehousesStorage;

trait DataTypeSwitchModelTrait
{
    protected string $switchDataType = '';

    /**
     * @param string $dataType
     * @return string
     * @throws \Exception
     */
    public function setDataType(string $dataType)
    {
        $dataTypes = [$this->getCommodityDataType(), $this->getBulkCommodityDataType()];
        if (!in_array($dataType, $dataTypes)) {
            throw new \Exception('setDataType 只能为commodity 或 bulk_commodity');
        }
        return $this->switchDataType = $dataType;
    }

    /**
     * @param callable $callback
     * @param array $args
     * @return \Illuminate\Database\Eloquent\Builder
     */
    private function dataTypeModelQuery(callable|array $callback, array $args): \Illuminate\Database\Eloquent\Builder
    {
        return call_user_func_array($callback, $args);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function modelCommodityQuery($dataType = '')
    {
        return $this->dataTypeModelQuery(...$this->getCommodityCallbackArgs('query', $dataType));
    }

    /**
     * @return array
     */
    private function getCommodityCallbackArgs(string $method, string $dataType = ''): array
    {
        if (!$dataType) {
            $dataType = $this->switchDataType;
        }
        $switchModels = [
            $this->getCommodityDataType() => [[Commodity::class, $method], []],
            $this->getBulkCommodityDataType() => [[BulkCommodity::class, $method], []]
        ];
        if (!isset($switchModels[$dataType])) {
            throw new \Exception('dataType 只能为commodity 或 bulk_commodity');
        }
        return $switchModels[$dataType];
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function modelWarehousesStorageQuery($dataType = '')
    {
        return $this->dataTypeModelQuery(...$this->getWarehousesStorageCallbackArgs('query', $dataType));
    }

    /**
     * @return array
     */
    private function getWarehousesStorageCallbackArgs(string $method, string $dataType = ''): array
    {
        if (!$dataType) {
            $dataType = $this->switchDataType;
        }
        $switchModels = [
            $this->getCommodityDataType() => [[WarehousesStorage::class, $method], []],
            $this->getBulkCommodityDataType() => [[BulkWarehouseStorage::class, $method], []]
        ];
        if (!isset($switchModels[$dataType])) {
            throw new \Exception('dataType 只能为commodity 或 bulk_commodity');
        }
        return $switchModels[$dataType];
    }


    /**
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function modelEntryQuery($dataType = '')
    {
        return $this->dataTypeModelQuery(...$this->getEntryCallbackArgs('query', $dataType));
    }

    /**
     * @return array
     */
    private function getEntryCallbackArgs(string $method, string $dataType = ''): array
    {
        if (!$dataType) {
            $dataType = $this->switchDataType;
        }
        $switchModels = [
            $this->getCommodityDataType() => [[WarehouseEntry::class, $method], []],
            $this->getBulkCommodityDataType() => [[BulkWarehouseEntry::class, $method], []]
        ];
        if (!isset($switchModels[$dataType])) {
            throw new \Exception('dataType 只能为commodity 或 bulk_commodity');
        }
        return $switchModels[$dataType];
    }

    public function getCommodityDataType()
    {
        return 'commodity';
    }

    public function getBulkCommodityDataType()
    {
        return 'bulk_commodity';
    }

}
