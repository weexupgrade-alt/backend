#! /bin/bash

#  fifth script
echo "start fifth script..."
COMMAND_START_TIME=`date +%s`
states=(disabled limited active)
for((j=0;j<${#states[@]};j++))
do
  echo "run merge_5:commodity ${states[j]} step..."
  START_TIME=`date +%s`

  php artisan merge_5:commodity --state=${states[j]}
  END_TIME=`date +%s`

  DIFF_TIME=$[$END_TIME - $START_TIME]
  echo "run --step=${state[j]} finished in $DIFF_TIME seconds"
  echo ""
done;

COMMAND_END_TIME=`date +%s`
COMMAND_DIFF_TIME=$[$COMMAND_END_TIME - $COMMAND_START_TIME]
echo "it's done in $COMMAND_DIFF_TIME seconds..."


#  sixth script
echo "start sixth script..."
COMMAND_START_TIME=`date +%s`
states=(disabled limited active)
for((j=0;j<${#states[@]};j++))
do
  echo "run merge_6:bulk_put_on_at ${states[j]} step..."
  START_TIME=`date +%s`

  php artisan merge_6:bulk_put_on_at --state=${states[j]}
  END_TIME=`date +%s`

  DIFF_TIME=$[$END_TIME - $START_TIME]
  echo "run --step=${state[j]} finished in $DIFF_TIME seconds"
  echo ""
done;

COMMAND_END_TIME=`date +%s`
COMMAND_DIFF_TIME=$[$COMMAND_END_TIME - $COMMAND_START_TIME]
echo "it's done in $COMMAND_DIFF_TIME seconds..."

