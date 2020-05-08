@if(method_exists($resource, "appends"))
    {{ $resource->appends(request()->input())->links() }}
@endif