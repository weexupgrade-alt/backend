### 说明

在原先的构建文件 Dockerfile 中，从 php:8.0-fpm 开始，在安装一系列的软件，造成在没有缓存的情况下，从头到尾构建较慢，而且容易碰到网络问题构建失败

这里将安装一系列基础软件的过程提取出，作为一个基础镜像，放在： registry.cn-shanghai.aliyuncs.com/iannil/php80:base

构建命令：
```
// 进入当前目录：
docker build -t registry.cn-shanghai.aliyuncs.com/iannil/php80:base --platform linux/amd64 ./
```

后续的发布，在这个基础镜像上再构建，在没有缓存的情况下，可以有效减少碰到问题的概率，节约构建时间。
