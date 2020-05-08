@extends('layouts.wechat-home')

@section('content')

    @component('components.content-page')
        @slot('title')
        @endslot

        @component('components.box')
            <form class="form-inline" style="margin-bottom: 10px;">
                <select class="form-control" name="state" style="margin-bottom: 15px;">
                    <option value="draft" @if($state == 'draft') selected @endif>草稿</option>
                    <option value="confirmed" @if($state == 'confirmed') selected @endif>已确认</option>
                    <option value="checking" @if($state == 'checking') selected @endif>清点中</option>
                    <option value="checked" @if($state == 'checked') selected @endif>已清点</option>
                    <option value="deleted" @if($state == 'deleted') selected @endif>已删除</option>
                </select>

                <div class="form-group">
                    <input type="text" class="form-control" placeholder="{{ trans('return-plan-entries.asn-code') }}"
                           name="entryId" value="{{ $entryId }}">
                </div>
                <input type="hidden" value="commit" name="commit"/>
                <div class="form-group">
                    <button class="btn btn-primary">{{ trans('return-plan-entries.search') }}</button>
                </div>
            </form>
            @component('partials.resource-list-table', [
              'resources' => $resources,
              'columns' => [
                    [
                        'title' => trans('return-plan-entries.asn-code'),
                        'key' => 'entryId'
                    ],
                    [
                        'title' => trans('return-plan-entries.quantity'),
                        'key' => 'totalItemsCount'
                    ],
                   [
                        'title' => '状态',
                         'render' => function($item) {
                            switch ($item->state) {
                                case 'draft':
                                    return '草稿';
                                    break;
                                case 'confirmed':
                                    return '已确认';
                                    break;
                                case 'checking':
                                    return '清点中';
                                    break;
                                case 'checked':
                                    return '已清点';
                                    break;
                                case 'deleted':
                                    return '已删除';
                                    break;
                                 default:
                                    return '草稿';
                                    break;
                            }
                        }
                    ],
                    [
                        'title' => trans('return-plan-entries.note'),
                        'width' => '300px',
                        'render' => function($item) {
                            return str_limit($item->remark, 75);
                        }
                    ]
                ]
             ])
            @endcomponent
            @include('components.paginate', ['resource' => $resources])
        @endcomponent
    @endcomponent
@endsection



