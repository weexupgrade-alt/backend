@extends('layouts.return')

@section('css')
<style>
.ant-tabs-tab a {
    color:rgba(0, 0, 0, 0.65);
}
.ant-tabs-tab-active a {
    color: #1890ff;
}
</style>
@endsection

@section('content')
    @component('components.content-page', ['title' => '异常货物处理'])
        @slot('headerfooter')
        <div class="ant-tabs ant-tabs-top ant-pro-page-header-wrap-tabs ant-tabs-line">
            <div role="tablist" class="ant-tabs-bar ant-tabs-top-bar">
                <div class="ant-tabs-nav-container">
                    <div class="ant-tabs-nav-wrap">
                        <div class="ant-tabs-nav-scroll">
                            <div class="ant-tabs-nav ant-tabs-nav-animated">
                                <div>
                                    <div class="ant-tabs-tab @if($state == 'waiting_for_process') ant-tabs-tab-active @endif">
                                        <a href="{{ route('return-plan.errors.index', ['state' => 'waiting_for_process']) }}">等待处理</a>
                                    </div>
                                    <div class="ant-tabs-tab @if($state == 'finished') ant-tabs-tab-active @endif">
                                        <a href="{{ route('return-plan.errors.index', ['state' => 'finished']) }}">已处理</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @endslot

        @component('components.box')
            @component('partials.resource-list-table', [
                'resources' => $errors,
                'columns' => [
                    [
                        'title' => 'Tracking',
                        'render' => function($item) {
                            return $item->tracking;
                        }
                    ],
                    [
                        'title' => '条码',
                        'key' => 'barcode'
                    ],
                    [
                        'title' => '数量',
                        'key' => 'count'
                    ],
                    [
                        'title' => '操作',
                        'html' => true,
                        'render' => function($item) {
                            return view('return-plan.errors.actions', compact('item'));
                        }
                    ]
                ]
            ])
            @endcomponent
            @include('components.paginate', ['resource' => $errors])
        @endcomponent
    @endcomponent
@endsection

@section('js')
<script>
    $(function () {
        $(".change-barcode").click(function (e) {
            var link = $(this);
            var submitable = link.data('submitable');

            if (submitable) {
                return true;
            }

            bootbox.prompt('请输入新条码', function(data) {
                if (data && data.length > 0) {
                    var href = link.attr('href');
                    var newHref = href.replace('newBarcode', data);
                    link.data('submitable', true);
                    link.attr('href', newHref);

                    link.click();
                }
            });

            return false;
        });
    });

</script>
@endsection