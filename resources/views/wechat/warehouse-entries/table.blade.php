<div class="table-responsive">
    <table class="table table-striped table-bordered">
        <thead>
        <tr>
            <th>{{ trans('warehouse-entries.asn-code')  }}</th>
            <th>计划数量</th>
            <th>实到数量</th>
            <th>{{ trans('warehouse-entries.shipping-order-number') }}</th>
            <th>{{ trans('warehouse-entries.note') }}</th>
            <th>状态</th>


        </tr>
        </thead>
        <tbody>
        @foreach($resources AS $item)
            <tr>
                <td>{{ $item->entryId }}</td>
                <td>{{ $item->totalItemsCount }}</td>
                <td>{{ $item->totalItemsRealCount }}</td>
                <td>{{ $item->trackingNumber }}</td>
                <td>{{ str_limit($item->remark, 75)}}</td>
                <td>
                    <?php
                        switch ($item->state) {
                            case "shipping":
                                return "未收货";
                                break;
                            case "on_shelves":
                                return "已上架";
                                break;
                            case "deleted":
                                return "已删除";
                                break;
                            default:
                                return "未收货";
                                break;
                        }
                    ?>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>