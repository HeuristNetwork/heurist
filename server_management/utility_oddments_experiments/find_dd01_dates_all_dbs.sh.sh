#!/bin/sh
#
# Looks for all databases with dates ending in -01 which may be months which have been inadvertently 
# converted to 1st day of month (mostly in early 2021, up to latest 6 April 2021 on USyd or Huma-Num)
connection="--login-path=heurist-root"

for db in `echo "select schema_name from information_schema.schemata where schema_name like 'hdb_%' " | mysql --login-path=heurist-root`;
do 

sudo -H mysql --login-path=heurist-root --skip-column-names --silent $db -e "SELECT '$db',count(*) from recDetails where dtl_Value LIKE '%-01';"

read -p "Continuing in 5 Seconds...." -t 5

done

