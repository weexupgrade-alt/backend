<form class="form-horizontal" action={{ route('admin.support-tickets.compensate', ['id' => $ticket->id]) }} id="compensateForm" method="POST">

    {{ csrf_field() }}

    <div class="form-group">
        <label for="label" class="col-sm-2 control-label">赔付金额</label>
        <div class="col-sm-10">
            <div class="row">
                <div class="col-sm-8">
                    <input type="text" class="form-control" id="money" name="money">
                </div>
            </div>

        </div>
    </div>

    <div class="form-group">
        <div class="col-sm-offset-2 col-sm-10">
            <a class="btn btn-primary"  data-confirm="确定赔付吗？" href="javascript:submitform()">
                确定
            </a>
        </div>
    </div>

</form>
<script>
    $(function () {
//        $(".btn").click(function () {
////            $("#compensateForm").submit();
//            //alert($(this).data('confirm'));
//        })


    });

    function submitform() {
        var money = $("#money").val();
        if (isNaN(money)) {
            alert('请输入正确的赔付金额');
            return false;
        }
        if (money <= 0) {
            alert('请输入正确的赔付金额');
            return false;
        }

        $("#compensateForm").submit();
    }
</script>