@extends('layouts.user-login')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading">{{ __('会员注册') }}</div>
                <div class="panel-body">
                    <form class="form-horizontal" role="form" method="POST" onsubmit="return checkCode()" action="{{ route('register') }}">
                        {{ csrf_field() }}

                        <div class="form-group{{ $errors->has('username') ? ' has-error' : '' }}">
                            <label for="username" class="col-md-4 control-label"> {{ __('用户名') }}</label>

                            <div class="col-md-6">
                                <input id="username" type="text" class="form-control" name="username" value="{{ old('username') }}" required autofocus>

                                @if ($errors->has('username'))
                                    <span class="help-block">
                                        <strong>{{ $errors->first('username') }}</strong>
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div class="form-group{{ $errors->has('password') ? ' has-error' : '' }}">
                            <label for="password" class="col-md-4 control-label">{{ __('密码') }}</label>

                            <div class="col-md-6">
                                <input id="password" type="password" class="form-control" name="password" required>

                                @if ($errors->has('password'))
                                    <span class="help-block">
                                        <strong>{{ $errors->first('password') }}</strong>
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="password-confirm" class="col-md-4 control-label">{{ __('确认密码') }}</label>

                            <div class="col-md-6">
                                <input id="password-confirm" type="password" class="form-control" name="password_confirmation" required>
                            </div>
                        </div>

                        <div class="form-group{{ $errors->has('name') ? ' has-error' : '' }}">
                            <label for="name" class="col-md-4 control-label">{{ __('姓名／公司名') }}</label>

                            <div class="col-md-6">
                                <input id="name" type="text" class="form-control" name="name" value="{{ old('name') }}" required>

                                @if ($errors->has('name'))
                                    <span class="help-block">
                                        <strong>{{ $errors->first('name') }}</strong>
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div class="form-group{{ $errors->has('email') ? ' has-error' : '' }}">
                            <label for="email" class="col-md-4 control-label">E-Mail</label>

                            <div class="col-md-6">
                                <input id="email" type="email" class="form-control" name="email" value="{{ old('email') }}" required>

                                @if ($errors->has('email'))
                                    <span class="help-block">
                                        <strong>{{ $errors->first('email') }}</strong>
                                    </span>
                                @endif
                            </div>
                        </div>


                        <div class="form-group{{ $errors->has('phone') ? ' has-error' : '' }}">
                            <label for="phone" class="col-md-4 control-label">{{ __('电话') }}</label>

                            <div class="col-md-6">
                                <input id="phone" type="text" class="form-control" name="phone" value="{{ old('phone') }}" required>

                                @if ($errors->has('phone'))
                                    <span class="help-block">
                                        <strong>{{ $errors->first('phone') }}</strong>
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div class="form-group{{ $errors->has('mobile') ? ' has-error' : '' }}">
                            <label for="mobile" class="col-md-4 control-label">{{ __('手机') }}</label>
                            @php
                            $countryCodes = json_decode('[{"en":"Angola","zh_CN":"安哥拉","code":"244"},{"en":"Afghanistan","zh_CN":"阿富汗","code":"93"},{"en":"Albania","zh_CN":"阿尔巴尼亚","code":"335"},{"en":"Algeria","zh_CN":"阿尔及利亚","code":"213"},{"en":"Andorra","zh_CN":"安道尔共和国","code":"376"},{"en":"Anguilla","zh_CN":"安圭拉岛","code":"1254"},{"en":"Antigua and Barbuda","zh_CN":"安提瓜和巴布达","code":"1268"},{"en":"Argentina","zh_CN":"阿根廷","code":"54"},{"en":"Armenia","zh_CN":"亚美尼亚","code":"374"},{"en":"Ascension","zh_CN":"阿森松","code":"247"},{"en":"Australia","zh_CN":"澳大利亚","code":"61"},{"en":"Austria","zh_CN":"奥地利","code":"43"},{"en":"Azerbaijan","zh_CN":"阿塞拜疆","code":"994"},{"en":"Bahamas","zh_CN":"巴哈马","code":"1242"},{"en":"Bahrain","zh_CN":"巴林","code":"973"},{"en":"Bangladesh","zh_CN":"孟加拉国","code":"880"},{"en":"Barbados","zh_CN":"巴巴多斯","code":"1246"},{"en":"Belarus","zh_CN":"白俄罗斯","code":"375"},{"en":"Belgium","zh_CN":"比利时","code":"32"},{"en":"Belize","zh_CN":"伯利兹","code":"501"},{"en":"Benin","zh_CN":"贝宁","code":"229"},{"en":"Bermuda Is","zh_CN":"百慕大群岛","code":"1441"},{"en":"Bolivia","zh_CN":"玻利维亚","code":"591"},{"en":"Botswana","zh_CN":"博茨瓦纳","code":"267"},{"en":"Brazil","zh_CN":"巴西","code":"55"},{"en":"Brunei","zh_CN":"文莱","code":"673"},{"en":"Bulgaria","zh_CN":"保加利亚","code":"359"},{"en":"Burkina Faso","zh_CN":"布基纳法索","code":"226"},{"en":"Burma","zh_CN":"缅甸","code":"95"},{"en":"Burundi","zh_CN":"布隆迪","code":"257"},{"en":"Cameroon","zh_CN":"喀麦隆","code":"237"},{"en":"Canada","zh_CN":"加拿大","code":"1"},{"en":"Cayman Is","zh_CN":"开曼群岛","code":"1345"},{"en":"Central African Republic","zh_CN":"中非共和国","code":"236"},{"en":"Chad","zh_CN":"乍得","code":"235"},{"en":"Chile","zh_CN":"智利","code":"56"},{"en":"China","zh_CN":"中国","code":"86"},{"en":"Colombia","zh_CN":"哥伦比亚","code":"57"},{"en":"Congo","zh_CN":"刚果","code":"242"},{"en":"Cook Is","zh_CN":"库克群岛","code":"682"},{"en":"Costa Rica","zh_CN":"哥斯达黎加","code":"506"},{"en":"Cuba","zh_CN":"古巴","code":"53"},{"en":"Cyprus","zh_CN":"塞浦路斯","code":"357"},{"en":"Czech Republic","zh_CN":"捷克","code":"420"},{"en":"Denmark","zh_CN":"丹麦","code":"45"},{"en":"Djibouti","zh_CN":"吉布提","code":"253"},{"en":"Dominica Rep","zh_CN":"多米尼加共和国","code":"1890"},{"en":"Ecuador","zh_CN":"厄瓜多尔","code":"593"},{"en":"Egypt","zh_CN":"埃及","code":"20"},{"en":"EI Salvador","zh_CN":"萨尔瓦多","code":"503"},{"en":"Estonia","zh_CN":"爱沙尼亚","code":"372"},{"en":"Ethiopia","zh_CN":"埃塞俄比亚","code":"251"},{"en":"Fiji","zh_CN":"斐济","code":"679"},{"en":"Finland","zh_CN":"芬兰","code":"358"},{"en":"France","zh_CN":"法国","code":"33"},{"en":"French Guiana","zh_CN":"法属圭亚那","code":"594"},{"en":"French Polynesia","zh_CN":"法属玻利尼西亚","code":"689"},{"en":"Gabon","zh_CN":"加蓬","code":"241"},{"en":"Gambia","zh_CN":"冈比亚","code":"220"},{"en":"Georgia","zh_CN":"格鲁吉亚","code":"995"},{"en":"Germany","zh_CN":"德国","code":"49"},{"en":"Ghana","zh_CN":"加纳","code":"233"},{"en":"Gibraltar","zh_CN":"直布罗陀","code":"350"},{"en":"Greece","zh_CN":"希腊","code":"30"},{"en":"Grenada","zh_CN":"格林纳达","code":"1809"},{"en":"Guam","zh_CN":"关岛","code":"1671"},{"en":"Guatemala","zh_CN":"危地马拉","code":"502"},{"en":"Guinea","zh_CN":"几内亚","code":"224"},{"en":"Guyana","zh_CN":"圭亚那","code":"592"},{"en":"Haiti","zh_CN":"海地","code":"509"},{"en":"Honduras","zh_CN":"洪都拉斯","code":"504"},{"en":"Hongkong","zh_CN":"香港","code":"852"},{"en":"Hungary","zh_CN":"匈牙利","code":"36"},{"en":"Iceland","zh_CN":"冰岛","code":"354"},{"en":"India","zh_CN":"印度","code":"91"},{"en":"Indonesia","zh_CN":"印度尼西亚","code":"62"},{"en":"Iran","zh_CN":"伊朗","code":"98"},{"en":"Iraq","zh_CN":"伊拉克","code":"964"},{"en":"Ireland","zh_CN":"爱尔兰","code":"353"},{"en":"Israel","zh_CN":"以色列","code":"972"},{"en":"Italy","zh_CN":"意大利","code":"39"},{"en":"Ivory Coast","zh_CN":"科特迪瓦","code":"225"},{"en":"Jamaica","zh_CN":"牙买加","code":"1876"},{"en":"Japan","zh_CN":"日本","code":"81"},{"en":"Jordan","zh_CN":"约旦","code":"962"},{"en":"Kampuchea (Cambodia)","zh_CN":"柬埔寨","code":"855"},{"en":"Kazakstan","zh_CN":"哈萨克斯坦","code":"327"},{"en":"Kenya","zh_CN":"肯尼亚","code":"254"},{"en":"Korea","zh_CN":"韩国","code":"82"},{"en":"Kuwait","zh_CN":"科威特","code":"965"},{"en":"Kyrgyzstan","zh_CN":"吉尔吉斯坦","code":"331"},{"en":"Laos","zh_CN":"老挝","code":"856"},{"en":"Latvia","zh_CN":"拉脱维亚","code":"371"},{"en":"Lebanon","zh_CN":"黎巴嫩","code":"961"},{"en":"Lesotho","zh_CN":"莱索托","code":"266"},{"en":"Liberia","zh_CN":"利比里亚","code":"231"},{"en":"Libya","zh_CN":"利比亚","code":"218"},{"en":"Liechtenstein","zh_CN":"列支敦士登","code":"423"},{"en":"Lithuania","zh_CN":"立陶宛","code":"370"},{"en":"Luxembourg","zh_CN":"卢森堡","code":"352"},{"en":"Macao","zh_CN":"澳门","code":"853"},{"en":"Madagascar","zh_CN":"马达加斯加","code":"261"},{"en":"Malawi","zh_CN":"马拉维","code":"265"},{"en":"Malaysia","zh_CN":"马来西亚","code":"60"},{"en":"Maldives","zh_CN":"马尔代夫","code":"960"},{"en":"Mali","zh_CN":"马里","code":"223"},{"en":"Malta","zh_CN":"马耳他","code":"356"},{"en":"Mariana Is","zh_CN":"马里亚那群岛","code":"1670"},{"en":"Martinique","zh_CN":"马提尼克","code":"596"},{"en":"Mauritius","zh_CN":"毛里求斯","code":"230"},{"en":"Mexico","zh_CN":"墨西哥","code":"52"},{"en":"Moldova","zh_CN":"摩尔多瓦","code":"373"},{"en":"Monaco","zh_CN":"摩纳哥","code":"377"},{"en":"Mongolia","zh_CN":"蒙古","code":"976"},{"en":"Montserrat Is","zh_CN":"蒙特塞拉特岛","code":"1664"},{"en":"Morocco","zh_CN":"摩洛哥","code":"212"},{"en":"Mozambique","zh_CN":"莫桑比克","code":"258"},{"en":"Namibia","zh_CN":"纳米比亚","code":"264"},{"en":"Nauru","zh_CN":"瑙鲁","code":"674"},{"en":"Nepal","zh_CN":"尼泊尔","code":"977"},{"en":"Netheriands Antilles","zh_CN":"荷属安的列斯","code":"599"},{"en":"Netherlands","zh_CN":"荷兰","code":"31"},{"en":"New Zealand","zh_CN":"新西兰","code":"64"},{"en":"Nicaragua","zh_CN":"尼加拉瓜","code":"505"},{"en":"Niger","zh_CN":"尼日尔","code":"227"},{"en":"Nigeria","zh_CN":"尼日利亚","code":"234"},{"en":"North Korea","zh_CN":"朝鲜","code":"850"},{"en":"Norway","zh_CN":"挪威","code":"47"},{"en":"Oman","zh_CN":"阿曼","code":"968"},{"en":"Pakistan","zh_CN":"巴基斯坦","code":"92"},{"en":"Panama","zh_CN":"巴拿马","code":"507"},{"en":"Papua New Cuinea","zh_CN":"巴布亚新几内亚","code":"675"},{"en":"Paraguay","zh_CN":"巴拉圭","code":"595"},{"en":"Peru","zh_CN":"秘鲁","code":"51"},{"en":"Philippines","zh_CN":"菲律宾","code":"63"},{"en":"Poland","zh_CN":"波兰","code":"48"},{"en":"Portugal","zh_CN":"葡萄牙","code":"351"},{"en":"Puerto Rico","zh_CN":"波多黎各","code":"1787"},{"en":"Qatar","zh_CN":"卡塔尔","code":"974"},{"en":"Reunion","zh_CN":"留尼旺","code":"262"},{"en":"Romania","zh_CN":"罗马尼亚","code":"40"},{"en":"Russia","zh_CN":"俄罗斯","code":"7"},{"en":"Saint Lueia","zh_CN":"圣卢西亚","code":"1758"},{"en":"Saint Vincent","zh_CN":"圣文森特岛","code":"1784"},{"en":"Samoa Eastern","zh_CN":"东萨摩亚(美)","code":"684"},{"en":"Samoa Western","zh_CN":"西萨摩亚","code":"685"},{"en":"San Marino","zh_CN":"圣马力诺","code":"378"},{"en":"Sao Tome and Principe","zh_CN":"圣多美和普林西比","code":"239"},{"en":"Saudi Arabia","zh_CN":"沙特阿拉伯","code":"966"},{"en":"Senegal","zh_CN":"塞内加尔","code":"221"},{"en":"Seychelles","zh_CN":"塞舌尔","code":"248"},{"en":"Sierra Leone","zh_CN":"塞拉利昂","code":"232"},{"en":"Singapore","zh_CN":"新加坡","code":"65"},{"en":"Slovakia","zh_CN":"斯洛伐克","code":"421"},{"en":"Slovenia","zh_CN":"斯洛文尼亚","code":"386"},{"en":"Solomon Is","zh_CN":"所罗门群岛","code":"677"},{"en":"Somali","zh_CN":"索马里","code":"252"},{"en":"South Africa","zh_CN":"南非","code":"27"},{"en":"Spain","zh_CN":"西班牙","code":"34"},{"en":"SriLanka","zh_CN":"斯里兰卡","code":"94"},{"en":"St.Lucia","zh_CN":"圣卢西亚","code":"1758"},{"en":"St.Vincent","zh_CN":"圣文森特","code":"1784"},{"en":"Sudan","zh_CN":"苏丹","code":"249"},{"en":"Suriname","zh_CN":"苏里南","code":"597"},{"en":"Swaziland","zh_CN":"斯威士兰","code":"268"},{"en":"Sweden","zh_CN":"瑞典","code":"46"},{"en":"Switzerland","zh_CN":"瑞士","code":"41"},{"en":"Syria","zh_CN":"叙利亚","code":"963"},{"en":"Taiwan","zh_CN":"台湾省","code":"886"},{"en":"Tajikstan","zh_CN":"塔吉克斯坦","code":"992"},{"en":"Tanzania","zh_CN":"坦桑尼亚","code":"255"},{"en":"Thailand","zh_CN":"泰国","code":"66"},{"en":"Togo","zh_CN":"多哥","code":"228"},{"en":"Tonga","zh_CN":"汤加","code":"676"},{"en":"Trinidad and Tobago","zh_CN":"特立尼达和多巴哥","code":"1809"},{"en":"Tunisia","zh_CN":"突尼斯","code":"216"},{"en":"Turkey","zh_CN":"土耳其","code":"90"},{"en":"Turkmenistan","zh_CN":"土库曼斯坦","code":"993"},{"en":"Uganda","zh_CN":"乌干达","code":"256"},{"en":"Ukraine","zh_CN":"乌克兰","code":"380"},{"en":"United Arab Emirates","zh_CN":"阿拉伯联合酋长国","code":"971"},{"en":"United Kiongdom","zh_CN":"英国","code":"44"},{"en":"United States of America","zh_CN":"美国","code":"1"},{"en":"Uruguay","zh_CN":"乌拉圭","code":"598"},{"en":"Uzbekistan","zh_CN":"乌兹别克斯坦","code":"233"},{"en":"Venezuela","zh_CN":"委内瑞拉","code":"58"},{"en":"Vietnam","zh_CN":"越南","code":"84"},{"en":"Yemen","zh_CN":"也门","code":"967"},{"en":"Yugoslavia","zh_CN":"南斯拉夫","code":"381"},{"en":"Zimbabwe","zh_CN":"津巴布韦","code":"263"},{"en":"Zaire","zh_CN":"扎伊尔","code":"243"},{"en":"Zambia","zh_CN":"赞比亚","code":"260"}]');
                            $cookieLang = \Cookie::get('language') == "en" ? "en" : "zh_CN";
                            @endphp
                            <div class="col-md-3">
                                <select id="mobile_country_code" name="mobile_country_code" class="form-control">
                                    @foreach($countryCodes as $code)
                                    @if($code->code == 86)
                                        <option value="{{$code->code}}" selected>{{$code->$cookieLang}} +{{$code->code}}</option>
                                    @else
                                        <option value="{{$code->code}}">{{$code->$cookieLang}} +{{$code->code}}</option>
                                    @endif
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <input id="mobile" type="text" class="form-control" name="mobile" value="{{ old('mobile') }}" required>

                                @if ($errors->has('mobile'))
                                    <span class="help-block">
                                        <strong>{{ $errors->first('mobile') }}</strong>
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div class="form-group ">
                            <label for="mobile" class="col-md-4 control-label">{{ __('验证码') }}</label>

                            <div class="col-md-4">
                                <input id="sms_code" type="text" class="form-control" name="sms_code" value="" required>

                                @if ($errors->has('code-error'))
                                    <span class="help-block">
                                        <strong>{{ $errors->first('mobile') }}</strong>
                                    </span>
                                @endif
                            </div>
                            <input type="button" class="ant-btn ant-btn-primary" value="获取验证码"  onclick="sendSms(this, 60000);"/>

                            {{--<a class="ant-btn ant-btn-primary" id="get-sms-code" href="javascript::" "></a>--}}
                        </div>

                        <div class="form-group{{ $errors->has('address') ? ' has-error' : '' }}">
                            <label for="address" class="col-md-4 control-label">{{ __('地址') }}</label>

                            <div class="col-md-6">
                                <input id="address" type="text" class="form-control" name="address" value="{{ old('address') }}" required>

                                @if ($errors->has('address'))
                                    <span class="help-block">
                                        <strong>{{ $errors->first('address') }}</strong>
                                    </span>
                                @endif
                            </div>
                        </div>


                        <div class="form-group{{ $errors->has('address') ? ' has-error' : '' }}">
                            <label for="address" class="col-md-4 control-label">{{ __('是否有人推荐') }}</label>

                            <div class="col-md-6">
                                <input type="checkbox" id="has_recommend">
                            </div>
                        </div>


                        <div class="form-group{{ $errors->has('recommend_user_id') ? ' has-error' : '' }} recommend_user" style="display: none">
                            <label for="address" class="col-md-4 control-label">{{ __('推荐人id') }}*必须是数字</label>

                            <div class="col-md-6">
                                <input id="recommend_user_id" type="number" class="form-control" name="recommend_user_id" value="{{ old('recommend_user_id') }}" n>

                                @if ($errors->has('recommend_user_id'))
                                    <span class="help-block">
                                        <strong>{{ $errors->first('recommend_user_id') }}</strong>
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div class="form-group">
                            <div class="col-md-6 col-md-offset-4">
                                <button type="submit" class="ant-btn ant-btn-primary">
                                    {{ __('注册') }}
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@yield('js')
<script src="/js/jquery.min.js"></script>

<script>
        $(function () {
            $('#has_recommend').click(function () {
                    var status = $(this).prop('checked');
                    if (status) {
                        $('.recommend_user').css('display', 'block');
                        $('#recommend_user_id').attr('required', true)
                    } else {
                        $('.recommend_user').css('display', 'none');
                        $('#recommend_user_id').removeAttr('required')
                    }

            });

            $("#recommend_user_id").onblue(function () {
                var val = $("#recommend_user_id");

            });
        })

        function sendSms(obj, time) {
            obj.disabled = true;

            var countryCode = $("#mobile_country_code").val();
            var phone = $("#mobile").val();

            if (!countryCode) {
                countryCode = 86;
            }

            if (countryCode == 86 && phone.length != 11) {
                alert('国内手机号必须为11位');
                return false;
            }

            if (!isNaN(phone)) {
                $.get("/sms/send-sms/" + phone + "/" + countryCode ,function(data){
                    console.log(data);
                });
            }else {
                alert('请输入手机号');
                return false;
            }

            setTimeout(function() {
                var x = setInterval(function(){
                    time= time - 1000; //reduce each second
                    obj.value = "发送成功(" + (time/1000)%60 + ")";
                    if(time == 0){
                        clearInterval(x);
                        obj.value = "获取验证码";
                        obj.disabled = false;
                    }
                }, 1000);
            }, time - 60000);
        }

        function checkCode () {
            var phone = $("#mobile").val();
            var sms_code =  $("#sms_code").val();

            var flag = true;
            console.log("1--" + flag);
            $.ajax({
                type: "get",
                dataType: "json",
                async: false,//同步方式
                url: "/sms/checkcode/" + phone + "/" + sms_code,
                success: function(data){
                    if (data.status !== 1) {
                        flag = false;
                        console.log("2--" + flag);
                        alert(data.message);
                    }
                }
            });

            return flag;
        }
</script>
@endsection
