<?php

/**
* dailyCronJobs.php - Performs daily maintenance tasks for Heurist databases.
*
* @fileOverview This script is designed to be run by a daily cron job. It can perform several actions:
*               1. `reminder`: Sends record reminders as specified in `usrReminders`.
*               2. `report`: Updates reports based on schedules in `usrReportSchedule`.
*               3. `url`: Checks if `rec_URL` and URL-like values are valid
*                   (database is skipped if `sys_URLCheckFlag` is false).
*
*               Databases listed in `HEURIST/databases_exclude_cronjobs.txt` are ignored.
*               This script is intended to be run from the shell only.
*               It may require `$serverName` to be defined in `heuristConfigIni.php`, e.g.:
*               `if (!@$serverName && php_sapi_name() == 'cli') {$serverName = 'heuristref.net';}`
*
* @project     Heurist academic knowledge management system
* @package     Admin/dboperations
* @link        https://HeuristNetwork.org
* @copyright   (C) 2005-2023 University of Sydney, (C) 2024 onwards Heurist Network
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @author      Artem Osmakov   <osmakov@gmail.com>
* @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
* @since       6
*/



// Default values for arguments
$arg_no_action = true;
$eol = "\n";
$tabs = "\t\t";
$tabs0 = '';

$do_reports = false;
$do_reminders = false;
$do_url_check = false;

$func_return = 1; // for checkRecURL.php

if (@$argv) {

// example:
//  sudo php -f /var/www/html/heurist/admin/setup/dboperations/dailyCronJobs.php -- reminder report
// sudo php -f /var/www/html/heurist/admin/setup/dboperations/dailyCronJobs.php -- url
// php -f /var/www/html/heurist/admin/setup/dboperations/dailyCronJobs.php -- database osmak_1 report

    $ARGV = array();
    $i=0;
    while ($i < count($argv)) {
        if ($argv[$i][0] === '-') {  //pair: -param value
            if (@$argv[$i + 1] && $argv[$i + 1][0] != '-') {
                $ARGV[substr($argv[$i],1)] = $argv[$i + 1];
                ++$i;
            }
        } else {
            $ARGV[$argv[$i]] = true;
        }
        ++$i;
    }

//sudo php -f /var/www/html/heurist/admin/setup/dboperations/dailyCronJobs.php -- -database camil_inthemarginofstone
//camillaC_Pakistan_Villages
    $arg_database = null;
    if(@$ARGV['database']){ //limit scrit to the only database
        $arg_database = $ARGV['database'];
    }

    if(@$ARGV['reminder']){ //send reinders
        $do_reminders = true;
    }
    if(@$ARGV['report']){   //update scheduled reports
        $do_reports = true;
    }
    if(@$ARGV['url']){  //validate urls
        $do_url_check = true;
    }
    if(!$do_reminders && !$do_reports && !$do_url_check){
        $do_reminders = true;
        $do_reports = true;
        $do_url_check = true;
    }


}else{
    exit('This function must be run from the shell');
}

use hserv\entity\DbUsrReminders;
use hserv\controller\ReportController;
use hserv\utilities\DbVerifyURLs;

// Inherit concise error logging in the scheduled report workers.
putenv('HEURIST_DAILY_CRON=1');

require_once dirname(__FILE__).'/../../../autoload.php';
require_once dirname(__FILE__).'/../../../hserv/records/search/recordFile.php';

//retrieve list of databases
$system = new hserv\System();
if( !$system->init(null, false, false) ){
    exit("Cannot establish connection to sql server\n");
}


if(!defined('HEURIST_MAIL_DOMAIN')) {define('HEURIST_MAIL_DOMAIN', 'cchum-kvm-heurist.in2p3.fr');}
if(!defined('HEURIST_SERVER_NAME') && isset($serverName)) {define('HEURIST_SERVER_NAME', $serverName);}//'heurist.huma-num.fr'
if(!defined('HEURIST_SERVER_NAME')) {define('HEURIST_SERVER_NAME', 'heurist.huma-num.fr');}

print 'Mail: '.HEURIST_MAIL_DOMAIN.'   Domain: '.HEURIST_SERVER_NAME."\n";

$mysqli = $system->getMysqli();

if($arg_database){
    echo "database: ".$arg_database."\n";
    $databases = array($arg_database);
}else{
    $databases = mysql__getdatabases4($mysqli, false);//list of all databases without hdb_ prefix
}

$upload_root = $system->getFileStoreRootFolder();
if (!defined('HEURIST_FILESTORE_ROOT')) {
    define('HEURIST_FILESTORE_ROOT', $upload_root);
}

echo "root : ".$upload_root."\n";

$exclusionList = exclusionList();//read databases_not_to_crons

set_time_limit(0);//no limit

$datetime1 = date_create('now');
$cnt_archived = 0;
$report_list = array();//reports errors,create,updated,intacted  by database
$email_list = array();//reminders
$url_list = array();
$reminders = null;

if($do_reminders){
    $reminders = new DbUsrReminders($system, []);
}

print 'HEURIST_SERVER_NAME='.HEURIST_SERVER_NAME."\n";
print 'HEURIST_BASE_URL='.HEURIST_BASE_URL."\n";
print 'HEURIST_MAIL_TO_INFO='.HEURIST_MAIL_TO_INFO."\n";


// HEURIST_SERVER_NAME
// HEURIST_MAIL_TO_INFO

// HEURIST_SMARTY_TEMPLATES_DIR  $system->getSysDir('smarty-templates')
// HEURIST_SCRATCHSPACE_DIR      $system->getSysDir('scratch')

// Collect slow reports for the administrator email.
$long_reports = array();
$long_reports_count = 0;

$report_database_errors = [];
$mysql_gone_away_error = false;
$last_processed_database = null;

$reports = new ReportController($system, []);

foreach ($databases as $idx=>$db_name){

    $report='';

    $res = mysql__usedatabase($mysqli, $db_name);
    if($res!==true){
        $mysql_gone_away_error = $mysqli && $mysqli->errno==2006;
        if($mysql_gone_away_error){
            $last_processed_database = $db_name;
            break;
        }else{
            echo "Database $db_name could not be selected: ".($res[1] ?? $mysqli->error).$eol;
            continue;
        }
    }

    $system->setMysqli($mysqli);
    if (!$system->setDbnameFull($db_name)) {
        echo "Database $db_name could not be initialized: ".strip_tags($system->getErrorMsg()).$eol;
        continue;
    }

    if($do_reports){

        $report = $reports->updateTemplate(true); //update all templates for database

        if (isset($report[5]['fatal'])) {
            $report_database_errors[$db_name] = $report[5]['fatal'];
            echo "Database $db_name, scheduled reports: ".$report[5]['fatal'].$eol;
        } elseif (array_sum(array_slice($report, 0, 4)) > 0) {
            if(!empty($report[4])){
                $long_reports[$db_name] = $report[4];
                $long_reports_count = $long_reports_count + count($report[4]);
            }

            $report_list[$db_name] = $report;

            echo $eol.htmlspecialchars($db_name).$tabs;
            echo ' reports errors:'.$report[0].' created:'.$report[1].' updated:'.$report[2].' unchanged:'.$report[3].$eol;

            if(!empty($report[5])){
                echo 'Reports with errors:'.$eol;
                foreach($report[5] as $id=>$err){
                    echo $id.'  '.($err ?: 'Report generation failed without an error message.').$eol;
                }
            }
            if(!empty($report[4])){
                echo 'Long execution reports:'.$eol;
                foreach($report[4] as $id=>$time){
                    echo $id.'   '.$time.$eol;
                }
            }
        }

        // Report Schedule records (2-1105, plan 12) run in their own PHP process per
        // database: record type and field constants are defined once per process
        if(mysql__select_value($mysqli, 'SELECT rty_ID FROM defRecTypes WHERE rty_OriginatingDBID=2 AND rty_IDInOriginatingDB=1105')){
            passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__FILE__).'/runReportSchedules.php')
                .' --db='.escapeshellarg($db_name));
        }
    }

    if(in_array($db_name,$exclusionList)){
        continue;
    }

    if($do_reminders){
        $reminders->setmysql($mysqli);
        $report = $reminders->batch_action();
        if(!empty($report)){
            echo $tabs0.htmlspecialchars($db_name);
            echo $tabs.' reminders: ';
            foreach($report as $freq=>$cnt){
                echo $freq.':'.$cnt.'  ';
                if(!@$email_list[$freq]) {$email_list[$freq] = 0;}
                $email_list[$freq] = $email_list[$freq] + $cnt;
            }
            echo $eol;
        }
    }

    $do_url_check = false; //DISABLED 2024-08-27. It consumes too much server resources
    if($do_url_check){

        $perform_url_check = mysql__select_value($mysqli, 'SELECT sys_URLCheckFlag FROM sysIdentification');
        if(!$perform_url_check || $perform_url_check == 0){ // check for flag setting
            continue;
        }

        echo $eol.$db_name;

        $checkerURL = new DbVerifyURLs($system, HEURIST_SERVER_URL, false);
        $url_results = $checkerURL->checkURLs();

        $invalid_rec_urls = $url_results['record'];  //rec_URL
        $invalid_fb_urls = $url_results['text'];   //in text fields
        $invalid_file_urls = $url_results['file']; //
        $fatal_curl_error = $url_results['curl'];

        if(!$fatal_curl_error){

            $url_list[$db_name] = array([], []);

            if(!empty($invalid_rec_urls)){
                echo $eol.'Records with invalid urls: ';
                foreach ($invalid_rec_urls as $rec_id => $url) {
                    echo $eol.$rec_id.' : '.htmlspecialchars($url); // esc for snyk only
                    $url_list[$db_name][0][] = $rec_id.' : '.$url;
                }
            }

            if(!empty($invalid_fb_urls)){

                    echo $eol.'text fields containing invalid urls: ';
                    //rec_id=>(dty_id=>url)
                    foreach ($invalid_fb_urls as $rec_id => $flds) {
                        echo $eol.intval($rec_id).': ';
                        foreach($flds as $dty_id => $urls){
                            echo $eol.$tabs.htmlspecialchars($dty_id.': '.implode(',', $urls)); // esc for snyk only
                        }

                        $url_list[$db_name][1][] = $rec_id . ' : ' . implode(',', array_keys($flds));
                    }

            }
            if(!empty($invalid_file_urls)){

                    echo $eol.'file fields contain invalid urls: ';
                    //rec_id=>(dty_id=>url)
                    foreach ($invalid_file_urls as $rec_id => $flds) {
                        echo $eol.intval($rec_id).': ';
                        foreach($flds as $dty_id => $urls){
                            echo $eol.$tabs.htmlspecialchars($dty_id.': '.implode(',', $urls)); // esc for snyk only
                        }

                        $url_list[$db_name][1][] = $rec_id . ' : ' . implode(',', array_keys($flds));
                    }
            }

        }else{
            echo $eol.'CURL error: '.htmlspecialchars($fatal_curl_error);
            sendEmail(HEURIST_MAIL_TO_ADMIN, HEURIST_SERVER_NAME.' Check url fails.',
                $fatal_curl_error.' It stopped on '.$db_name);

        }

    }
}//foreach database


echo $eol.$tabs0.'finished'.$eol;

if($mysql_gone_away_error){
    $text = ' dailyCronJobs failed. MySQL server has gone away';
echo $text.' Db '.htmlentities($last_processed_database).$eol;
    sendEmail(HEURIST_MAIL_TO_ADMIN, HEURIST_SERVER_NAME.$text,
                $text.' It stopped on '.$last_processed_database);
}

$errors = 0;

$created = 0;
$updated = 0;
$unchanged = 0;
foreach ($report_list as $report) {
    $errors += $report[0];
    $created += $report[1];
    $updated += $report[2];
    $unchanged += $report[3];
}

$reminder_count = array_sum($email_list);
$rep_count = $created + $updated + $unchanged;
$database_error_count = count($report_database_errors);
$summary = [];
if ($do_reminders) {
    $reminder_summary = "Reminder emails sent: $reminder_count";
    if ($email_list) {
        $by_frequency = [];
        foreach ($email_list as $frequency => $count) {
            $by_frequency[] = "$frequency: $count";
        }
        $reminder_summary .= ' ('.implode(', ', $by_frequency).')';
    }
    $summary[] = $reminder_summary;
}
if ($do_reports) {
    $summary[] = "Legacy scheduled reports: $created created, $updated updated, $unchanged unchanged, $errors failed";
    if ($database_error_count > 0) {
        $summary[] = "Databases with report setup errors: $database_error_count";
    }
}
foreach ($url_list as $dbname => $reps) {
    foreach (['Record URLs', 'Field URLs'] as $index => $label) {
        if (!empty($reps[$index])) {
            $summary[] = "$dbname, $label:\n  ".implode("\n  ", $reps[$index]);
        }
    }
}

if ($summary) {
    $text = implode($eol, $summary).$eol;
    echo $text;
    sendEmail(HEURIST_MAIL_TO_ADMIN,
        HEURIST_SERVER_NAME." Emails sent: $reminder_count | Reports: $rep_count"
        ." | Errors: ".($errors + $database_error_count)." | Bad URLs: ".count($url_list),
        $text);
}

// Send list of long report generation to system admin
if($long_reports_count > 0){

    $email_body = "The following report" . ($long_reports_count > 1 ? "s have" : " has")
        . " taken longer than " . ReportController::LONG_REPORT_THRESHOLD_SECS . " seconds to regenerate:<br>\n";

    // $report_dtls
    foreach($long_reports as $dbname => $report_dtls){
        foreach($report_dtls as $id=>$time){
            $email_body .= 'DB: ' . htmlspecialchars($dbname) . ', Report name: ' . htmlspecialchars($id);
            if (array_key_exists($id, $report_list[$dbname][5])) {
                $email_body .= " stopped after $time seconds. "
                    . '<strong style="color:#ff0000">THIS REPORT WAS NOT COMPLETED</strong>';
            } else {
                $email_body .= " took $time seconds to regenerate.";
            }
            $email_body .= "<br>\n";
        }
    }

    $email_body .= "<br>\nWe recommend either increasing the time between regenerations for these reports, "
                . "or setting the regeneration time to zero and requesting the owner to manually regenerate the report as needed.";

    sendEmail(HEURIST_MAIL_TO_ADMIN, "Slow report generation on " . HEURIST_SERVER_NAME, $email_body, true);
}

if ($errors > 0 || $report_database_errors) {
    $email_body = '';
    foreach ($report_database_errors as $dbname => $error) {
        $email_body .= "DB: $dbname, scheduled reports: $error\n";
    }
    foreach ($report_list as $dbname => $report) {
        foreach ($report[5] as $id => $error) {
            $email_body .= "DB: $dbname, report $id: "
                .($error ?: 'Report generation failed without an error message.')."\n";
        }
    }
    sendEmail(HEURIST_MAIL_TO_ADMIN, "Reports with errors " . HEURIST_SERVER_NAME, $email_body);
}


/**
 * Reads a list of database names from 'databases_exclude_cronjobs.txt' to be excluded from cron operations.
 * The file is expected to be in the root directory of the Heurist installation (four levels up from this script).
 * Lines starting with '#' or empty lines are ignored.
 *
 * @return array<string> An array of database names to exclude. Returns an empty array if the file doesn't exist or is empty.
 */
function exclusionList(){

    $res = array();
    $fname = realpath(dirname(__FILE__)."/../../../../databases_exclude_cronjobs.txt");
    if($fname!==false && file_exists($fname)){
        $handle = @fopen($fname, "r");
        while (!feof($handle)) {
            $line = trim(fgets($handle, 100));
            if($line=='' || substr($line,0,1)=='#') {continue;}
            $res[] = $line;
        }
        fclose($handle);
    }
    return $res;
}
