#!/bin/sh
#
# Run the specified SQL query for every Heurist database on the server
#


# ---------------  Past queries used, foir reference -------------------------------

# Find all specifically selected term list - no longer used, replaced by vocabs
# "SELECT dty_Name,dty_JsonTermIDTree from defDetailTypes where dty_JsonTermIDTree LIKE '%{%'"

#find org in any record url
# "select '>> $db >>>>',rec_ID,rec_URL,rec_Title from Records where rec_URL LIKE '%org%'"

# find iafd in any detail record
# "select '>> $db >>>>',dtl_RecID,dtl_Value from recDetails where dtl_Value like '%iafd%'"








# ---------------  execute the query -------------------------------

for db in `echo "select schema_name from information_schema.schemata where schema_name like 'hdb_%' "| 
mysql --login-path=heurist-root`;
do 

  # WARNING : DON'T PUT ANYTHING AFTER THE \ AT THE END OF THE NEXT LINE
#  sudo -H mysql --login-path=heurist-root --skip-column-names --silent $db -e \
#     "update sysUGrps set ugr_email='ian.johnson.heurist@gmail.com' where ugr_eMail='ian.johnson@sydney.edu.au'";

  sudo -H mysql --login-path=heurist-root --skip-column-names --silent $db -e \
     "select '>> $db >>>>',ugr_ID, ugr_name FROM sysUGrps where ugr_eMail='ian.johnson@sydney.edu.au'";  

done



