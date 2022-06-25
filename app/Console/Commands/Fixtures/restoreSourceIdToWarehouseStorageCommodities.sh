#! /bin/bash

totalNum=10
loopNum=2

echo "totalNum" $totalNum
cd ../../../../
currDir=$(pwd)
echo $currDir

for ((i=0; i<totalNum; i+=loopNum))
do
    echo "count" $i $loopNum
    php artisan fixtures:RestoreSourceIdToWarehouseStorageCommodities  --limit=$loopNum
done
