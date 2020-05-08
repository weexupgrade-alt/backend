{{ csrf_field() }}
<div class="form-group">
    <label for="name" class="col-sm-2 control-label">{{ __('名称') }}</label>
    <div class="col-sm-10">
        <input type="text" class="form-control" id="name" name="name" value="{{ $material->name ?? old('name') }}">
        @if ($errors->has('name'))
            <span class="help-block">
                <strong>{{ $errors->first('name') }}</strong>
            </span>
        @endif
    </div>
</div>

<div class="form-group">
    <label for="name" class="col-sm-2 control-label">{{ __('条码') }}</label>
    <div class="col-sm-10">
        <input type="text" class="form-control" id="barcode" name="barcode" value="{{ $material->barcode ?? old('barcode') }}">
        @if ($errors->has('barcode'))
            <span class="help-block">
                <strong>{{ $errors->first('barcode') }}</strong>
            </span>
        @endif
    </div>
</div>

<div class="form-group">
    <label for="charge" class="col-sm-2 control-label">{{ __('收费金额') }}</label>
    <div class="col-sm-10">
        <input type="text" class="form-control" id="charge" name="charge" value="{{ $material->charge ?? old('charge') }}">
        @if ($errors->has('charge'))
            <span class="help-block">
                <strong>{{ $errors->first('charge') }}</strong>
            </span>
        @endif
    </div>
</div>

<div class="form-group">
    <label for="length" class="col-sm-2 control-label">{{ __('长') }}</label>
    <div class="col-sm-10">
        <input type="text" class="form-control" id="length" name="length" value="{{ $material->length ?? old('length') }}">
        @if ($errors->has('length'))
            <span class="help-block">
                <strong>{{ $errors->first('length') }}</strong>
            </span>
        @endif
    </div>
</div>

<div class="form-group">
    <label for="width" class="col-sm-2 control-label">{{ __('宽') }}</label>
    <div class="col-sm-10">
        <input type="text" class="form-control" id="width" name="width" value="{{ $material->width ?? old('width') }}">
        @if ($errors->has('width'))
            <span class="help-block">
                <strong>{{ $errors->first('width') }}</strong>
            </span>
        @endif
    </div>
</div>

<div class="form-group">
    <label for="height" class="col-sm-2 control-label">{{ __('高') }}</label>
    <div class="col-sm-10">
        <input type="text" class="form-control" id="height" name="height" value="{{ $material->height ?? old('height') }}">
        @if ($errors->has('height'))
            <span class="help-block">
                <strong>{{ $errors->first('height') }}</strong>
            </span>
        @endif
    </div>
</div>


<div class="form-group">
    <label for="height" class="col-sm-2 control-label">{{ __('重量') }}</label>
    <div class="col-sm-10">
        <input type="text" class="form-control" id="weight" name="weight" value="{{ $material->weight ?? old('weight') }}">
        @if ($errors->has('weight'))
            <span class="help-block">
                <strong>{{ $errors->first('weight') }}</strong>
            </span>
        @endif
    </div>
</div>

<div class="form-group">
    <div class="col-sm-offset-2 col-sm-10">
        <button type="submit" class="ivu-btn ivu-btn-primary submit-button">{{ __('保存') }}</button>
    </div>
</div>
