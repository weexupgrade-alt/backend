# zipto-backend

Zipto 至美通 后端接口 2.0

*前端需要启动 front-end 项目*

## 开始使用

1. cp .env.example .env
2. 修改.env
3. 参考 nginx.conf.example 配置nginx与hosts
4. composer install
5. php artisan migrate
6. php bin/laravels start

## 部署文档

* 1 切到需要部署的分支(一般是从master新建分支 合并测试代码)
* 2 更新分支
* 3 登录docker
   ```
   docker login --username=taiguangyin@iannil registry.cn-shanghai.aliyuncs.com
    ```
* 4 构建镜像
    ```
    docker build -t registry.cn-shanghai.aliyuncs.com/iannil/zipto:dev ./ 
    ```
* 5 推送镜像    
    ```
    docker push registry.cn-shanghai.aliyuncs.com/iannil/zipto:dev
    ```
* 6 部署: 到测试服务器下，cd /root/zipto  执行 depoly.sh   