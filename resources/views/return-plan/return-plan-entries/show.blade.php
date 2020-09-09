@component('components.panel', ['title' => __('return-plan-entries.basic-info')])
    <div class="table-responsive">
        <table style="word-break:break-word;width:100%;">
            <thead class="ant-table-thead">
                <tr>
                    <th>{{trans('return-plan-entries.truck-delivery')}}</th>
                    <th>{{trans('return-plan-entries.boxes_count')}}</th>
                    <th>{{trans('return-plan-entries.sender')}}</th>
                    <th>{{trans('return-plan-entries.note')}}</th>
                </tr>
            </thead>
            <tbody class="ant-table-tbody">
                <tr>
                    <td>{{ $entry->is_truck ? "YES" : "NO"}}</td>
                    <td>{{ $entry->boxes()->count() }}</td>
                    <td>{{ $entry->sender }}</td>
                    <td>{{ $entry->remark }}</td>
                </tr>
            </tbody>
        </table>
    </div>
@endcomponent

@foreach($entry->boxes as $index => $box)
    @component('components.panel', ['title' => __('return-plan-entries.box') . ($index + 1) . " Tracking: {$box->trackingNumber} " . __('return-plan-entries.state') . "：" . __($box->state) ])
        @include('admin.return-plan-entries.box', ['box' => $box])
    @endcomponent
@endforeach
