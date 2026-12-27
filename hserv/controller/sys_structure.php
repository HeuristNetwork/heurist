<?php
/**
* sys_structure.php  - Handler to retrieve database defintions
* 
* It is used for import defintions from different database.
* 
* @todo - DEPRECATED and should be replaced with hserv\entity\entityScridSrv.entityRefreshDefs
*
* @project     Heurist academic knowledge management system
* @package Controller
* @link        https://HeuristNetwork.org
* @copyright   (C) 2005-2023 University of Sydney, (C) 2024 onwards Heurist Network
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @author      Artem Osmakov   <osmakov@gmail.com>
* @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
* @since       4.0
*/

    use hserv\utilities\USanitize;

    require_once __DIR__.'/../../autoload.php';

    require_once __DIR__.'/../structure/search/dbsData.php';
    require_once __DIR__.'/../structure/search/dbsDataTree.php';
    require_once __DIR__.'/../structure/import/dbsImport.php';

    $response = array();
    $is_remote = false;
    $remoteURL = null;

    $req_params = USanitize::sanitizeInputArray();

    //get list of registered database and master index db on the same server
    if(@$req_params['remote']){

       $remoteURL = $req_params['remote'];
       preg_match("/db=([^&]*).*$/", $remoteURL, $match);

       if(strpos($remoteURL, HEURIST_SERVER_URL)===0){ //same domain

            unset($req_params['remote']);
            $req_params['db'] = $match[1];
       }else{

                if(@$match[1]==null || $match[1]==''){
                     $data = __getErrMsg($remoteURL, HEURIST_ERROR, 'Cannot detect database parameter in registration URL');
                     $data = json_encode($data);
                }else{

                    //load structure from remote server
                    $splittedURL = explode('?', $remoteURL);

                    $remoteURL_original = $remoteURL;
                    //change hsapi to hserv when master index will be v6.5
                    $remoteURL = $splittedURL[0]
                    .'hserv/controller/sys_structure.php?db='.$match[1];

                    if (@$req_params['rectypes']) {$remoteURL = $remoteURL.'&rectypes='.$req_params['rectypes'];}
                    if (@$req_params['detailtypes']) {$remoteURL = $remoteURL.'&detailtypes='.$req_params['detailtypes'];}
                    if (@$req_params['terms']) {$remoteURL = $remoteURL.'&terms='.$req_params['terms'];}
                    if (@$req_params['translations']) {$remoteURL = $remoteURL.'&translations='.$req_params['translations'];}
                    if (@$req_params['mode']) {$remoteURL = $remoteURL.'&mode='.$req_params['mode'];}

                    // This endpoint is intentionally available for public remote structure retrieval.
                    // loadRemoteURLContent enforces public-IP validation and checks every redirect.
                    $data = loadRemoteURLContent($remoteURL);//load defitions from remote database

                    if($data==false){

                        //Server not found
                        //No response from server
                        $data = __getErrMsg($remoteURL_original, $glb_curl_code, $remoteURL.' '.$glb_curl_error);
                        $data = json_encode($data);
                    }else{
                        header('Content-Encoding: gzip');
                    }
                }

                header(CTYPE_JSON);
                echo $data;
                exit;
       }
    }


    $mode = 0;
    $system = new hserv\System();
    if( ! $system->init(@$req_params['db']) ){

        //get error and response
        $response = $system->getError();

        if($remoteURL!=null){

            //cannot connect to registered database on the same server
            $response = __getErrMsg($remoteURL, $response['status'], $response['message']);

        }


    }else{

        if(@$req_params["import"]){ //this is import

            // added 18/9/2026 for master-satellite synchronisation
            if(\hserv\synchronisation\SyncFeature::isStructureLocked($system)){
                $system->errorExit(
                    'Database structure is controlled by the master and cannot be imported manually on a satellite.',
                    HEURIST_ACTION_BLOCKED
                );
            }

            if(!$system->isAdmin()){
                $system->errorExit('To perform this action you must be logged in as '
                        .'Administrator of group \'Database Managers\'',
                        HEURIST_REQUEST_DENIED);
            }

            //combination of db and record type id eg. 1126-13
            $code = @$req_params['code'];//this is not concept code - these are source database and rectype id in it
            //concept code is unique for record type unfortunately it does not specify exactly what database is preferable as a source of donwloading

            $isOK = false;
ini_set('max_execution_time', 0);
            $importDef = new DbsImport( $system );

            $options = [
                'defType' => @$req_params["import"],
                'databaseID' => @$req_params["databaseID"],
                'databaseURL' => @$req_params["databaseURL"],
                'definitionID' => @$req_params["definitionID"],
                'is_rename_target' => @$req_params["is_rename_target"] == 1,
                'conservative' => @$req_params["conservative"] == 1,
                'conceptCode'=> @$req_params['conceptCode']
            ];

            if($importDef->doPrepare( $options )){
                $isOK = $importDef->doImport();
            }

            if(!$isOK){
                $system->errorExit(null);//produce json output and exit script
            }
            $response = $importDef->getReport(true);//with updated definitions and sysinfo

            $response['status'] = HEURIST_OK;

            //
            // send error report about terms that were failed
            //
            if(@$response['report']['broken_terms'] && !empty($response['report']['broken_terms'])){

                $sText = 'Target database '.$system->dbname();
                $sText .= ("\n".'Source database '.intval(@$req_params["databaseID"]));
                $sText .= ("\n".count($response['report']['broken_terms']).' terms were not imported.');
                foreach($response['report']['broken_terms'] as $idx => $term){
                    $sText .= ("\n".print_r($term, true));
                    $sText .= ("\n reason: ".$response['report']['broken_terms_reason'][$idx]);
                }

                sendEmail(HEURIST_MAIL_TO_BUG, 'Import terms report', $sText);

                //$response['report']['broken_terms_reason'] = null;
            }
            if(@$response['report'] && $response['report']['rectypes']){

                $sText = 'Target database '.$system->dbname();
                $sText .= ("<br>".'Source database '.intval(@$req_params["databaseID"]));
                $sText .= (TABLE_S.'<tr><td colspan="2">source</td><td colspan="2">target</td></tr>'
                        .$response['report']['rectypes'].TABLE_E);

                sendEmail(HEURIST_MAIL_TO_ADMIN, 'Download templates', $sText, true);
            }


        }else{

            $data = array();

            if (@$req_params['translations']){
                $data['translations'] = dbs_GetTranslations($system, $req_params['translations']);
            }

            if (@$req_params['terms']) {
                $data["terms"] = dbs_GetTerms($system);
            }

            if (@$req_params['detailtypes']) {
                $selector = USanitize::inputString($req_params['detailtypes']);
                if($selector === 'all'){
                    $ids = null;
                }elseif(preg_match('/^[1-9][0-9]*(?:\s*,\s*[1-9][0-9]*)*$/D', $selector)){
                    $ids = prepareIds($selector);
                }elseif(in_array($selector, array('freetext', 'blocktext', 'integer', 'date', 'year', 'relmarker',
                    'boolean', 'enum', 'relationtype', 'resource', 'float', 'file', 'geo', 'separator',
                    'calculated', 'fieldsetmarker', 'urlinclude'), true)){
                    $ids = $selector;
                }else{
                    $system->errorExit('Invalid detailtypes selector', HEURIST_INVALID_REQUEST);
                }
                $data["detailtypes"] = dbs_GetDetailTypes($system, $ids, intval(@$req_params['mode']) );
            }


            if (@$req_params['rectypes']) {
                $selector = USanitize::inputString($req_params['rectypes']);
                if($selector === 'all'){
                    $ids = null;
                }elseif(preg_match('/^[1-9][0-9]*-[1-9][0-9]*$/D', $selector)){
                    $ids = $selector; // Preserve registered database/record-type concept codes.
                }elseif(preg_match('/^[1-9][0-9]*(?:\s*,\s*[1-9][0-9]*)*$/D', $selector)){
                    $ids = prepareIds($selector);
                }else{
                    $system->errorExit('Invalid rectypes selector', HEURIST_INVALID_REQUEST);
                }
                $mode = intval(@$req_params['mode']);

                if($mode>2){
                    $data["rectypes"] = dbs_GetRectypeStructureTree($system, $ids, $mode, @$req_params['fieldtypes'], @$req_params['parentcode']);
                }else{
                    $data["rectypes"] = dbs_GetRectypeStructures($system, $ids, $mode );
                }

            }else{
                $mode = 0;
            }

            if($mode==5){
                if(count($data["rectypes"])==1){
                    $response = $data["rectypes"][0]['children'];
                }else{
                    $response = $data["rectypes"];
                }

            }else{
                $data["db_version"] = getDbVersion($system->getMysqli());
                $response = array("status"=>HEURIST_OK, "data"=> $data );
            }

        }

        $system->dbclose();
    }


ob_start();
echo json_encode($response);
$output = gzencode(ob_get_contents(),6);
ob_end_clean();

$system->setResponseHeader();
header('Content-Encoding: gzip');
echo $output;
unset($output);

/**
 * Generates a formatted error message response for issues contacting a remote database.
 *
 * @param string $remoteURL The URL of the remote database that could not be reached.
 * @param string|int $code The error code (e.g., 'curl', HEURIST_SYSTEM_FATAL, or other HEURIST_STATUS_CODES).
 * @param string $err_msg The specific error message encountered.
 * @return array An associative array representing the error response, with 'status', 'message', and 'sysmsg' keys.
 */
function __getErrMsg($remoteURL, $code, $err_msg){

            if($code=='curl'){
                $reason = 'This may be due to a missing server or timeout on connection';
            }elseif($code==HEURIST_SYSTEM_FATAL){
                $reason = 'This may be due to an installation problem on the server';
            }else{
                $reason = 'This may be due to an error in the registration information recorded in the Heurist master index';
            }

            $message = '<h3>Unable to obtain database structure information</h3>'
            .'<p>We are unable to contact the selected source database</p>'
            .'<p>URL: <a href="'.$remoteURL.'">'.$remoteURL.'</a></p>'
            .'<p>Error returned: '.$err_msg.'</p><p>'
            .$reason
            .'</p>'
            .'<p>Please ask the owner of the database to correct registration information in the Heurist master index '
            .'(login to their database and use Design > Register to correct the information), or ask the system administrator '
            .'of the server in question to correct the installation. If the server/database no-longer exists please '
            .CONTACT_HEURIST_TEAM.' with the URL to the target database</p>';

            return array("status"=>HEURIST_ERROR, "message"=>$message, "sysmsg"=>null);

}
?>
