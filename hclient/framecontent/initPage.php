<?php
/**
* initPage.php - Standard initialization script for Heurist pages
*
* It
* 1) initializes System.php
* 2) prints out html header with minimum set of scripts
* 3) init client side hAPI
* 4) apply themes
* 5) load and init localiztion
* 6) calls for user defined onPageInit function that should perform further page init - IMPORTANT
*
* @project     Heurist academic knowledge management system
* @package  hclient\framecontent
* @link        https://HeuristNetwork.org
* @copyright   (C) 2005-2023 University of Sydney, (C) 2024 onwards Heurist Network
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @author      Artem Osmakov   <osmakov@gmail.com>
* @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
* @since       4.0
*/
use hserv\utilities\USanitize;
use hserv\utilities\USystem;

require_once __DIR__ . '/../../autoload.php';

/*
if(defined('IS_INDEX_PAGE')){
    //from main (index) page it redirects to startup
    $_REQUEST['list'] = 1;
    define('ERROR_REDIR','startup/index.php'); //redirects to startup page - list of all databases
}else{
*/
if (!defined('PDIR')) {
    define('PDIR', '../../');
}//need for proper path to js and css
define('ERROR_REDIR', __DIR__ . '/../../hclient/framecontent/infoPage.php');


$error_msg = '';
$isSystemInited = false;

// init main system class
global $system;
$system = new hserv\System(true);

$pageDatabase = USanitize::inputString($_REQUEST['db'] ?? '');
if ($pageDatabase !== '') {
    //if database is defined then connect to given database
    $isSystemInited = $system->init($pageDatabase);
}

if (!$isSystemInited) {

    $treatWronDatabase = ERROR_REDIR;

    $globalMessage = null;
    $globalMessageTitle = null;
    $globalMessageType = null;

    if (defined('IS_INDEX_PAGE')) {

        $error = $system->getError();
        if(!empty($error)){

            $isDatabaseMissingIssue = strpos($error['message'], 'requested database') !== false || strpos($error['message'], 'open database') !== false;
            if($isDatabaseMissingIssue && isset($_REQUEST['db'])){
                $treatWronDatabase = __DIR__ . '/../../hclient/framecontent/dbNotFound.php';
            }else{

                $globalMessage = $error['message'];
                $globalMessageTitle = $error['error_title'] ?? null;
                $globalMessageType = 'Startup Error';

                $treatWronDatabase = __DIR__ . '/../../hclient/framecontent/infoMessage.php';
            }

        }else{
            //redirects to startup page - list of all databases
            $_REQUEST['list'] = 1;
            $treatWronDatabase = __DIR__ . '/../../startup/index.php';
        }
    }

    include_once $treatWronDatabase;
    exit;
}

// Read the code synchronisation metadata once per session (refresh when the file changes).
$syncInfoPath = dirname(__DIR__, 2) . '/syncInfo.json';
if (session_status() === PHP_SESSION_ACTIVE) {
    if (is_file($syncInfoPath)) {
        $syncInfoMtime = filemtime($syncInfoPath);
        if (!isset($_SESSION['heurist_sync_info_mtime'])
            || $_SESSION['heurist_sync_info_mtime'] !== $syncInfoMtime) {
            $syncInfoJson = file_get_contents($syncInfoPath);
            $syncInfo = json_decode($syncInfoJson, true);
            if (is_array($syncInfo) && !empty($syncInfo['synced_at'])) {
                $_SESSION['heurist_sync_info'] = $syncInfo;
                $_SESSION['heurist_sync_info_mtime'] = $syncInfoMtime;
            } else {
                unset($_SESSION['heurist_sync_info'], $_SESSION['heurist_sync_info_mtime']);
            }
        }
    } else {
        unset($_SESSION['heurist_sync_info'], $_SESSION['heurist_sync_info_mtime']);
    }
}
$heuristSyncInfo = $_SESSION['heurist_sync_info'] ?? null;
$heuristSyncDisplay = null;
if (is_array($heuristSyncInfo)) {
    try {
        $syncDate = new \\DateTimeImmutable($heuristSyncInfo['synced_at']);
        $heuristSyncDisplay = [
            'date' => $syncDate->format('d M H:i'),
            'reference' => (string)($heuristSyncInfo['change_reference'] ?? ''),
            'title' => (string)($heuristSyncInfo['change_title'] ?? ''),
            'branch' => (string)($heuristSyncInfo['branch'] ?? '')
        ];
    } catch (\\Throwable $e) {
        $heuristSyncDisplay = null;
    }
}


if (defined('IS_INDEX_PAGE')) {

    //verify database version against minimal required
    $current_db_version = getDbVersion($system->getMysqli());

    if (!$current_db_version) {
        $message = 'Cannnot obtain current database version';
        include_once ERROR_REDIR;
        exit;
    }

    if (version_compare(HEURIST_MIN_DBVERSION, $current_db_version) > 0) {
        //try automatic upgrade, otherwise (too old or failure) - verbose upgrade
        include_once __DIR__ . '/../../admin/setup/dbupgrade/DBUpgrade.php';
        $upgrade_res = doUpgradeDatabase($system);
        if ($upgrade_res['status'] != 'upgraded' && $upgrade_res['status'] != 'uptodate') {
            include_once __DIR__ . '/../../admin/setup/dbupgrade/upgradeDatabase.php';
            exit;
        }
    }

    //check for missed tables
    $missed = hasAllTables($system->getMysqli());

    if (is_array($missed)) {
        if (!empty($missed)) {
            $message = 'Database <b>' . $system->dbname()
            . '</b> is missing the following tables:<br><br><i>'
            . implode(', ', $missed)
            . '</i><p>Either the database has not been fully reated (if new) or fully restored from archive. '
            . CRITICAL_DB_ERROR_CONTACT_SYSADMIN . '</p>';

            //to add to error log
            $system->addError(HEURIST_DB_ERROR, 'Database ' . $system->dbname()
                    . ' is missing the following tables: ' . implode(', ', $missed));

            include_once ERROR_REDIR;
            exit;
        }
    } else {
        $message = 'There is database server intermittens. ' . CRITICAL_DB_ERROR_CONTACT_SYSADMIN;

        $system->addError(HEURIST_DB_ERROR, 'Database ' . $system->dbname(), $missed);

        include_once ERROR_REDIR;
        exit;
    }
}

if (!$system->hasAccess() && !empty(@$_REQUEST['user']) && !empty(@$_REQUEST['pwd'])) { // attempt login with provided creds

    $user_pwd = USanitize::getAdminPwd();

    $mysqli = $system->getMysqli();
    $ugr_ID = is_numeric($_REQUEST["user"]) && $_REQUEST["user"] > 0 ? intval($_REQUEST["user"]) : null;
    $username = "";

    $attempt_login = false;

    if ($ugr_ID !== null) {
        $res = $mysqli->query("SELECT ugr_Name FROM sysUGrps WHERE ugr_ID = $ugr_ID");
        $username = $res ? $res->fetch_row()[0] : null;
    } else {

        $username = $mysqli->real_escape_string($_REQUEST['user']);

        $res = $mysqli->query("SELECT ugr_ID FROM sysUGrps WHERE ugr_Name = '$username'");
        $ugr_ID = $res ? intval($res->fetch_row()[0]) : null;
    }

    // Handle individual cases
    if (intval($ugr_ID) > 2
        && array_key_exists('rec_rectype', $_REQUEST) && strpos($_SERVER['REQUEST_URI'], 'recordEdit.php') !== false) {
        // Record Edit from non-logged in user, use the provided default account
        // Cannot be a workgroup admin, a member of the DB managers workgroup or the DB owner

        $query = "SELECT COUNT(ugl_ID) FROM sysUsrGrpLinks WHERE ugl_UserID = $ugr_ID AND (ugl_GroupID = 1 OR ugl_Role = 'admin')";

        $res = $mysqli->query($query);
        $role_count = $res ? $res->fetch_row()[0] : -1;
        $res->close();

        $attempt_login = intval($role_count) === 0;
    }

    if ($attempt_login && !empty($username) && $user_pwd != null) {
        $system->doLogin($username, $user_pwd, 'public');
    }
}

$invalid_access = true;

$is_admin = $system->isAdmin();

//
// to limit access to particular page
//
$message = 'To perform this action you must be logged in ';
if (defined('LOGIN_REQUIRED') && !$system->hasAccess()) {
    //No Need to show error message when login is required, login popup will be shown
    //$message = $login_warning
    exit;
} elseif (defined('MANAGER_MEMBER_REQUIRED')
        && !($system->isDbOwner() || $system->isMember([$system->settings->get('sys_OwnerGroupID')]))) {
    $message .= 'as member of group \'Database Managers\'';
} elseif (defined('MANAGER_REQUIRED') && !$is_admin) { //A member should also be able to create and open database
    $message .= 'as Administrator of group \'Database Managers\'';
} elseif (defined('OWNER_REQUIRED') && !$system->isDbOwner()) {
    $message .= 'as Database Owner';

} elseif (defined('ASSOC_MEMBERSHIP_REQUIRED')
        && 'nonmember' == USystem::checkAssociationMembership($system, ASSOC_MEMBERSHIP_REQUIRED)) {

    $is_error = false;
    $message = file_get_contents(__DIR__ . '/../../admin/verification/association_membership.html');
    if (preg_match('/<div id="content">(.*?)<\/div>/is', $message, $matches)) {
        $message = $matches[0];
    }

} else {
    $message = null;
    $invalid_access = false;
}

if ($invalid_access) {
    include_once ERROR_REDIR;
    exit;
}

// Check if current user has the necessary permissions
if (!$invalid_access && (defined('CREATE_RECORDS') || defined('DELETE_RECORDS'))) {

    $required = '';
    $user_permissions = $system->getCurrentUser()['ugr_Permissions'];

    if (defined('CREATE_RECORDS') && !$user_permissions['add'] && !$is_admin) {
        $required = 'create';
    }
    if (defined('DELETE_RECORDS') && !$user_permissions['delete'] && !$is_admin) {
        $required .=  $required === '' ? 'delete' : ' and delete';
    }

    if ($required !== '') {
        $message = "To perform this action you need permission to $required records";
    }
}

//$system->defineConstants();//init constants for record and field types

// BASE tag is convenient however it does not suit
// reason: some jquery widgets uses href (tabcontrol for example)
// <base href="<?php echo PDIR;">
?>
<!DOCTYPE html>
<html lang="en">
<head>

<title><?php echo htmlspecialchars($pageDatabase, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '. ' . HEURIST_TITLE; ?></title>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta name="robots" content="noindex,nofollow">

<meta name="SKYPE_TOOLBAR" content="SKYPE_TOOLBAR_PARSER_COMPATIBLE" />
<meta content="telephone=no" name="format-detection">

<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php if (defined('IS_INDEX_PAGE')) { ?>
<script>
    // Fit the desktop-width workspace to phones so the panel beside the menus has room.
    if (Math.min(window.screen.width, window.screen.height) <= 600
        && window.matchMedia('(pointer: coarse)').matches) {
        document.querySelector('meta[name="viewport"]').content = 'width=1100';
    }
</script>
<?php } ?>

<!--
<meta http-equiv="Content-Security-Policy" content="frame-ancestors 'self'; frame-src 'self' https://test-idp.federation.renater.fr;" />

<meta http-equiv="Content-Security-Policy" content="default-src https: data: http: 'unsafe-eval' 'unsafe-inline'; img-src https: data: http:;">
-->
<!--
'self' http://maps.nypl.org -->

<link rel=icon href="<?php echo PDIR;?>favicon.ico" type="image/x-icon">
<link rel="shortcut icon" href="<?php echo PDIR;?>favicon.ico" type="image/x-icon">

<?php
    includeJQuery(defined('LOAD_BOOTSTRAP'));
?>

<script src="<?php echo PDIR;?>external/jquery-file-upload/js/jquery.fileupload.js"></script>
<script src="<?php echo PDIR;?>external/jquery-file-upload/js/jquery.iframe-transport.js"></script>

<link rel="stylesheet" type="text/css" href="<?php echo PDIR;?>external/jquery-ui-iconfont-master/jquery-ui.icon-font.css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css" integrity="sha512-QeR2VH+lsBE5LSAe1Q5EnTBbe7XTBubt8dG93Y7gidSgdMCr8nVqKcfKAMyN96SV8KDbZVTDXChatu5G2KQGzg==" crossorigin="anonymous" referrerpolicy="no-referrer" />


<script type="text/javascript" src="<?php echo PDIR;?>external/js/wellknown.js"></script>

<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/detectHeurist.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/temporalObjectLibrary.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/utils.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/utils_ui.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/utils_map.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/utils_dbs.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/hRecordSearchOpenApi.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/hapi.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/HSystemMgr.js"></script>

<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/HLayoutMgr.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/layout.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/hRecordSearch.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/recordset.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/utils_query.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/utils_msg.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/utils_geo.js"></script>
<script type="text/javascript" src="<?php echo PDIR;?>hclient/core/utilsCollection.js"></script>

<!-- CSS -->
<?php include_once __DIR__ . '/initPageCss.php';?>

<script type="text/javascript">

    // overwrite the standard jquery show method
    // apply listener in widgets on this page to refresh content on show
    // example

    //        this.element.on("myOnShowEvent", function(event){
    //            if( event.target.id == that.element.attr('id')){

    //            }

    /**
     * Overrides the standard jQuery show() method.
     * After calling the original show() method, it triggers a custom event 'myOnShowEvent'.
     * This allows widgets or elements to listen for this event and refresh their content
     * or perform actions when they become visible.
     */
    var orgShow = $.fn.show;
    $.fn.show = function()
    {
        orgShow.apply( this, arguments );//apply original show
        $(this).trigger( 'myOnShowEvent' );
        return this;
    }

    //
    // overwrite datepicker method
    //
    /**
     * Overrides the jQuery UI Datepicker's _gotoToday function.
     * Ensures that when "Today" is clicked, the date is selected and the datepicker closes,
     * consistent with how selecting any other date works.
     * @param {string} id The ID of the datepicker input field.
     * @param {object} inst The datepicker instance.
     */
    $.datepicker._gotoToday = function(event){

        var target = $(event),
        inst = this._getInst(target[0]);

        var date = new Date();

        inst.selectedDay = date.getDate();
        inst.drawMonth = inst.selectedMonth = date.getMonth();
        inst.drawYear = inst.selectedYear = date.getFullYear();

        $.datepicker._selectDate(event,
            $.datepicker._formatDate(inst,
                inst.selectedDay, inst.selectedMonth, inst.selectedYear));

    }


    window.hWin.heuristSyncInfo = <?php echo json_encode($heuristSyncDisplay, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>;

    window.onAboutInit = null;
    window.onPageInit = null; // User-defined page initialization function
    window.isHapiInited = false; // Flag to track HAPI initialization status

    /**
     * Executes when the HTML document is fully loaded and parsed.
     * Initializes HAPI (Heurist API) if it's not already initialized in the parent window.
     * Calls onHapiInit as a callback.
     */
    $(document).ready(function() {

        try{
            //bootstrap workaround
            if($.fn && window.hWin.HEURIST4.util.isFunction($.fn.button?.noConflict)){
                $.fn.button.noConflict();
                $.fn.tooltip.noConflict();
            }
        }catch(e){
            console.error(e);
        }
        
        if(!window.hWin){ //detectHeurist is not able to return window
            //windows 
            console.error('detectHeurist was not able to detect Heurist window');
            return;
        }    
        
        if(!window.hWin.HAPI4){ // Standalone check
            window.hWin.HAPI4 = new hAPI(<?php echo json_encode($pageDatabase, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>, onHapiInit);
        }else if(!window.isHapiInited){
            // Not standalone, use HAPI from parent window
            onHapiInit( true );
        }

    });

    //
    // Callback function on hAPI initialization
    //
    /**
     * Callback function executed after HAPI (Heurist API) is initialized.
     * It applies the theme, calls a user-defined about init (if any),
     * updates database statistics if needed, and then loads database definitions.
     * Finally, it calls the user-defined onPageInit function.
     *
     * @param {boolean} success - Indicates whether HAPI initialization was successful.
     */
    function onHapiInit(success)
    {
        window.isHapiInited = true;

        if(success) // Successfully initialized system
        {
            applyTheme();

            if(!window.hWin.HEURIST4.util.isnull(window.onAboutInit)
                && window.hWin.HEURIST4.util.isFunction(window.onAboutInit))
            {
                    window.onAboutInit();//init about dialog
            }

            if(window.hWin.HAPI4.sysinfo.refreshStatistics == 1){
                updateDatabaseStatistics();
            }

            window.hWin.HAPI4.EntityMgr.initialLoadDatabaseDefintions('all', window.onPageInit);
            return;

        }else{
            window.hWin.HEURIST4.msg.showMsgErr({
                message: 'Cannot initialize system on client side, most likely due to outdated version number eg. 6, in bookmarked URL. Consult Heurist developers if necessary.',
                error_title: 'Unable to initialise Heurist'
            });
            success = false;
        }

        if(window.hWin.HEURIST4.util.isFunction(window.onPageInit)){
            window.onPageInit(success);
        }
    }

    /**
     * Updates database statistics by sending a background AJAX request.
     * This is typically triggered if HAPI sysinfo indicates a refresh is needed.
     */
    function updateDatabaseStatistics(){

        let ajax_opts = {
            "url": `${window.hWin.HAPI4.baseURL}/admin/describe/dbStatsBackground.php`,
            "type": "POST",
            "data": {
                "refresh": 1
            },
            "dataType": "json",
            "cache": false,
            "xhrFields": {
                "withCredentials": true
            }
            /* Don't bother the user
            ,success: (response, status, jqXHR) => {
                console.log('success', response);
            },
            error: (jqXHR, status, errorThrown) => {
                console.log('error', jqXHR?.responseJSON?.status);
            }*/
        };

        $.ajax(ajax_opts);
        delete window.hWin.HAPI4.sysinfo.refreshStatistics;
    }

    //
    //  TBR - NOT USED
    //
    /**
     * Loads initial database definitions (like record types, fields, etc.) if they haven't been loaded yet.
     * This function is crucial for the application to understand the database structure.
     *
     * @param {?(object|string)} params - Parameters for refreshing entity data. Can be 'all' or an object specifying specific entities.
     * @param {?function(boolean)} callback - A callback function to execute after definitions are loaded (or failed to load).
     *                                       It receives a boolean indicating success.
     * @returns {boolean} True if definitions are being loaded, false if they were already loaded.
     */
    function initialLoadDatabaseDefintions(params, callback){

            if($.isEmptyObject(window.hWin.HAPI4.EntityMgr.getEntityData2('defRecTypes'))){ //defintions are not loaded

                var sMsg = 'Cannot obtain database definitions (refreshEntityData function). '
                +'This is probably due to a network timeout. However, if the problem '
                +'persists please report to Heurist developers as it could indicate '
                +'corruption of the database.';

                //params = {recID:recID} or {rty_ID:rty_ID} - to load defs for particular record or rectype
                var entities = (params)?params:'all';

                window.hWin.HAPI4.EntityMgr.refreshEntityData(entities, false, function(){
                    if(arguments){
                    if(arguments[1]){

                        /* ARTEM - this feature is disabled since it duplicate
                        db defs check in hapi.js. see _callserver. It checks dbdef relevance 
                        before each request (3 seconds cooldown)
                        
                        //verify definitions relevance every 20 seconds
                        if(!window.hWin.RefreshCacheInterval){
                            window.hWin.RefreshCacheInterval = setInterval(function(){window.hWin.HAPI4.EntityMgr.relevanceEntityData(null, (response) => {

                                let show_login = response.message === 'Error_Connection_Reset';

                                window.hWin.HEURIST4.msg.showMsgErr(response, false, {
                                    close: () => {
                                        if(show_login){                                            
                                            window.hWin.HEURIST4.ui.checkAndLogin(true, (is_logged_in) => {
                                                if(!is_logged_in){
                                                    clearInterval(window.hWin.RefreshCacheInterval);
                                                }
                                            });
                                        }
                                    }
                                });

                            })}, 600000);
                        }
                        */

                        if(!window.hWin.HEURIST4.util.isnull(callback) && window.hWin.HEURIST4.util.isFunction(callback)){
                            callback(true);
                        }
                    }else{
                        window.hWin.HEURIST4.msg.showMsgErr({
                            message: sMsg,
                            error_title: 'Issue with database definitions',
                            status: window.hWin.ResponseStatus.UNKNOWN_ERROR
                        });
                        if(window.hWin.HEURIST4.util.isFunction(callback)){ callback(false);}
                    }
                    }
                });
                return true;
            }
            return false;

    }

    //
    // it itakes name of theme from preferences , oherwise default theme is heurist
    //
    /**
     * Applies the user-selected or default theme to the page.
     * It also sets the current layout ID in HAPI's sysinfo.
     * Note: Dynamic theme loading via CSS link injection was found problematic and is commented out.
     * The theme is expected to be set on the server side or via existing CSS.
     */
    function applyTheme(){

        var prefs = window.hWin.HAPI4.get_prefs();
        /* unfortunately dynamic addition of theme and style is not applied properly.
        Browser takes some time on its parsing while we have already created some ui elements, need timeout.
        So, its better to detecct current theme on server side
        if(prefs['layout_theme'] && !(prefs['layout_theme']=="heurist" || prefs['layout_theme']=="base")){
        //load one of standard themes from jquery web resource
        cssLink = $('<link rel="stylesheet" type="text/css" href="http:......./themes/'+
        prefs['layout_theme']+'/jquery-ui.css" />');
        }else{
        //default BASE or HEURIST theme
        cssLink = $('<link rel="stylesheet" type="text/css" href="ext/jquery-ui-....../themes/'+prefs['layout_theme']+'/jquery-ui.css" />');
        }
        $("head").append(cssLink);
        $("head").append($('<link rel="stylesheet" type="text/css" href="h4styles.css?t='+(new Date().getTime())+'">'));
        */

        var layoutid = <?php echo json_encode(USanitize::inputString($_REQUEST['ll'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>;

        if(window.hWin.HEURIST4.util.isempty(layoutid)){
            layoutid = "H6Default";
            /*layoutid = window.hWin.HAPI4.get_prefs('layout_id');
            if(window.hWin.HEURIST4.util.isempty(layoutid)){
            layoutid = "H5Default";
            }*/
        }
        if(!window.hWin.HAPI4.sysinfo['layout']){
            window.hWin.HAPI4.sysinfo['layout'] = layoutid; //keep current layout
        }
        //add version to title

    }
</script>

