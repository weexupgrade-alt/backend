@extends('layouts.home')

@section('content')
    <warehouse-list></warehouse-list>
@endsection

@section('js')
    <script type="text/x-template" id="warehouse-list-template">
        @component('components.content-page')
        @slot('title')
        {{ trans('warehouse-entries.my-intake-orders') }}
        @endslot

        @component('components.box')
        <form class="form-inline" style="margin-bottom: 10px;">
            <div class="form-group">
                <input type="text" class="form-control" placeholder="{{ trans('warehouse-entries.asn-code') }}"
                       name="entryId" value="{{ $entryId }}">
            </div>
            <input type="hidden" value="commit" name="commit"/>
            <div class="form-group">
                <button class="btn btn-primary">{{ trans('warehouse-entries.search') }}</button>
            </div>
        </form>

        <div class="nav-tabs-custom">
            <ul class="nav nav-tabs">
                <li role="presentation" @if($state == 'shipping') class="active" @endif>
                    <a href="{{ route($routeNameSpace . '.index', ['state' => 'shipping', 'entryId' => $entryId]) }}">{{ trans('warehouse-entries.unchecked') }}
                        ({{ $shippingCount }})</a>
                </li>
                <li role="presentation" @if($state == 'on_shelves') class="active" @endif>
                    <a href="{{ route($routeNameSpace . '.index', ['state' => 'on_shelves', 'entryId' => $entryId]) }}">{{ trans('warehouse-entries.checked') }}
                        ({{ $onShelvesCount }})</a>
                </li>
                <li role="presentation" @if($state == 'deleted') class="active" @endif>
                    <a href="{{ route($routeNameSpace . '.index', ['state' => 'deleted', 'entryId' => $entryId]) }}">{{ trans('warehouse-entries.deleted') }}
                        ({{ $deletedCount }})</a>
                </li>
            </ul>
        </div>

        @component('partials.resource-list-table', [
          'resources' => $resources,
          'columns' => [
                [
                    'title' => trans('warehouse-entries.asn-code'),
                    'key' => 'entryId'
                ],
                [
                    'title' => '计划数量',
                    'html' => true,
                    'render' => function($item) {
                      $url = route('home.warehouse-entries.detail', $item);
                      return "<a target='_blank' href= '{$url}'>$item->totalItemsCount</a>";
                    }
                ],
                [
                    'title' => '实到数量',
                    'html' => true,
                    'render' => function($item) {
                      $url = route('home.warehouse-entries.detail', $item);
                      return "<a target='_blank' href= '{$url}'>$item->totalItemsRealCount</a>";
                    }
                ],
                [
                    'title' => trans('warehouse-entries.shipping-order-number'),
                    'key' => 'trackingNumber'
                ],
                [
                    'title' => trans('warehouse-entries.note'),
                    'width' => '300px',
                    'render' => function($item) {
                        return str_limit($item->remark, 75);
                    }
                ],
                [
                    'title' => trans('app.operation'),
                    'html' => true,
                    'render' => function($item) {
                      return view('home.warehouse-entries.actions', ['item' => $item]);
                    }
                ]
            ]
         ])
        @endcomponent
        @include('components.paginate', ['resource' => $resources])
        @endcomponent
        <Modal
                v-model="showModal"
                title="{{trans('warehouse-entries.intake-order-detail')}}"
                @on-ok="close"
                @on-cancel="close"
                @input="input"
        >
            <warehouse-entry-detail
                    :id="showWarehouseEntryId"
                    v-if="showModal"
                    loading-path="{{ route($routeNameSpace . '.show', ['id' => 'itemId']) }}"
            ></warehouse-entry-detail>
        </Modal>
        @endcomponent
    </script>

    <script>
        Vue.component('warehouse-list', {
            template: '#warehouse-list-template',
            data: function () {
                return {
                    showWarehouseEntryId: null,
                }
            },
            methods: {
                input: function (val) {
                    if (!val) {
                        this.showWarehouseEntryId = null;
                    }
                },
                close: function () {
                    this.closeShowWarehouseEntry();
                },
                showWarehouseEntry: function (id) {
                    this.showWarehouseEntryId = id;
                },
                closeShowWarehouseEntry: function () {
                    this.showWarehouseEntryId = null;
                },
                deleteEntry: function () {
                    this.$Modal.confirm({});
                },
            },
            computed: {
                showModal: function () {
                    return !!this.showWarehouseEntryId;
                }
            }
        })


    </script>
@endsection
