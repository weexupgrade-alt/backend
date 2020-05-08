@extends('layouts.admin')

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
<warehouse-list></warehouse-list>
@endsection

@section('js')
<script type="text/x-template" id="warehouse-list-template">
    @component('components.content-page', ['title' => __('menu.warehouse_entries')])
        @slot('headerfooter')
        <div class="ant-tabs ant-tabs-top ant-pro-page-header-wrap-tabs ant-tabs-line">
            <div role="tablist" class="ant-tabs-bar ant-tabs-top-bar">
                <div class="ant-tabs-nav-container">
                    <div class="ant-tabs-nav-wrap">
                        <div class="ant-tabs-nav-scroll">
                            <div class="ant-tabs-nav ant-tabs-nav-animated">
                                <div>
                                    <div class="ant-tabs-tab @if($state == 'shipping') ant-tabs-tab-active @endif">
                                        <a href="{{ route($routeNameSpace . '.index', ['state' => 'shipping', 'entryId' => $entryId, 'userId' => $userId]) }}">
                                            {{ __('warehouse-entries.unchecked') }} ({{ $shippingCount }})
                                        </a>
                                    </div>
                                    <div class="ant-tabs-tab @if($state == 'on_shelves') ant-tabs-tab-active @endif">
                                        <a href="{{ route($routeNameSpace . '.index', ['state' => 'on_shelves', 'entryId' => $entryId, 'userId' => $userId]) }}">
                                            {{ __('warehouse-entries.checked') }} ({{ $onShelvesCount }})
                                        </a>
                                    </div>
                                    <div class="ant-tabs-tab @if($state == 'deleted') ant-tabs-tab-active @endif">
                                        <a href="{{ route($routeNameSpace . '.index', ['state' => 'deleted', 'entryId' => $entryId]) }}">
                                            {{ __('warehouse-entries.deleted') }} ({{ $deletedCount }})
                                        </a>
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
            @include('components.search-form', [
                'fields' => [
                    [
                        'name' => __('attributes.user_id'),
                        'key' => 'userId',
                        'value' => $userId
                    ],
                    [
                        'name' => __('warehouse-entries.asn-code'),
                        'key' => 'entryId',
                        'value' => $entryId
                    ],
                    [
                        'type' => 'hidden',
                        'key' => 'state',
                        'value' => $state ?: null,
                    ]
                ]
            ])
            @component('partials.resource-list-table', [
                'resources' => $resources,
                'columns' => [
                    [
                        'title' => trans('warehouse-entries.asn-code'),
                        'key' => 'entryId'
                    ],
                    [
                        'title' => __('attributes.user_id'),
                        'key' => 'user_id',
                    ],
                    [
                        'title' => __('warehouse-entries.quantity'),
                        'key' => 'totalItemsCount',
                    ],
                    [
                        'title' => __('warehouse-entries.shipping-order-number'),
                        'key' => 'trackingNumber'
                    ],
                    [
                        'title' => __('warehouse-entries.shipping-method'),
                        'render' => function($item) {
                            $delivery = $item->delivery;
                            switch ($delivery) {
                                case 'air_shipping':
                                    return '空运';
                                case 'ocean_shipping':
                                    return '海运';
                                case 'express':
                                    return '快递';
                                default:
                                    return '';
                            }
                        }
                    ],
                    [
                        'title' => __('warehouse-entries.note'),
                        'width' => '300px',
                        'render' => function($item) {
                            return str_limit($item->remark, 75);
                        }
                    ],
                    [
                        'title' => __('outbound-orders.created-at'),
                        'key' => 'created_at',
                    ],
                    [
                        'title' => __('warehouse-entries.sender'),
                        'key' => 'sender'
                    ],
                    [
                        'title' => __('actions.actions'),
                        'html' => true,
                        'render' => function($item) {
                            return view('admin.warehouse-entries.actions', ['item' => $item]);
                        }
                    ]
                ]
            ])
            @endcomponent
            @include('components.paginate', ['resource' => $resources])
        @endcomponent
        <Modal
            v-model="showModal"
            title="{{ __('warehouse-entries.intake-order-detail') }}"
            @on-ok="close"
            @on-cancel="close"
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
    data: function() {
      return {
        showWarehouseEntryId: null,
      }
    },
    methods: {
      close: function() {
        this.closeShowWarehouseEntry();
      },
      showWarehouseEntry: function(id) {
        this.showWarehouseEntryId = id;
      },
      closeShowWarehouseEntry: function() {
        this.showWarehouseEntryId = null;
      },
      gotoPutAway: function(entryId) {
        var url = "{!! route($routeNameSpace . '.put-away', ['entryId' => 'entryItemId', 'commit' => 'commit']) !!}"
        window.open(decodeURI(url.replace('entryItemId', entryId)));
      },
    },
    computed: {
      showModal: function() {
        return !!this.showWarehouseEntryId;
      }
    }
  })
</script>
@endsection