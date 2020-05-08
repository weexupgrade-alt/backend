@extends('layouts.admin')

@section('content')
<warehouse-put-away-page></warehouse-put-away-page>
@endsection

@section('js')
<script type="text/x-template" id="warehouse-put-away-page-template">
    @component('components.content-page', ['title' =>'上架'])
        @component('components.box')
        @if(!is_null($items))
        <form class="form-inline" style="margin-bottom: 10px;"
              action="{{ route('admin.bulk-warehouse-entries.items-check', $warehouseEntry->id) }}" method="post">
            {{ csrf_field() }}

            @component('partials.resource-list-table', [
                'resources' => $items,
                'columns' => [
                    [
                        'title' => __('warehouse-entries.asn-code'),
                        'render' => function($item) {
                            return $item->box->entry->entryId;
                        }
                    ],
                    [
                        'title' => __('commodities.barcode'),
                        'render' => function($item) {
                            return $item->commodity->barCode;
                        }
                    ],
                    [
                        'title' => 'SKU',
                        'render' => function($item) {
                            return $item->commodity->SKU;
                        }
                    ],
                    [
                        'title' => __('attributes.commodity-count'),
                        'render' => function($item) {
                            return $item->count;
                        }
                    ],
                    [
                        'title' => __('attributes.mounted_count'),
                        'key' => 'mounted_count'
                    ],
                    [
                        'title' => '实到／应到',
                        'html' => true,
                        'render' => function($item) {
                            return "<input type='text' name='arrive_count[$item->id]' style='width:25px' value='$item->count' /> / " . $item->count ;
                        }
                    ],
                ]
            ])
            @endcomponent
            <div class="form-group">
                <button class="btn btn-primary">{{ __('actions.save') }}</button>
            </div>
            </form>
        @elseif($searched)
        无查询结果
        @endif

        @endcomponent

        @endcomponent

    </script>

<script>
    Vue.component('warehouse-put-away-page', {
        template: '#warehouse-put-away-page-template',
        data: function() {
            return {
                putAwayWarehouseEntryId: null,
            }
        },
        methods: {
            close: function() {
                this.closeShowWarehouseEntry();
            },
            putAwayWarehouseEntry: function(id) {
                this.putAwayWarehouseEntryId = id;
            },
            closeShowWarehouseEntry: function() {
                this.putAwayWarehouseEntryId = null;
            },
        },
        computed: {
            showModal: function() {
                return !!this.putAwayWarehouseEntryId;
            }
        }
    });
</script>
@endsection