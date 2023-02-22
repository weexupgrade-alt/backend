<?php

namespace App\Observers;


class DimensionsObserver
{
    private $model;

    private array $dimensionsKeys = ['length', 'width', 'height'];
    private array $actualDimensionsKeys = ['actual_length', 'actual_width', 'actual_height'];
    
    /**
     * 观察保存中事件，进行校正
     */
    public function saving($model)
    {
        if(get_class($model)=="App\ReturnOrder"){
            if(isset($model->length)){
                unset($model->length);
            }
            if(isset($model->width)){
                unset($model->width);
            }
            if(isset($model->height)){
                unset($model->height);
            }
            return;
        }
        $this->model = $model;
        //不对OutboundOrder检查长宽高，只检查实际长宽高
        if(get_class($this->model)!="App\OutboundOrder")
            $this->detectDimensions($this->dimensionsKeys);
        $this->detectDimensions($this->actualDimensionsKeys);
    }

    public function retrieved($model){
        $this->model = $model;
        if(get_class($this->model)=="App\OutboundOrder"){
                if($this->model->actual_length == null){
                        $this->model->actual_length = $this->model->length;
                }
                if($this->model->actual_width == null){
                        $this->model->actual_width = $this->model->width;
                }
                if($this->model->actual_height == null){
                        $this->model->actual_height = $this->model->height;
                }

                $this->detectDimensions($this->actualDimensionsKeys);
        }
        if(get_class($this->model)=="App\ReturnOrder"){
            $this->detectDimensions($this->dimensionsKeys);
        }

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
