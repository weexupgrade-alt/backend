<p style="margin-top: 10px;">
    子账号登录地址(请复制)：<strong>{{ route('ram-login', ['account_id' => app('hash_id')->encode(\Auth::user()->id)]) }}</strong>
</p>