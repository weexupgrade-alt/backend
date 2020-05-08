<div class="ant-pro-table-form-search">
<form class="ant-legacy-form ant-legacy-form-horizontal">
    <div class="ant-row">
        <input type="hidden" value="commit" name="commit"/>
        @if(isset($fields))
        @if(!isset($lockWarehouses) || !$lockWarehouses)
            @if(!starts_with(\Route::currentRouteName(), 'admin') || app('admin_permission_guard')->can("admin.warehouse-address.set-default"))
                <?php $noDefaultWarehouse = $noDefaultWarehouse ?? false; ?>
                @include('components.warehouse-select', ["noDefaultWarehouse" => $noDefaultWarehouse])
            @endif
        @endif
        @foreach ($fields as $field)
            @if(!isset($field['type']) || $field['type'] == 'input' || $field['type'] == 'date-range')
                <div class="ant-col ant-col-xs-24 ant-col-sm-12 ant-col-md-12 ant-col-lg-8 ant-col-xl-8 @if(isset($field['class'])) {{$field['class']}} @else ant-col-xxl-4 @endif" style="padding-left: 8px; padding-right: 8px;">
                    <div class="ant-row ant-legacy-form-item">
                        <div class="ant-col ant-legacy-form-item-label">
                            <label for="{{ $field['key'] }}" class="" title="{{ $field['name'] }}">{{ $field['name'] }}</label>
                        </div>
                        <div class="ant-col ant-legacy-form-item-control-wrapper">
                            <div class="ant-legacy-form-item-control">
                                <span class="ant-legacy-form-item-children">
                                    <input type="text" class="ant-input" @if(isset($field['type']) && $field['type'] == 'date-range') data-type="daterange" @endif placeholder="{{ $field['name'] }}" name="{{ $field['key'] }}" value="{{ $field['value'] }}">
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            @elseif(isset($field['collections']))
                <div class="ant-col ant-col-xs-24 ant-col-sm-12 ant-col-md-12 ant-col-lg-8 ant-col-xl-8 @if(isset($field['class'])) {{$field['class']}} @else ant-col-xxl-4 @endif" style="padding-left: 8px; padding-right: 8px;">
                    <div class="ant-row ant-legacy-form-item">
                        <div class="ant-col ant-legacy-form-item-label">
                            <label for="{{ $field['key'] }}" class="" title="{{ $field['name'] }}">{{ $field['name'] }}</label>
                        </div>
                        <div class="ant-col ant-legacy-form-item-control-wrapper">
                            <div class="ant-legacy-form-item-control">
                                <span class="ant-legacy-form-item-children">
                                    <select class="ant-input" name="{{ $field['key'] }}" @if(isset($field['multiple'])) multiple @endif>
                                        <option value="">--{{ __('actions.search') }} {{ $field['name'] }}--</option>
                                        @foreach ($field['collections'] as $option)
                                            <option value="{{ $option[0] }}" @if($option[0] == $field['value']) selected @endif>{{ $option[1] }}</option>
                                        @endforeach
                                    </select>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            @elseif($field['type'] == 'hidden' && !empty($field['value']))
                <input type="hidden" value="{{ $field['value'] }}" name="{{ $field['key'] }}"/>
            @endif
        @endforeach
        @endif
        <?php
        $btnLen = 3;
        if(isset($buttons) && is_array($buttons)){
            $btnLen = $btnLen + count($buttons);
            if ($btnLen > 8){
                $btnLen = 8;
            }
        }
        ?>
        <div class="ant-col ant-col-xs-24 ant-col-sm-12 ant-col-md-12 ant-col-lg-8 ant-col-xl-8 {{ 'ant-col-xxl-' . $btnLen }}">
            <div class="ant-row ant-legacy-form-item">
                <div class="ant-col ant-legacy-form-item-control-wrapper">
                    <div class="ant-legacy-form-item-control">
                        <span class="ant-legacy-form-item-children">
                            @if(isset($fields))
                            <button type="submit" class="ant-btn ant-btn-primary"><span>{{ __('app.search') }}</span></button>
                            @endif
                            @if(isset($buttons) && is_array($buttons))
                            @foreach($buttons as $button)
                                @if(!isset($button['enable']) || $button['enable'])
                                <button type="button" class="ant-btn ant-btn-primary @if(isset($button['class'])) {{$button['class']}} @endif">
                                    <span>{{$button['value']}}</span>
                                </button>
                                @endif
                            @endforeach
                            @endif
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>
</div>
