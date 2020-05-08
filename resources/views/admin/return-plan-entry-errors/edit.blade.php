@extends('layouts.admin')

@push('css')
    <style>
        .thumb {
            height: 75px;
            border: 1px solid #000;
            margin: 10px 5px 0 0;
        }
    </style>
@endpush

@section('content')
    @component('components.content-page', ['title' => '拍照上传'])
        @component('components.box')
            <table class="table table-bordered table-striped">
                <thead>
                <tr>
                    <th>客户ID</th>
                    <th>退仓单号</th>
                    <th>扫瞄条码</th>
                    <th>数量</th>
                </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>{{ $error->user_id }}</td>
                        <td>{{ $error->tracking }}</td>
                        <td>{{ $error->barcode }}</td>
                        <td>{{ $error->count }}</td>
                    </tr>
                </tbody>
            </table>

            <div style="margin-top: 10px;"></div>

            <form action="{{ route('admin.return-plan-entry-errors.update', $error) }}" method="POST" enctype="multipart/form-data">
                {{ method_field('PATCH') }}
                {{ csrf_field() }}

                选择图片：<input type="file" id="files" name="photos[]" multiple accept="image/x-png,image/gif,image/jpeg" />
                <output id="list"></output>
                <div style="margin-top: 10px;"></div>

                <button class="btn btn-primary">提交</button>
            </form>


        @endcomponent
    @endcomponent
@endsection

@section('js')

    <script>
        function handleFileSelect(evt) {
            var files = evt.target.files; // FileList object
            document.getElementById('list').innerHTML = '';

            // Loop through the FileList and render image files as thumbnails.
            for (var i = 0, f; f = files[i]; i++) {

                // Only process image files.
                if (!f.type.match('image.*')) {
                    continue;
                }

                var reader = new FileReader();

                // Closure to capture the file information.
                reader.onload = (function(theFile) {
                    return function(e) {
                        // Render thumbnail.
                        var span = document.createElement('span');
                        span.innerHTML = ['<img class="thumb" src="', e.target.result,
                            '" title="', escape(theFile.name), '"/>'].join('');
                        document.getElementById('list').insertBefore(span, null);
                    };
                })(f);

                // Read in the image file as a data URL.
                reader.readAsDataURL(f);
            }
        }

        $(function () {
            document.getElementById('files').addEventListener('change', handleFileSelect, false);

        });
    </script>
@endsection
