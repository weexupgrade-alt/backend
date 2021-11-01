### 最小化docker启动

在这里配置了 nginx / php-fpm / postgres / redis ，已满足系统的最小化启动需求

注意，.env 中，需要对应的修改 redis 和 db 的host:

```env
REDIS_HOST=redis
DB_HOST=db
```
