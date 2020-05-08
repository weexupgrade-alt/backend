<div class="ant-card boxing-content-card">
    <div class="ant-card-body">
        <div class="ant-descriptions app-descriptions ant-descriptions-middle ant-descriptions-bordered">
            <div class="ant-descriptions-view">
                <table>
                    <tbody>
                        @foreach($attributes as $key => $value)
                        <?php
                        $item = [];
                        if(is_integer($key)) {
                            $item['key'] = $value;
                            $item['value'] = $instance->getAttribute($value);
                        }else {
                            $item['key'] = $key;
                            $item['value'] = $value;
                        }

                        $item['key'] = __('validation.attributes.' . $item['key']);
                        ?>
                        <tr class="ant-descriptions-row">
                            <th class="ant-descriptions-item-label ant-descriptions-item-colon">{{ $item['key'] }}</th>
                            <td class="ant-descriptions-item-content">
                                @if($key == 'image')
                                    {!! $item['value'] !!}
                                @else
                                    {{ $item['value'] }}
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>