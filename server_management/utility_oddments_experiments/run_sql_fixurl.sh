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


for db in `echo "select SCHEMA_NAME from information_schema.SCHEMATA WHERE SCHEMA_NAME like 'hdb_%'" | mysql --login-path=heurist-root --skip-column-names`;
do
                                                              
sudo -H mysql --login-path=heurist-root --skip-column-names --silent $db -e "update recDetails set dtl_Value = REPLACE(dtl_Value,'heuristplus.sydney.edu.au','heuristref.net') where dtl_Value like '%heuristplus.sydney.edu.au%'";
sudo -H mysql --login-path=heurist-root --skip-column-names --silent $db -e "update Records set rec_URL = REPLACE(rec_URL,'heuristplus.sydney.edu.au','heuristref.net') where rec_URL  like '%heuristplus.sydney.edu.au%'";
sudo -H mysql --login-path=heurist-root --skip-column-names --silent $db -e "update recUploadedFiles set ulf_ExternalFileReference = REPLACE(ulf_ExternalFileReference,'heuristplus.sydney.edu.au','heuristref.net') where ulf_ExternalFileReference like '%heuristplus.sydney.edu.au%'";
done
