#! /bin/bash

totalNum=1000
loopNum=100
totalNum=$((totalNum+10)) #运行时间内可能又有新数据
phpImage="zipto_php"

echo "totalNum" $totalNum
cd ../../../../
currDir=$(pwd)
echo $currDir

for ((i=0; i<totalNum; i+=loopNum))
do
    echo "offset" $i $loopNum
    docker exec $phpImage php artisan refresh:bulk-outbound-order-caches --offset=$i --limit=$loopNum
done
