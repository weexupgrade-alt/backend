<?php

namespace App\Observers;

use App\Helper;

class DimensionsObserver
{
    private $model;

    private array $dimensionsKeys = ['length', 'width', 'height'];

    /**
     * 观察保存中事件，进行校正
     */
    public function saving($model)
    {
        $this->model = $model;

        // 对尺寸进行向上取整
        if (get_class($model) == \App\Commodity::class || get_class($model) == \App\BulkCommodity::class) {
            list($model->length, $model->width, $model->height) = Helper::fixAllDimensions($model->length, $model->width, $model->height, 'commodity', $model);
        }

        $this->detectDimensions($this->dimensionsKeys);
    }

    private function isDimensionsKeysExists($dimensionsKeys)
    {
        foreach ($dimensionsKeys as $key) {
            if (!isset($this->model->$key) || ($this->model->$key == 0) || ($this->model->$key == null)) {
                return false;
            }
        }

        return true;
    }

    private function detectDimensions($dimensionsKeys)
    {
        if (!$this->isDimensionsKeysExists($dimensionsKeys)) {
            return false;
        }
        $result = $this->correct($dimensionsKeys);

        foreach ($dimensionsKeys as $key) {
            if ($this->model->$key != $result[$key]) {
                $this->model->$key = $result[$key];
            }
        }
    }

    private function correct($keys)
    {
        // $keys = [长，宽，高]
        // 长 = length or actual_length
        // 宽 = width or actual_width
        // 高 = height or actual_height

        $dimensions = [];
        foreach ($keys as $key) {
            // input可以获取任意输入，包括json
            $dimensions[] = $this->model->$key;
        }

        // $dimensions[长，宽，高]
        // 按照从大到小重新排序，实现`长宽高对应最长边、次长边和最短边`
        rsort($dimensions);
        $result = [];
        foreach ($keys as $index => $key) {
            $result[$key] = $dimensions[$index];
        }
        // $result['长' => ? , '宽' => ? ,'高' => ?]
        return $result;
    }
}
