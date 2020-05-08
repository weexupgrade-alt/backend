<div class="ant-row ant-form-item" @if(isset($id)) id="{{$id}}" @endif>
    <div class="ant-col ant-form-item-label @if(!isset($fullsize)) ant-col-xs-24 ant-col-sm-7 @endif">
        <label for="{{$name}}" title="">
            <span>{{$field}}</span>
        </label>
    </div>
    <div class="ant-col ant-form-item-control-wrapper @if(!isset($fullsize)) ant-col-xs-24 ant-col-sm-12 ant-col-md-10 @endif">
        <div class="ant-form-item-control @if ($errors->has($name)) has-error @endif">
            <span class="ant-form-item-children">
                @if (isset($collections))
                    <select class="ant-input" name="{{ $name }}" id="{{ $name }}">
                        <option value="">---请选择{{ $field }}---</option>
                        @foreach ($collections as $option)
                            <option value="{{ $option[0] }}" @if(isset($value) && ($option[0] == $value)) selected @endif @if(isset($option[2])) disabled @endif>
                                {{ $option[1] }}@if(isset($option[2])) - {{ $option[2] }} @endif
                            </option>
                        @endforeach
                    </select>
                @elseif(isset($radios))
                    <div class="ant-radio-group ant-radio-group-outline">
                        @foreach ($radios as $option)
                        <label class="ant-radio-wrapper">
                            <span class="ant-radio">
                                <input type="radio" name="{{ $name }}" class="" value="{{ $option[0] }}" @if(isset($value) && ($option[0] == $value)) checked @endif>
                                <span>{{ $option[1] }}</span>
                            </span>
                        </label>
                        @endforeach
                    </div>
                @elseif(isset($type) && $type == 'password')
                    <input type="password" class="ant-input" id="{{ $name }}" name="{{ $name }}" >
                @elseif(isset($type) && $type == 'number')
                    <input type="number" class="ant-input" id="{{ $name }}" name="{{ $name }}" min="{{ $min }}" max="{{ $max }}" @isset($value) value="{{ $value }}" @endisset>
                @elseif(isset($type) && $type == 'switch')
                    <input type="checkbox" @if(isset($value) && ($value == 1)) checked @endisset id="{{ $name }}" name="{{ $name }}"/>
                @elseif(isset($type) && $type == 'textarea')
                <textarea id="{{ $name }}" name="{{ $name }}" placeholder="{{$placeholder}}" rows="15" class="ant-input" style="min-height: 50px;">{{ $value }}</textarea>
                @elseif(!isset($type))
                    <input @if(isset($title)) title="{{$title}}" data-toggle="tooltip"@endif type="text" class="ant-input" id="{{ $name }}" name="{{ $name }}" @isset($value) value="{{ $value }}" @endisset>
                @endif
            </span>
            @if ($errors->has($name))
                <div class="ant-form-explain">{{ $errors->first($name) }}</div>
            @endif
            @if(isset($tips))
                <div class="ant-form-explain">{{ $tips }}</div>
            @endif
        </div>
    </div>
</div>