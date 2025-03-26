## 1. 在 config/services.php 中增加 robot 配置

存放 robot server 的配置参数：

1. server_uri/机器人服务器接口地址
2. basic_token/基础 token 用于获取 token
3. api_for_robot_token/对机器人服务器开放的对外接口所需的 token

## 2. 创建 RobotService 处理和机器人数据交换的基础功能

### service 路径

App\Services\Robot\RobotService

### service 提供的方法

1. request：向 robot server 发起请求
    - 转换数据
    - 请求
    - 返回结果

3. orderJob 发起「拣货/打包」作业请求

4. putawayJob 发起「上架/补货」作业请求

5. getAccessToken 从机器人服务器获取 accessToken

6. recordRequestAction 请求日志记录

### service 调用方法

#### 直接调用

为了方便编写集成测试时进行 mock，将 RobotService 注册为单例模式

在代码中任何地方：

```php
use App\Services\External\Robot\RobotService;

...

$data = [
    // 根据业务构造请求参数, service 类回自动转换成 xml,并返回 array 格式的数据
];

// 发起「补货/上架」作业相关请求
$robotService = app('robotService');
$robotService->putawayJob($data);

// 发起「拣货/打包」作业相关请求
$robotService->orderJob($data);
```

#### 间接调用

为了方便系统调用（对实际业务隐藏实现细节），针对具体的两大类业务分别封装了不同的 service

1. app/Services/Robot/RobotOrderJobService.php
2. app/Services/Robot/RobotPutawayService.php

调用示例：

```php
use App\Services\External\Robot\RobotOrderJobService;

...

// 创建 RobotPutawayService 实例
$robotPutawayService = new RobotPutawayService();

$putawayData = [
    // 根据 reqeustData 构造 putawayData
];

// 新建 putawayJob
$robotPutawayService->new($putawayData);
```

## 3. 对 robot server 开放的接口

### controller 路径

App\Http\Controller\Api\Robot\RobotController

### controller 提供的方法

1. putawayJobRequest/上架任务请求
    
    路由：api/robot/putawayJobRequest

2. putawayJobResult/上架任务结果「回调」
    
    路由：api/robot/putawayJobResult

3. orderJobResult/拣货/打包作业结果「回调」

    路由：api/robot/orderJobResult

### 对外接口调用方式

```shell
'Authorization' => 'Bearer ssdfsdfsdkljkldsfj342ssdfkjsldf',
'CONTENT_TYPE' => 'application/xml'
```
