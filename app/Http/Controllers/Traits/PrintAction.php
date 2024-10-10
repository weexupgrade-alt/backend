<?php

namespace App\Http\Controllers\Traits;

use App\Http\Requests\Traits\PrintAction\PrintRequest;
use Illuminate\Http\Request;

trait PrintAction
{
    /**
     * 对于出库单来说，只有虚拟仓订单 才会调用这里
     * 是否有其他业务（如产品）用到这个 trait ，暂不太明确
     */
    public function print(PrintRequest $request)
    {
        $ids = $request->input('ids');
        $nums = $request->input('nums', 1);
        $style = $request->input('style', 'Product85');

        $itemWidth = null;
        $itemHeight = null;
        $pageWidth = null;
        $colNum = 1;
        $rowNum = 1;

        switch ($style) {
            case 'Product85':
                $colNum = 5;
                $rowNum = 8;
                $itemWidth = '40mm';
                $itemHeight = '30mm';
                $pageWidth = '210mm';

                break;
            case 'Product84':
                $colNum = 4;
                $rowNum = 8;
                $itemWidth = '50mm';
                $itemHeight = '30mm';
                $pageWidth = '210mm';

                break;
            case 'Product83':
                $colNum = 3;
                $rowNum = 8;
                $itemWidth = '60mm';
                $itemHeight = '30mm';
                $pageWidth = '210mm';
                break;
            case 'ProductBL':
                $itemWidth = '60mm';
                $itemHeight = '30mm';
                $pageWidth = '210mm';

                break;
            case 'ProductHL':
                $itemWidth = '40mm';
                $itemHeight = '30mm';
                $pageWidth = '40mm';

                break;
            case 'ProductHM':
                $itemWidth = '30mm';
                $itemHeight = '20mm';
                $pageWidth = '30mm';

                break;
            case 'ProductHS':
                $itemWidth = '25mm';
                $itemHeight = '15mm';
                $pageWidth = '25mm';
                break;

            case 'custom':
                $itemWidth = $request->input('barcode-width') . 'mm';
                $itemHeight = $request->input('barcode-height') . 'mm';
                $pageWidth = $request->input('page-width') . 'mm';
                break;
        }

        $resources = $this->getResourceQuery()->whereIn('id', $ids)->get();

        return view('home.commodities.print', compact('resources', 'itemWidth', 'itemHeight', 'nums', 'ids', 'style', 'pageWidth', 'colNum', 'rowNum'));
    }
}
