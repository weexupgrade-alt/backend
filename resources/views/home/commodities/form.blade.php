{{ csrf_field() }}

@if (!$commodity->id)
    @if($commodity->barCodeFromUser())
        <div class="ant-row ant-form-item">
            <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                <label for="barcode" class="ant-form-item-required" title="">
                    <span>{{ __('commodities.barcode') }}</span>
                </label>
            </div>
            <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                <div class="ant-form-item-control @if ($errors->has('barcode')) has-error @endif">
                    <span class="ant-form-item-children">
                        <input placeholder="{{ __('commodities.barcode') }}" type="text" name="barCode" id="barCode" class="ant-input" value="{{ isset($commodity) ? $commodity->barCode :old('barCode') }}">
                    </span>
                    @if ($errors->has('barCode'))
                        <div class="ant-form-explain">{{ $errors->first('barCode') }}</div>
                    @endif
                </div>
            </div>
        </div>
    @endif

    <div class="ant-row ant-form-item">
        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
            <label for="SKU" class="ant-form-item-required" title="">
                <span>SKU</span>
            </label>
        </div>
        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
            <div class="ant-form-item-control @if ($errors->has('SKU')) has-error @endif">
                <span class="ant-form-item-children">
                    <input placeholder="SKU" title="{{trans("commodities.tip-sku")}}" data-toggle="tooltip" type="text" name="SKU" id="SKU" class="ant-input" value="{{ isset($commodity) ? $commodity->SKU :old('SKU') }}">
                </span>
                @if ($errors->has('SKU'))
                    <div class="ant-form-explain">{{ $errors->first('SKU') }}</div>
                @endif
            </div>
        </div>
    </div>
@else
    <div class="ant-row ant-form-item">
        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7 ant-col-sm-offset-2">
            <p>
                <span>SKU: {{$commodity->SKU}} </span>
                <span data-toggle="tooltip" title="{{trans("commodities.tip-barcode")}}">条码：{{$commodity->barCode}}</span>
            </p>
        </div>
    </div>
@endif

<div class="ant-row ant-form-item">
    <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
        <label for="category_id" title="">
        <span>{{trans('commodities.category')}}</span>
    </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
        <div class="ant-form-item-control">
            <span class="ant-form-item-children">
                <?php
                $defaultCategoryValue = null;
                $cookieLang = \Cookie::get('language') == "en" ? "english_name" : "chinese_name";
                if (isset($commodity)) {
                    $defaultCategoryValue = $commodity->category_id;
                } else {
                    $defaultCategoryValue = old("category_id");
                }
                ?>
                <select class="ant-input" name="category_id">
                    <option value="">{{ __('请选择分类') }}</option>
                    @foreach(config('commodity_categories') as $category)
                        <option value="{{ $category['id'] }}" {{ $defaultCategoryValue == $category['id'] ? "selected":"" }} >{{ $category[$cookieLang] }}</option>
                    @endforeach
                </select>
            </span>
        </div>
    </div>
</div>

<div class="ant-row ant-form-item">
    <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
        <label for="declareEnglishName" class="ant-form-item-required" title="">
            <span>{{trans('commodities.english-name')}}</span>
        </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
        <div class="ant-form-item-control @if ($errors->has('declareEnglishName')) has-error @endif">
            <span class="ant-form-item-children">
                <input placeholder="{{trans('commodities.english-name')}}" type="text" name="declareEnglishName" id="declareEnglishName" class="ant-input" value="{{ isset($commodity) ? $commodity->declareEnglishName :old('declareEnglishName') }}">
            </span>
            @if ($errors->has('declareEnglishName'))
                <div class="ant-form-explain">{{ $errors->first('declareEnglishName') }}</div>
            @endif
        </div>
    </div>
</div>

<div class="ant-row ant-form-item">
    <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
        <label for="declareChineseName" class="ant-form-item-required" title="">
            <span>{{trans('commodities.chinese-name')}}</span>
        </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
        <div class="ant-form-item-control @if ($errors->has('declareChineseName')) has-error @endif">
            <span class="ant-form-item-children">
                <input placeholder="{{trans('commodities.chinese-name')}}" type="text" name="declareChineseName" id="declareChineseName" class="ant-input" value="{{ isset($commodity) ? $commodity->declareChineseName :old('declareChineseName') }}">
            </span>
            @if ($errors->has('declareChineseName'))
                <div class="ant-form-explain">{{ $errors->first('declareChineseName') }}</div>
            @endif
        </div>
    </div>
</div>

<div class="ant-row ant-form-item">
    <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
        <label for="description" title="">
            <span>{{trans('commodities.product-description')}}</span>
        </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
        <div class="ant-form-item-control @if ($errors->has('description')) has-error @endif">
            <span class="ant-form-item-children">
                <input placeholder="{{trans('commodities.product-description')}}" type="text" name="description" id="description" class="ant-input" value="{{ isset($commodity) ? $commodity->description :old('description') }}">
            </span>
            @if ($errors->has('description'))
                <div class="ant-form-explain">{{ $errors->first('description') }}</div>
            @endif
        </div>
    </div>
</div>

<div class="ant-row ant-form-item">
    <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
        <label for="declareValue" class="ant-form-item-required" title="">
            <span>{{trans('commodities.declared-value')}}</span>
        </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
        <div class="ant-form-item-control @if ($errors->has('declareValue')) has-error @endif">
            <span class="ant-form-item-children">
                <input placeholder="{{trans('commodities.declared-value')}}" type="text" name="declareValue" id="declareValue" class="ant-input" value="{{ isset($commodity) ? $commodity->declareValue :old('declareValue') }}">
            </span>
            @if ($errors->has('declareValue'))
                <div class="ant-form-explain">{{ $errors->first('declareValue') }}</div>
            @endif
        </div>
    </div>
</div>

<div class="ant-row ant-form-item">
    <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
        <label for="weight" class="ant-form-item-required" title="">
            <span>{{trans('commodities.weight')}}</span>
        </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
        <div class="ant-form-item-control @if ($errors->has('weight')) has-error @endif">
            <span class="ant-form-item-children">
                <input data-toggle="tooltip" title="{{trans("commodities.tip-weight")}}" type="text" placeholder="{{trans('commodities.weight')}}" class="ant-input" id="weight" name="weight" value="{{ isset($commodity) ? $commodity->weight : old('weight') }}">
            </span>
            @if ($errors->has('weight'))
                <div class="ant-form-explain">{{ $errors->first('weight') }}</div>
            @endif
        </div>
    </div>
</div>

<div class="ant-row ant-form-item">
    <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
        <label for="size" class="ant-form-item-required" title="">
            <span>{{trans('commodities.size')}}</span>
        </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-3" style="padding-right: 10px;">
        <div class="ant-form-item-control @if ($errors->has('length')) has-error @endif">
            <span class="ant-form-item-children">
                <input data-toggle="tooltip" title="{{trans("commodities.tip-scale")}}" type="text" placeholder="{{trans('commodities.length')}}" class="ant-input" id="length" name="length" value="{{ isset($commodity) ? $commodity->length : old('length') }}">
            </span>
            @if ($errors->has('length'))
                <div class="ant-form-explain">{{ $errors->first('length') }}</div>
            @endif
        </div>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-3" style="padding-right: 10px;">
        <div class="ant-form-item-control @if ($errors->has('width')) has-error @endif">
            <span class="ant-form-item-children">
                <input data-toggle="tooltip" title="{{trans("commodities.tip-scale")}}" type="text" placeholder="{{trans('commodities.width')}}" class="ant-input" id="width" name="width" value="{{ isset($commodity) ? $commodity->width : old('width') }}">
            </span>
            @if ($errors->has('width'))
                <div class="ant-form-explain">{{ $errors->first('width') }}</div>
            @endif
        </div>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-3" style="padding-right: 10px;">
        <div class="ant-form-item-control @if ($errors->has('height')) has-error @endif">
            <span class="ant-form-item-children">
                <input data-toggle="tooltip" title="{{trans("commodities.tip-scale")}}" type="text" placeholder="{{trans('commodities.height')}}" class="ant-input" id="height" name="height" value="{{ isset($commodity) ? $commodity->height : old('height') }}">
            </span>
            @if ($errors->has('height'))
                <div class="ant-form-explain">{{ $errors->first('height') }}</div>
            @endif
        </div>
    </div>
</div>

<div class="ant-row ant-form-item">
    <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
        <label for="platformSKU" title="">
            <span>{{trans('commodities.platform-sku')}}</span>
        </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
        <div class="ant-form-item-control @if ($errors->has('platformSKU')) has-error @endif">
            <span class="ant-form-item-children">
                <input type="text" placeholder="{{trans('commodities.platform-sku')}}" class="ant-input" id="platformSKU" name="platformSKU" value="{{ isset($commodity) ? $commodity->platformSKU : old('platformSKU') }}">
            </span>
            @if ($errors->has('platformSKU'))
                <div class="ant-form-explain">{{ $errors->first('platformSKU') }}</div>
            @endif
        </div>
    </div>
</div>

<div class="ant-row ant-form-item">
    <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
        <label for="hsCode" title="">
            <span>{{trans('commodities.hts-code')}}</span>
        </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
        <div class="ant-form-item-control @if ($errors->has('hsCode')) has-error @endif">
            <span class="ant-form-item-children">
                <input type="text" placeholder="{{trans('commodities.hts-code')}}" class="ant-input" id="hsCode" name="hsCode" value="{{ isset($commodity) ? $commodity->hsCode : old('hsCode') }}">
            </span>
            @if ($errors->has('hsCode'))
                <div class="ant-form-explain">{{ $errors->first('hsCode') }}</div>
            @else
                <div class="ant-form-explain">{{trans('commodities.ref')}}：<a target="_blank" href="https://hts.usitc.gov/">https://hts.usitc.gov/</a></div>
            @endif
        </div>
    </div>
</div>

<div class="ant-row ant-form-item">
    <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
        <label for="provenance" title="">
            <span>{{trans('commodities.origin-of-product')}}</span>
        </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
        <div class="ant-form-item-control @if ($errors->has('provenance')) has-error @endif">
            <span class="ant-form-item-children">
                <input placeholder="{{trans('commodities.origin-of-product')}}" type="text" name="provenance" id="provenance" class="ant-input" value="{{ isset($commodity) ? $commodity->provenance :old('provenance') }}">
            </span>
            @if ($errors->has('provenance'))
                <div class="ant-form-explain">{{ $errors->first('provenance') }}</div>
            @endif
        </div>
    </div>
</div>

<div class="ant-row ant-form-item">
    <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
        <label for="hasBattery" title="">
        <span>{{trans('commodities.contains-battery')}}</span>
    </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
        <div class="ant-form-item-control">
            <span class="ant-form-item-children">
                <?php
                $hasBattery = null;
                if (isset($commodity)) {
                    $hasBattery = $commodity->hasBattery ? 'true' : 'false';
                } else {
                    $hasBattery = old('hasBattery');
                }
                ?>
                <select class="ant-input" name="hasBattery">
                    <option value="false" {{ $hasBattery == 'false' ? "selected":"" }} >{{trans('commodities.no')}}</option>
                    <option value="true" {{ $hasBattery == 'true' ? "selected":"" }} >{{trans('commodities.yes')}}</option>
                </select>
            </span>
        </div>
    </div>
</div>

<div class="ant-row ant-form-item">
    <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
        <label for="state" title="">
        <span>{{trans('commodities.status')}}</span>
    </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
        <div class="ant-form-item-control">
            <span class="ant-form-item-children">
                <?php
                $state = null;
                if (isset($commodity)) {
                    $state = $commodity->state;
                } else {
                    $state = old('state');
                }
                ?>
                <select class="ant-input" name="state">
                    <option value="enabled" {{ $state == 'enabled' ? "selected":"" }} >{{trans('commodities.enable')}}</option>
                    <option value="disabled" {{ $state == 'disabled' ? "selected":"" }}>{{trans('commodities.disable')}}</option>
                </select>
            </span>
        </div>
    </div>
</div>

<div class="ant-row ant-form-item">
    <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
        <label for="image" title="">
            <span>{{trans('commodities.photo')}}</span>
        </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
        <div class="ant-form-item-control">
            <span class="ant-form-item-children">
                <input type="file" accept="image/x-png,image/gif,image/jpeg" class="ant-input" id="image" name="image" value="{{ old('image') }}">
                <?php
                if (isset($commodity) && $commodity->image) {
                ?>
                <img src="{{ Storage::disk('qiniu')->getDriver()->downloadUrl($commodity->image) . '?imageView2/2/w/200/h/200' }}" />
                <?php
                }
                ?>
            </span>
        </div>
    </div>
</div>

<div class="ant-row ant-form-item">
    <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
        <label for="url" title="">
            <span>{{trans('commodities.web-image-address')}}</span>
        </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
        <div class="ant-form-item-control @if ($errors->has('url')) has-error @endif">
            <span class="ant-form-item-children">
                <input placeholder="{{trans('commodities.web-image-address')}}" type="text" name="url" id="url" class="ant-input" value="{{ isset($commodity) ? $commodity->url : old('url') }}">
            </span>
            @if ($errors->has('url'))
                <div class="ant-form-explain">{{ $errors->first('url') }}</div>
            @endif
        </div>
    </div>
</div>

@if(array_key_exists('storage_count', $commodity->getAttributes()) && isset($routeNameSpace) && $routeNameSpace == 'admin.bulk-commodities')
    @include('components.form-item', [
        'name' => 'storage_count',
        'value' => $commodity->storage_count,
        'field' => '库存数量' ,
    ])
@endif

@include('components.form-item', [
    'name' => 'lower_than',
    'value' => $commodity->lower_than,
    'field' => trans("commodities.low-inventory-reminder"),
    'title' => trans("commodities.tip-inventorylowerthan") ,
])

<div class="ant-row ant-form-item" style="margin-top: 32px;">
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-xs-offset-0 ant-col-sm-10 ant-col-sm-offset-7">
        <div class="ant-form-item-control">
            <div class="ant-form-item-children">
                <button type="submit" class="ant-btn ant-btn-primary ant-btn-two-chinese-chars">
                    <span>{{trans('commodities.save')}}</span>
                </button>
            </div>
        </div>
    </div>
</div>