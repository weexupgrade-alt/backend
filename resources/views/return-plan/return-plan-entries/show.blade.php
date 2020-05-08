@component('components.panel', ['title' => __('基本信息')])
    <div class="table-responsive">
        <table style="word-break:break-word;width:100%;">
            <thead class="ant-table-thead">
                <tr>
                    <th>卡车发货</th>
                    <th>箱数</th>
                    <th>发件人</th>
                    <th>备注</th>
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
    @component('components.panel', ['title' => __('箱子') . ($index + 1) . " Tracking: {$box->trackingNumber} 状态：" . __($box->state) ])
        @include('admin.return-plan-entries.box', ['box' => $box])
    @endcomponent
@endforeach
