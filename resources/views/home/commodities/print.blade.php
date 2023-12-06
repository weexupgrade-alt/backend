@extends('layouts.print')

@section('styles')
    <style>
        body {
            margin: 0px;
        }

        .page-break {
            page-break-after: always;
        }

        .A4 {
            width: 210mm;
            height: 280mm;
        }

        .page {
            margin-right: 2mm;
        }

        .barCode {
            margin-bottom: {{ request('barcode-margin-bottom', '2.64') }}mm;
            float: left;
            margin-right: 2mm;
        }

        .barCode p {
            margin-bottom: 0;
            font-size: {{ request('font-size', '2.38') }}mm;
            line-height: {{ request('font-height', 3.9) }}mm;
        }

        .custom .barCode {
            display: block;
            float: none;
        }
    </style>
@endsection

@section('js')
    <script>
        $(function () {
            var url = "{{ route($routeNameSpace . '.print') }}";
            var ids = {!! json_encode($ids) !!};
            var nums = {{ $nums }};
            var token = "{{ request('token', '') }}";

            $('#selectStyle').change(function (e) {
                var style = e.target.value;

                var params = {
                    ids: ids,
                    nums: nums,
                    style: style,
                    token: token
                };

                window.location.href = url + '?' + $.param(params);
            });
        })
    </script>
@endsection
@section('print-control')
    <div class="col-sm-4">
        <form id="print-style-form" class="form-inline">
            <select style="width: 100%;" class="form-control" name="printStyle" id="selectStyle"
                    onchange="selectPrintInfo()">
                <option value="Product85" @if($style == 'Product85') selected @endif >A4产品标签 8行5列</option>
                <option value="Product84" @if($style == 'Product84') selected @endif>A4产品标签 8行4列</option>
                <option value="Product83" @if($style == 'Product83') selected @endif>A4产品标签 8行3列</option>
                <option value="ProductHL" @if($style == 'ProductHL') selected @endif>热敏产品标签40 * 30</option>
                <option value="ProductHM" @if($style == 'ProductHM') selected @endif>热敏产品标签30 * 20</option>
                <option value="ProductHS" @if($style == 'ProductHS') selected @endif>热敏产品标签25 * 15</option>
                <option value="custom" @if($style == 'custom') selected @endif>自定义</option>
            </select>

            @foreach($ids as $id)
                <input type="hidden" name="ids[]" value="{{$id}}"/>
            @endforeach

            <input type="hidden" name="nums" value="{{$nums}}"/>
            <input type="hidden" name="token" value="{{request('token', '')}}"/>
            <input type="hidden" name="style" value="{{$style}}"/>

            @if ($style == 'custom')
                <div class="form-group">
                    <label for="page-width">页面宽度(mm)</label>
                    <input class="form-control" id="page-width" name="page-width" placeholder="页面宽度"
                           value="{{ request('page-width') }}"/>
                </div>

                <div class="form-group">
                    <label for="page-height">页面高度(mm)</label>
                    <input class="form-control" name="page-height" id="page-height" placeholder="页面高度"
                           value="{{ request('page-height') }}"/>
                </div>

                <div class="form-group">
                    <label for="barcode-width">条码宽度(mm)</label>
                    <input class="form-control" name="barcode-width" id="barcode-width" placeholder="条码宽度"
                           value="{{ request('barcode-width') }}"/>
                </div>

                <div class="form-group">
                    <label for="barcode-height">条码高度(mm)</label>
                    <input class="form-control" name="barcode-height" id="barcode-height" placeholder="条码高度"
                           value="{{ request('barcode-height') }}"/>
                </div>

                <div class="form-group">
                    <label for="font-size">文字大小(mm)</label>
                    <input class="form-control" name="font-size" id="font-size" placeholder="文字大小"
                           value="{{ request('font-size') }}"/>
                </div>

                <div class="form-group">
                    <label for="font-height">文字高度(mm)</label>
                    <input class="form-control" name="font-height" id="font-height" placeholder="文字高度"
                           value="{{ request('font-height') }}"/>
                </div>

                <div class="form-group">
                    <label for="barcode-margin-bottom">条码下边距(mm)</label>
                    <input class="form-control" name="barcode-margin-bottom" id="barcode-margin-bottom"
                           placeholder="条码下边距" value="{{ request('barcode-margin-bottom') }}"/>
                </div>

                <input type="hidden" name="submitted" value="true"/>
                <button class="btn btn-primary">提交</button>
            @endif
        </form>
    </div>
@endsection

@section('content')
    @if ($style == 'custom' && request('submitted') || $style != 'custom')
        <div class="page {{ $style }}" style="width: {{ $pageWidth}}">
                <?php $totalIndex = 1 ?>
            @foreach ($resources as $commodity)
                <?php
                    $calNums = $colNum * $rowNum;
                    if ($calNums != 1) {
                        //后台传递的不是默认 $colNum=1 $rowNum=1 ，那么将 $colNum * $rowNum赋值给$nums
                        $nums = $calNums;
                    }
                    for (
                        $i = 0;
                         $i < $nums;
                         $i++, $totalIndex++
                    ) {
                ?>
                <div class="barCode header-item"
                     style="text-align: center; width: {{ $itemWidth }}; height: {{ $itemHeight }}">
                    <img style="width: 100%"
                         src="data:image/png;base64,{{ DNS1D::getBarcodePNG($commodity->printBarCode(), "C128B", 1, 50) }}"
                         alt="barcode"/>
                    <p>{{ $commodity->printLine1() }}</p>
                    <p>{{ $commodity->printLine2() }}</p>
                    <p>made in China</p>
                </div>

                @if($pageWidth == '210mm' && ($totalIndex % 45 == 0))
                    <div style="page-break-after: always;"></div>
                @endif

                <?php
                    }
                ?>
            @endforeach
        </div>
    @endif
@endsection
