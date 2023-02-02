<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use LogicException;

class DimensionsMiddleware
{

    private Request $request;
    private array $dimensionsKeys = ['length', 'width', 'height'];
    private array $actualDimensionsKeys = ['actual_length', 'actual_width', 'actual_height'];

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */


    public function handle(Request $request, Closure $next)
    {
        return $next($request);
        $this->request = $request;
        //检测长宽高
        $this->detectDimensions($this->dimensionsKeys);
        //检测实际长宽高
        $this->detectDimensions($this->actualDimensionsKeys);

        return $next($this->request);
    }

    private function detectDimensions($dimensionsKeys)
    {
        // 判断长宽高是否同时存在
        if ($this->request->has($dimensionsKeys)) {
            // 对长宽高进行校正
            $correct = $this->correct($this->dimensionsKeys);
            // 修改request中的长宽高
            $this->request->merge($correct);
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
            $dimensions[] = $this->request->input($key);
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
