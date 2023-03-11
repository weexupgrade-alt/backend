#! /bin/bash

totalNum=1

echo "totalNum" $totalNum
cd ../../../../../../
currDir=$(pwd)
echo $currDir

i=1
while [ $i -le $totalNum ]
do
    echo "COUNT" $i
    result=`php artisan ones:fixtures:restore-bulk-warehouses-putstorage-batch 2>&1`
    if [[ $result = "OK_OK" ]]; then
        echo "succeed"
        ((i+=1))
    else
        echo $result
        break
    fi
done
