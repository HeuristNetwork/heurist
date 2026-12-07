
Directory:	/server_management

Overview:	

Scripts for installation, update and verification of instances and management of databases on a server.

Critical monitoring and managemetn scripts are directly in this directory, otehrs in subdirectories

See model_configuration_files subdirectory for a suitable crontab to run necessary scripts

Includes functions for backing up databases locally allowing instant restoration from the web interface without using system backups, and for summarising content across databases.

The /server_management/model_configuration_files directory provides examples for setting up apache redirects, crontab, robots file etc.

The files in /movetoparent should be moved to the installation directory of Heurist (the directory containing all the 
instances of the code, the filestore symlink, and various configuration files), normally /var/www/html/HEURIST

* @package     Heurist academic knowledge management system
* @link        https://HeuristNetwork.org
* @copyright   (C) 2005-2023 University of Sydney, 2024 - Heurist Network
* @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
* @license     http://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @version     7