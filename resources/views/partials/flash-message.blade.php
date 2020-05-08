@if (session()->has('message'))
    <div class="alter-container">
        <div class="alert alert-{{ session()->get('alert-class', 'info') }} alert-dismissible" style="border:none;border-radius:0px;">
            <button type="button" class="close" data-dismiss="alert" aria-hidden="true">×</button>
            {!! session('message') !!}
        </div>
    </div>
@endif

@if (isset($flushMessage))
    <div class="alter-container">
        <div class="alert alert-{{ isset($flushMessage['type']) ? $flushMessage['type'] : 'info' }} alert-dismissible" style="border:none;border-radius:0px;">
            <button type="button" class="close" data-dismiss="alert" aria-hidden="true">×</button>
            {!! $flushMessage['content'] !!}
        </div>
    </div>
@endif