#! /bin/bash

totalNum=5000
loopNum=20
totalNum=$((totalNum+10)) #运行时间内可能又有新数据
phpImage="docker exec zipto_php php"
#phpImage="php"

echo "totalNum" $totalNum
cd ../../../../
currDir=$(pwd)
echo $currDir

for ((i=0; i<totalNum; i+=loopNum))
do
    echo "offset" $i $loopNum
    $phpImage artisan ones:fixtures:add-warehouse-id-to-batch-outbound-orders --offset=$i --limit=$loopNum
done
