{{ csrf_field() }}
<div class="form-group">
    <label for="title" class="col-sm-2 control-label"><red-star></red-star>{{ trans('support-tickets.category') }}</label>
    <div class="col-sm-10">
        <select name="catgory" class="category">
            <option value="">请选择</option>

        @foreach(config('support_tickets_category.categroy') AS $key => $val)
                <option value="{{ $val }}">{{ $val }}</option>
                @endforeach
        </select>
    </div>
</div>
<div class="form-group sub_category-div" style="display: none">
    <label for="title" class="col-sm-2 control-label"><red-star></red-star>{{ trans('support-tickets.sub_category') }}</label>
    <div class="col-sm-10">
        <select name="subcatgory" class="sub_category">
        </select>
    </div>
</div>
<div class="form-group" style="display: none">
    <label for="title" class="col-sm-2 control-label"><red-star></red-star>{{ trans('support-tickets.title') }}</label>
    <div class="col-sm-10">
        <input type="text" class="form-control" id="title" name="title" value="默认标题">
        @if ($errors->has('title'))
            <span class="help-block">
                <strong>{{ $errors->first('title') }}</strong>
            </span>
        @endif
    </div>
</div>
<div class="form-group" >
    <label for="title" class="col-sm-2 control-label">{{ trans('support-tickets.order_number') }}</label>
    <div class="col-sm-10">
        <input type="text" class="form-control" id="order_number" name="order_number" value="{{ isset($ticket) ? $ticket->order_number :old('order_number') }}">
        @if ($errors->has('title'))
            <span class="help-block">
                <strong>{{ $errors->first('title') }}</strong>
            </span>
        @endif
    </div>
</div>
<div class="form-group" >
    <label for="title" class="col-sm-2 control-label">{{ trans('support-tickets.tracking_number') }}</label>
    <div class="col-sm-10">
        <input type="text" class="form-control" id="tracking_number" name="tracking_number" value="{{ isset($ticket) ? $ticket->tracking_number :old('tracking_number') }}">
        @if ($errors->has('title'))
            <span class="help-block">
                <strong>{{ $errors->first('title') }}</strong>
            </span>
        @endif
    </div>
</div>
<div class="form-group" >
    <label for="title" class="col-sm-2 control-label">{{ trans('support-tickets.serial_number') }}</label>
    <div class="col-sm-10">
        <input type="text" class="form-control" id="serial_number" name="serial_number" value="{{ isset($ticket) ? $ticket->serial_number :old('serial_number') }}">
        @if ($errors->has('title'))
            <span class="help-block">
                <strong>{{ $errors->first('title') }}</strong>
            </span>
        @endif
    </div>
</div>

<div class="form-group">
    <label for="content" class="col-sm-2 control-label"><red-star></red-star>{{ trans('support-tickets.content') }}</label>
    <div class="col-sm-10">
        <textarea class="form-control" id="content" name="content" style="height: 300px;">{{ isset($ticket) ? $ticket->content :old('content') }}</textarea>
        @if ($errors->has('content'))
            <span class="help-block">
                <strong>{{ $errors->first('content') }}</strong>
            </span>
        @endif
    </div>
</div>

<div class="form-group">
    <label for="image" class="col-sm-2 control-label">{{ trans('support-tickets.support-ticket-file') }}</label>
    <div class="col-sm-10">
        <div class="row">
            <div class="col-sm-8">
                <input type="file" accept="image/x-png,image/gif,image/jpeg" class="form-control" name="images[]">
            </div>
            <div class="col-sm-4">
                <a class="btn btn-default add-file">{{ trans('support-tickets.support-ticket-add-file') }}</a>
            </div>
        </div>
        <div class="file-row"></div>

        <div class="row">
            <div class="col-sm-4">
                <?php
                if(isset($ticket) && $ticket->images) {
                    foreach($ticket->images as $image){
                ?>
                <img src="{{ Storage::disk('qiniu')->getDriver()->downloadUrl($image) . '?imageView2/2/w/200/h/200' }}" />
                <?php
                    }
                }
                ?>
            </div>
        </div>
    </div>
</div>

<div class="form-group">
    <div class="col-sm-offset-2 col-sm-10">
        <button type="button" class="ivu-btn ivu-btn-primary submit-button">{{ trans('support-tickets.submit') }}</button>
    </div>
</div>

@section('js')
    <script>
        $(function () {
            $(".add-file").click(function () {
                var html = '' +
                    '<div class="row" style="margin-top: 10px;">' +
                        '<div class="col-sm-8">' +
                            '<input type="file" accept="image/x-png,image/gif,image/jpeg" class="form-control" name="images[]">' +
                        '</div>' +
                        '<div class="col-sm-4">' +
                            '<a class="btn btn-default remove-file">{{ trans('support-tickets.support-ticket-remove-file') }}</a>' +
                        '</div>' +
                    '</div>';
                $(html).appendTo($('.file-row'));
                $(".remove-file").click(function(){
                    $(this).parent().parent().remove();
                });
            });

            $(".remove-file").click(function(){
                $(this).parent().parent().remove();
            });

            $(".category").change(function () {
                var val = $(this).val();

                $.get("choose-category/" + val,function(data,status){
                    if (data) {
                        var html = '';
                        for (i=0; i < data.length; i++) {
                            html += "<option value='"+data[i]+"'>"+data[i]+"</option>";
                        }
                        $('.sub_category-div').css('display', 'block');
                        $('.sub_category').append(html);
                    } else {
                        $('.sub_category-div').css('display', 'none');
                        $('.sub_category').empty();
                    }
                });
            })

            $('.submit-button').click(function () {
                //$(this).attr('disabled', 'disabled');

               //增加条目‘订单号’，‘追踪号’，‘流水号’。
                // 其中前两项，在‘加急发货’，‘物流异常’，‘错发/破损’时可用，为二选一必填项；
                // ‘流水号’在‘财务问题’可用，为必填项。

                var catgory = $(".category").val();
                    order_number = $("#order_number").val();
                    tracking_number =$("#tracking_number").val();
                    serial_number =$("#serial_number").val();
                    content = $("#content").val();

                if (catgory == '') {
                    alert('请选择分类');
                    return false;

                }

                if (catgory == '加急发货' || catgory == '物流异常' || catgory == '错发、破损') {
                    if (tracking_number == '' && order_number == '') {
                        alert ('请输入订单号或者追踪号');
                        return false;
                    }
                }

                if (catgory == '财务问题') {
                    if (serial_number == '') {
                        alert ('请输入流水号');
                        return false;
                    }
                }

                if (content == '') {
                    alert ('请输入内容');
                    return false;
                }

                $('#create-form').submit();
            });
        });
    </script>
@endsection