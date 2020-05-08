<?php
$class = $class ?? '';
?>
<div class="table-responsive">
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead {{$class}}">
            <tr>
                @foreach($columns as $column)
                    <th>{{ $column['title'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="ant-table-tbody {{$class}}">
            <tr>
                @foreach($columns as $column)
                    @if(!isset($column['show']) || (isset($column['show']) && call_user_func($column['show'])))
                        @if(isset($column['key']))
                            <td>{{ $resource->getAttribute($column['key']) }}</td>
                        @elseif(isset($column['html']))
                            <td>{!! call_user_func($column['render'], $resource) !!}</td>
                        @else
                            <td>{{ call_user_func($column['render'], $resource) }}</td>
                        @endif
                    @endif
                @endforeach
            </tr>
        </tbody>
    </table>
</div>
