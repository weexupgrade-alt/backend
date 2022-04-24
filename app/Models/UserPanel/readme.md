此目录存放Model 是用户面板的表

因为 backend 和 user_panel 分属两个不同的数据库，这个开发和测试带来不变，所以创建对应的 model 以便在测试时能方便构造和读取数据。

模型中需要指定读取 user_panel 这个配置：

```php
protected $connection = "user_panel";
```
