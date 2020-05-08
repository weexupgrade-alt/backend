<div class="ant-row ant-form-item" style="margin-top: 20px;">
    <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-xs-offset-0 ant-col-sm-10 @if(isset($position)) {{$position}} @else ant-col-sm-offset-4 @endif">
        <div class="ant-form-item-control">
            <div class="ant-form-item-children">
                <button data-disable-with="Waiting..." type="submit" class="ant-btn ant-btn-primary ant-btn-two-chinese-chars submit-button">
                    <span>
                        @if(isset($text))
                            {{$text}}
                        @else
                            保存
                        @endif
                    </span>
                </button>
            </div>
        </div>
    </div>
</div>