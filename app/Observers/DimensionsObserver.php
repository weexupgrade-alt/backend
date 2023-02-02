<?php

namespace App\Observers;


class DimensionsObserver
{
    private $model;

    private array $dimensionsKeys = ['length', 'width', 'height'];
    //private array $actualDimensionsKeys = ['actual_length', 'actual_width', 'actual_height'];

    /**
     * 观察保存中事件，进行校正
     */
    public function saving($model)
    {
        $this->model = $model;
        $this->detectDimensions($this->dimensionsKeys);
        $this->detectDimensions($this->actualDimensionsKeys);
    }

    /**
     * 观察查询事件，进行校正
     */
    public function retrieved($model)
    {
        $this->model = $model;
        $this->detectDimensions($this->dimensionsKeys);
        $this->detectDimensions($this->actualDimensionsKeys);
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
            if($this->model->$key!=$result[$key])
            $this->model->$key = $result[$key];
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


        //throw new LogicException(print_r($dimensions,true));
        //print_r($dimensions);
        // $dimensions[长，宽，高]
        // 按照从大到小重新排序，实现`长宽高对应最长边、次长边和最短边`
        rsort($dimensions);
        $result = [];
        foreach ($keys as $index => $key) {
            $result[$key] = $dimensions[$index];
        }
        //throw new LogicException(print_r($result,true));
        // $result['长' => ? , '宽' => ? ,'高' => ?] 
        return $result;
    }
    // private function correct2($obj)
    // {
    //     //读取当前的长宽高
    //     $dimensions = [$obj->length, $obj->width, $obj->height];
    //     //对长宽高进行由大到小的排序
    //     rsort($dimensions);
    //     //重新赋值
    //     [$obj->length, $obj->width, $obj->height] = $dimensions;
    // }
}
