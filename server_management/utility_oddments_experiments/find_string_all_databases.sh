#!/bin/sh
#
# Run the specified SQL to find a specific string in rrecords across all Heurist databases on the server
#

# Connection to the MySQL database. If on a single tier system omit the H (Host) specification and P (Port)
# You may also be able to use local without password 
connection="--login-path=heurist-root"

for db in `echo "select schema_name from information_schema.schemata where schema_name like 'hdb_%' " | mysql --login-path=heurist-root`;
do 

# Add the statements to be executed below

sudo -H mysql --login-path=heurist-root --skip-column-names --silent $db -e "SELECT '>> $db >>>>',dtl_RecID from recDetails where dtl_Value Like '%h6-alpha%'" 2>&1 | grep -v "Using a password on the command line"
  

done

# ----------------------------------------
# EXAMPLES:

#sudo -H mysql --login-path=heurist-root --skip-column-names --silent $db -e "SELECT '>> $db >>>>',sys_MediaFolders from sysIdentification";




