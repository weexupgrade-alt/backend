## Docker 启动
因为当前至美通系统逐渐微服务化，开发时想要启动完整的服务链路比较复杂。
这里通过 docker 把所有服务集合到一起。

### 请求流程
首先要理解当前系统一个请求的流程大概是：
用户 -> 前端页面 -> 前端代理(负责向后端发请求) -> dispatch 请求分发服务 <-> backend业务后端 <-> user_panel 用户面板

**这对于了解系统如何运行，及调试各个部分非常重要**，解释如下：
- 1，用户访问页面
- 2，用户发起接口访问，请求会发送到前端代理，一个koa程序
- 3，koa把请求发送到dispatch
- 4, dispatch 把请求转发到 backend 
- 5，backend 根据业务需要，可能会调用 dispatch 或 user_panel 提供的接口

### 启动服务

**以下步骤有先后顺序要求，请严格按顺序执行**

1，laravel 项目常规操作：`clone 代码`；`cp .env.example .env`, 安装 composer 依赖。 Tip: 如果这里装不上或者有问题，可以在第4步启动容器后，进入 zipto_php 安装，容器里已经安装好了composer命令，以及代码目录和主机做好了映射。

2, 给 .env 配置 dispatch 及 user_panel 地址, 以及正确的数据库 和 Redis 地址：
```
USERPANEL_URI=http://user:8000
DISPATCHSERVICE_URI=http://nginx:9999
MESSAGE_SERVER_URI=http://message_server

# 要与 docker-composer.yml 中一致
DB_CONNECTION=pgsql
DB_HOST=db
DB_PORT=5432
DB_DATABASE=zipto
DB_USERNAME=postgres
DB_PASSWORD=964CFWwPC%WGo3MP

# 要与 docker-composer.yml 中一致
REDIS_HOST=redis
REDIS_PASSWORD=null
REDIS_PORT=6379
```

3，终端中进入 local_docker 目录, 复制一份 .env.example 为 .env, 注意，这里的. env 是 docker-compose 的环境配置;

4, 启动所有容器：`docker-compose up`

5, 进入 zipto_php 容器：`docker exec -it zipto_php bash`，运行 `php artisan migrate`，初始化表结构

6，进入 dispatch_php 容器：`docker exec -it dispatch_php bash`，运行 `php artisan migrate`，初始化表结构

7，因为 user_panel 不会自动创建数据库，需要连接一下 postgres 数据库(zipto_db容器)，手动创建一个名为 `user_panel` 的数据库： `create database user_panel;`

8，关闭所有容器，再重新启动，user_panel 会自动运行迁移文件，创建表结构

9, **先确认 user_panel 数据库，已经有表结构了**，然后进入 zipto_php 容器：`docker exec -it zipto_php bash`，填充基础数据：`php artisan db:seed --class=LocalSeeder`

**如果有报错：Target class [LocalSeeder] does not exist**, 解决办法： 先运行：`composer dump-autoload`，再执行：`php artisan db:seed --class=LocalSeeder`
参考：https://stackoverflow.com/questions/26143315/laravel-5-artisan-seed-reflectionexception-class-songstableseeder-does-not-e

10, 还是在zipto_php容器中，初始化大宗储位。因为第9步中填充的数据不包括大宗储位，需要运行 artisan 脚本来填充，依次运行以下脚本：

```
php artisan manuals:init:warehouse --step=4 --save=1
php artisan manuals:init:warehouse --step=5 --save=1
php artisan manuals:init:warehouse --step=6 --save=1
php artisan manuals:init:warehouse --step=7 --save=1
```

11, 进入 dispatch_php 容器：`docker exec -it dispatch_php bash`，运行 `php artisan sync:backend`，把前一步的基础数据填充到 dispatch 中

12, 初始化 message_server: 进入容器 `docker exec -it message_server bash` , 运行 `php artisan migrate`，初始化表结构

---
以上完成后，就有了一个干净的环境了，初始化管理员及用户的账号密码在：database/seeds/LocalSeeder.php 中
浏览器访问：http://localhost 即可打开系统


### 说明
这里用docker将所有的服务组合到一起，具体每个容器的配置，查看 docker-compose.yml 即可。
而每个服务的配置则参考几个env文件：
- frontend.env 前端
- user.env  用户面板
- dispatch.env dispatch
如果要修改容器配置，则需要 docker-composer.yml 和 对应的 xxx.env 一并修改。
如果要改端口，则本目录下的 nginx.conf 也需要修改

### 开箱即用的 backend
对于后端，多数情况下是在 backend 编写业务代码，所有这里 backend 的代码和容器里做了映射，在宿主机修改代码，自动和容器同步。


### 我想调试本地调试前端怎么办？
因为这里是把前端打包了，并不好调试。如果需要调试，在启动除了 frontend 之外所有容器的情况下，单独启动前端代码，把后端API配置到 
```
http://localhost:9999 #dispatch
或者
http://localhost:8888 #backend
```
具体参考前端的readme:  https://github.com/zipto/frontend-app

### 我想调试 dispatch / user_panel 怎么办
和上面类似，不启动对应的容器，单独把服务启动起来。在 backend 中改成我们独立启动的服务地址即可。

### 我想绕过 Dispatch 怎么办
如果新上手不熟悉系统，，或者有时调试需要，可以绕过 dispatch ，直接把请求发给 backend。
修改 frontend.env 配置，重启所有容器即可：
```
API_HOST=http://nginx:9999 # 9999 为 dispatch
API_HOST=http://nginx:8888 # 9999 为 backend
```

### 其他配置调整
#### 1，xdebug 
在 backend 的镜像：php80:base 中，已经加入了 xdebug , 默认配置已经弄好了，即：`xdebug.ini` 和 `error_reporting.ini`， 监听在9003端口，请根据需要自行调整。

#### 2，php.ini
php.ini 已经映射出来，如果要调整 php 的行为，也可以直接编辑当前目录下的 php.ini 文件，重启容器即可

#### 3，性能问题
如果全部启动容器后，碰到卡顿、容器异常关闭、进程重启等情况，可能是由于docker的资源限制，导致容器没有足够资源去运行。可以调整 docker 配置，把容器的资源限制调大，重启容器再看。

### 想要只启动 backend 怎么办？ （不建议）
b-version.yml 为之前的备份，启动一个最小的 backend 。
包含了 nginx / php-fpm / postgres / redis ，满足系统的最小化启动需求

### 前端有缓存怎么办
当前的架构下，前端会有缓存，导致的结果是：如果更新了前端镜像，可能还是呈现的老镜像的页面，按照如下步骤即可清理缓存：
- 1，执行 `docker-compose down` 关闭容器
- 2，运行 docker container prune ，确保容器都清理了；
- 3，删除数据卷 `docker volume rm local_docker_frontend_public` 启动容器

接着正常启动容器就行了
