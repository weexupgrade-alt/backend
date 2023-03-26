## 命令规范

> 新增命令可以按照以下规范进行分类存放、命名，大家有好的规范及改进可以在这里更新

1. 分类存放

- 系统/sys：存放系统自动执行的命令，定时任务一类的。
- 手动/manuals：存放手动执行
- 一次性/ones：存放一次性执行的任务，定期进行清理

2. 命名

文件夹分组:业务分组:方法名
folder:group-name:function-name

示例：

命令：manuals:charge:check-charge-results
存放目录：app/Console/Commands/Manuals/Charge/CheckChargeResults.php

一次性命令，命名时加上六位年月日后缀，方便后期清理，例如：ones:handle-81923-bulk-order-out-20221116

3. 命令说明

代码中有从其他模块复制代码逻辑的，需要添加引用说明，每次执行前，确认来源代码逻辑是否发生变化，确保有变化时对命令进行响应调整。

4. 非系统执行的命令，增加运行环境确认，生产环境必须经过确认询问方可执行。

可以使用框架内置的 `ConfirmableTrait` 特性实现：

```php
...

use Illuminate\Console\ConfirmableTrait;

...

class FooBar extends Command
{
    ...
    
    use ConfirmableTrait;
    
    ...


    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

    ...

```

5. 涉及重要数据变动的命令，考虑增加「预执行功能」（通过日志输出预演执行结果，不对数据进行更新，加上指定参数以后才真正执行）
