@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{ trans('support-tickets.new-support-ticket') }}
        @endslot

        @component('components.box')
        <div class="ant-card" style="height: 100%;">
            <div class="ant-card-body" style="padding: 20px;">
                <div class="nav-tabs-custom">
                    <div class="tab-content clearfix">
                        <div class="tab-pane active" id="createSupportTicket">
                            <form method="POST" action="{{ route('home.support-tickets.store') }}" id="create-form" class="form-horizontal" enctype="multipart/form-data">
                                @include('home.support-tickets.form')
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function() {
            $('.submit-button').click(function () {
                $(this).attr('disabled', 'disabled');
                $('#create-form').submit();
            });
        })
    </script>
@endsection