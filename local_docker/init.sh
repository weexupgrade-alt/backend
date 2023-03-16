#!/bin/bash
echo "环境检查..."
if [[ ! -e ".env" ]]; then
    echo "配置文件不存在，请创建"
    exit 1
fi
source .env
if [ ! -d $DATA_DIR ]; then
    echo "创建数据目录 $DATA_DIR"
    mkdir -p $DATA_DIR
fi
if [ -z "$(ls -A $DATA_DIR)" ]; then
    echo "数据目录不为空，请清空后运行初始化脚本"
    exit 1
fi
echo "启动docker..."
docker-compose -f docker-compose.yml up -d
wait

RETRY=0
STEP=0
LASTSERVICE="nginx"

while true; do
    if [[ $RETRY -gt 100 ]]; then
        echo "等待时间过长，自动退出脚本"
        exit 1
    fi
    if [[ `docker-compose ps --status running -q $LASTSERVICE` != "" ]]; then
        if [ $? -eq 0 ]; then
            case "$STEP" in
                0)
                    echo "composer install"
                    docker exec -i zipto_php composer install
                    wait
                    ((STEP++))
                    ;;
                1)
                    if [[ `echo "SELECT 1 FROM pg_database WHERE datname='zipto'"|docker exec -i zipto-db psql -U postgres|sed -n 3p ` -eq 1 ]]; then
                        ((STEP++))
                    else
                        echo "等待docker完全启动(${RETRY}0秒)..."
                        ((RETRY++))
                        sleep 10
                    fi
                    ;;
                2)
                    echo "初始化zipto_php表结构"
                    docker exec -i zipto_php php artisan migrate
                    wait
                    ((STEP++))
                    ;;
                3)
                    echo $?
                    echo "初始化dispatch_php表结构"
                    docker exec -i dispatch_php php artisan migrate
                    wait
                    ((STEP++))
                    ;;
                4)
                    echo "创建user_panel数据库"
                    echo "create database user_panel;" | docker exec -i zipto-db psql -U postgres
                    wait
                    ((STEP++))
                    ;;
                5)
                    echo "重启user_panel"
                    docker-compose -f docker-compose.yml restart
                    wait
                    ((STEP++))
                    ;;
                6)
                    echo "等待user_panel初始化表结构..."
                    if [[ `echo "select count(*) from information_schema.tables where table_type = 'BASE TABLE' and table_schema = 'public'"|docker exec -i zipto-db psql -U postgres -d user_panel|sed -n 3p` -eq 17 ]]; then
                        ((STEP++))
                    else
                        ((RETRY++))
                        sleep 10
                    fi
                    ;;
                7)
                    echo "填充基础数据"
                    docker exec -i zipto_php php artisan db:seed --class=LocalSeeder
                    wait
                    ((STEP++))
                    ;;
                8)
                    echo "初始化大宗储位..."
                    docker exec -i zipto_php php artisan manuals:init:warehouse --step=4 --save=1
                    wait
                    docker exec -i zipto_php php artisan manuals:init:warehouse --step=5 --save=1
                    wait
                    docker exec -i zipto_php php artisan manuals:init:warehouse --step=6 --save=1
                    wait
                    docker exec -i zipto_php php artisan manuals:init:warehouse --step=7 --save=1
                    wait
                    ((STEP++))
                    ;;
                9)
                    echo "同步dispatch_php"
                    docker exec -i dispatch_php php artisan sync:backend
                    wait
                    ((STEP++))
                    ;;
                10)
                    echo "初始化成功！"
                    exit
                    ;;
                *)
                    echo "脚本错误"
                    exit 1
            esac
        else
            wait
        fi
    else
        wait
        ((RETRY++))
    fi
done
