<?php
/**
* api.php - Entry point for api requests
* 
* Entry point for the Heurist application to retrieve entity data 
* (database definitions), Heurist record and iiif presentation via api requests
* in format   /api/my_database/entitys_name/identification|query
* https://example.net/api/mydbname/rst/12
*
* This script initializes and runs the particular entity class, which is responsible
* for handling incoming requests
* or routing to record_output.php controller for Records and iiif_presentation.php for iiif.
* 
* APACHE CONFIGURATION (CENTRALIZED ROUTING)
* ---
* All requests are routed through the root /index.php entrypoint.
* 
* Place these rules in the VirtualHost config (preferred) or .htaccess:
* 
* RewriteEngine On
* 
* # 1) Do not rewrite existing files or directories (serve directly)
* RewriteCond %{REQUEST_FILENAME} -f [OR]
* RewriteCond %{REQUEST_FILENAME} -d
* RewriteRule ^ - [L]
* 
* # 2) Route all other requests to the root router
* RewriteRule ^.*$ /index.php [L,QSA]
* 
* 
* ROUTING BEHAVIOUR
* ---
* All non-static requests are first handled by the root /index.php router.
* 
* The router (RequestRouter) then decides how to process the request:
* 
* - API requests (/api/...) are internally dispatched to:
*     /<version>/hserv/controller/api.php
* 
* - Record and file requests may be redirected to specific scripts
*   (e.g. record_output.php, fileDownload.php)
* 
* - UI requests are handled by including: /<root>/index.php
* 
* This replaces the old direct Apache rewrites to controller scripts.
* The original entrypoint (index.php) now resides in /movetoparent
* copy it to webserver <root>.
* 
* 
* JWT AUTHENTICATION
* ---
* To enable JWT-based API authentication, define the following in:
* 
* <root>/heuristConfigIni.php
* 
*     $jwt_Secret = 'your-long-random-secret'; // REQUIRED (min 8 chars)
*     $jwt_TTL    = 600; // token lifetime in seconds (default: 10 minutes)
* 
* When configured:
* 
* - Tokens are issued via auth.php
* - API requests can authenticate using:
*       Authorization: Bearer <token>
* - Token verification is performed in api.php before request dispatch
* 
* @project     Heurist academic knowledge management system
* @package Controller
* @link        https://HeuristNetwork.org
* @copyright   (C) 2005-2023 University of Sydney, (C) 2024 onwards Heurist Network
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @author      Artem Osmakov   <osmakov@gmail.com>
* @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
* @since       6.6
*/
use hserv\utilities\USanitize;
use hserv\utilities\USystem;
use hserv\utilities\UJwt;
use hserv\controller\MapDataController as LegacyMapDataController;
use Heurist\Runtime\ServiceFactory;
use Heurist\Database\QueryTrace;

require_once __DIR__.'/../../autoload.php';
$composerAutoload = __DIR__.'/../../vendor/autoload.php';
if(is_readable($composerAutoload)){
    require_once $composerAutoload;
}

if(@$_REQUEST['method']){
    $method = $_REQUEST['method'];
}else{
    //get method  - GET POST PUT DELETE
    $method = $_SERVER['REQUEST_METHOD'];
    if ($method == 'POST' && array_key_exists('HTTP_X_HTTP_METHOD', $_SERVER)) {  //add
        if ($_SERVER['HTTP_X_HTTP_METHOD'] == 'DELETE') {
            $method = 'DELETE';
        } elseif($_SERVER['HTTP_X_HTTP_METHOD'] == 'PUT' || $_SERVER['HTTP_X_HTTP_METHOD'] == 'PATCH') {
            $method = 'PUT';//replace
        } else {
            exitWithError('Unexpected Header', 400);
        }
    }
    if($method == 'PATCH'){
        $method = 'PUT';
    }
}

// Real HTTP verb of record writes (plan 14): never the ?method= parameter, and
// PATCH stays PATCH ($method above turns it into PUT for the other resources).
$http_verb = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if($http_verb === 'POST' && isset($_SERVER['HTTP_X_HTTP_METHOD'])){
    $verb_override = strtoupper((string)$_SERVER['HTTP_X_HTTP_METHOD']);
    if(in_array($verb_override, array('PUT', 'PATCH', 'DELETE'), true)){
        $http_verb = $verb_override;
    }
}

//allowed entities for entityScrud
$entities = array(

'rtg'=>'DefRecTypeGroups',
'dtg'=>'DefDetailTypeGroups',
'vcg'=>'DefVocabularyGroups',
'rty'=>'DefRecTypes',
'dty'=>'DefDetailTypes',
'trm'=>'DefTerms',
'trl'=>'DefTermsLinks', 'termlinks'=>'DefTermsLinks',
'rst'=>'DefRecStructure',
'recstructure'=>'DefRecStructure',
'swf'=>'SysWorkflowRules',

'fieldgroups'=>'DefDetailTypeGroups',
'rectypegroups'=>'DefRecTypeGroups',
'vocabularygroups'=>'DefVocabularyGroups',
'rectypes'=>'DefRecTypes',
'fields'=>'DefDetailTypes',
'terms'=>'DefTerms',

'dbs'=>'SysDatabases', 'databases'=>'SysDatabases',
'records'=>'Records', //only search allowed
'login'=>'System',
'logout'=>'System',

'annotations'=>'Annotations', //for iiif annotation server
'iiif'=>'iiif', //for iiif presenatation v3 (only GET allowed)
);
//records
    //controlles:
    //record_batch - batch actions for records
    //record_search
    //record_edit

//auth
    //usr_info

// http://127.0.0.1/heurist/hserv/controller/entityScrud.php?db=osmak_9a&entity=rst&a=search&details=structure&rst_ID=12
// http://127.0.0.1/heurist/api/osmak_1/rst/12

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$requestUri = explode('/', trim($path, '/'));

if(@$requestUri[0]=='api'){
   array_unshift($requestUri,'heurist');
}

// GET /api/{db}/files/{key}/thumbnail|web of a public file that is already on disk: sent as a static file, before
// the system is initialised (no database, no session; pages ask for many thumbnails at once). Otherwise the
// normal request below (access check, the file made on the first request). See srv/Files/StaticFileSender.php.
if(@$requestUri[1] === 'api' && @$requestUri[3] === 'files'
    && Heurist\Files\StaticFileSender::trySend((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), array_slice($requestUri, 2), array(
        'allowWebAccessThumbnails' => $GLOBALS['allowWebAccessThumbnails'] ?? false,
        'allowWebAccessUploadedFiles' => $GLOBALS['allowWebAccessUploadedFiles'] ?? false,
        'defaultRootFileUploadPath' => (string)($GLOBALS['defaultRootFileUploadPath'] ?? ''),
        'documentRoot' => (string)($_SERVER['DOCUMENT_ROOT'] ?? ''),
        'ifModifiedSince' => (string)($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? ''),
        'ifNoneMatch' => (string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')
    ))){
    exit;
}

//$requestUri[1] = "api"
//$requestUri[2] - database name
//$requestUri[3] - resource(entity )
//$requestUri[4] - selector - id or name



$raw_body = file_get_contents('php://input');
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';

$req_params = USanitize::sanitizeInputArray();

$json = null;
$json_error = null;

if (
    ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ||
    ($_SERVER['REQUEST_METHOD'] ?? '') === 'PUT' ||
    ($_SERVER['REQUEST_METHOD'] ?? '') === 'PATCH'
) {
    if (stripos($contentType, 'application/json') === 0) {
        $json = json_decode($raw_body, true);
        $json_error = json_last_error_msg();

        if (is_array($json)) {
            if (!isset($req_params['fields']) || !is_array($req_params['fields'])) {
                $req_params['fields'] = $json;
            }

            foreach ($json as $k => $v) {
                if (!array_key_exists($k, $req_params)) {
                    $req_params[$k] = $v;
                }
            }
        }
    }
}
/*
echo "<pre>";
echo "REQUEST_METHOD:\n";
var_dump($_SERVER['REQUEST_METHOD'] ?? null);

echo "\nCONTENT_TYPE:\n";
var_dump($contentType);

echo "\nRAW BODY LENGTH:\n";
var_dump(strlen($raw_body));

echo "\nRAW BODY:\n";
var_dump($raw_body);

echo "\nJSON DECODED:\n";
var_dump($json);

echo "\nJSON ERROR:\n";
var_dump($json_error);

echo "\nREQ_PARAMS:\n";
var_dump($req_params);
echo "</pre>";
exit;
*/

// debug=1|2: modern srv/ endpoints add a "debug" section with SQL timings
QueryTrace::enableFromRequest($req_params);

if(@$requestUri[1]!== 'api' || @$req_params['ent']!=null){
    //takes all parameters from $req_params

    //try to detect entity as parameter
    if(@$entities[$req_params['ent']] != null ){
        $requestUri = array(0, 'api', $req_params['db'], $req_params['ent'], @$req_params['id']);
    }else{
        exitWithError('API route not found', 404);
    }

}
elseif(@$req_params['db'] && @$requestUri[2]!=null){ //backward when database is parameter

    if(@$entities[$requestUri[2]]!=null){
        $requestUri = array(0, 'api', $req_params['db'], $requestUri[2], @$requestUri[3]);
    }else{
        exitWithError('API route not found', 404);
    }

}elseif(@$requestUri[2]==='dbs' || @$requestUri[2]==='databases'){
    $req_params['db'] = null;    
    if(@$requestUri[3]!=='dbs'){
        array_splice( $requestUri, 3, 0, 'dbs' );
    }
}elseif(@$requestUri[2]!=null){
    $req_params['db'] = $requestUri[2];
}

// Database listing is a server-level resource and never belongs to the
// database segment in the URL. Treat both /api/dbs and /api/{db}/dbs
// (and their /databases aliases) identically.
if(in_array(@$requestUri[3], array('dbs', 'databases'), true)){
    $req_params['db'] = null;
}

$allowed_methods = array('search', 'add', 'save', 'delete');

// Preserve the normalised HTTP verb for route-specific method checks.
$http_method = strtoupper((string)$method);
$method = getAction($method);
if($method == null || !in_array($method, $allowed_methods)){
    exitWithError('Method not allowed', 405, array('Allow' => 'GET, POST, PUT, PATCH, DELETE'));
}

if($method=='save' || $method=='add'){
    /*get request body
    if(!@$req_params['fields']){
        $data = json_decode(file_get_contents('php://input'), true);
        if($data){
            //request body
            $req_params['fields'] = $data;
        }else{
            $req_params['fields'] = $req_params;
        }
    }
    if(@$req_params['fields']['db']){ //may contain db
        $req_params['db'] = $req_params['fields']['db'];
        unset($req_params['fields']['db']);
    }*/
}else{

    $params['limit'] = isset($params['limit']) ? intval($params['limit']) : 1000;
    if($params['limit'] < 1 || $params['limit'] > 5000){
        $params['limit'] = 5000;
    }

}

// ----------------------------------------------------
// Entity URLs (plan 28a): /{entity}/... of an entity in a legacy table is /sys/{entity}/...; of a
// record-based entity (RecordEntityRegistry) /{entity}/{id}... stays and /sys/{entity}/{id}... is its
// alias; /{entity} without an id or action is the search /sys/{entity}.
// ----------------------------------------------------
if(in_array(@$requestUri[3], Heurist\System\Query\SystemEntitySchemaRegistry::ENTITIES, true)){
    array_splice($requestUri, 3, 0, 'sys');
}elseif(Heurist\Records\Entity\RecordEntityRegistry::isEntity((string)@$requestUri[3])
    && (string)@$requestUri[4] === ''){
    array_splice($requestUri, 3, 0, 'sys');
}elseif(@$requestUri[3] === 'sys'
    && Heurist\Records\Entity\RecordEntityRegistry::isEntity((string)@$requestUri[4])
    && (string)@$requestUri[5] !== ''){
    array_splice($requestUri, 3, 1);
}

// ----------------------------------------------------
// Resolve auth for API requests
// ----------------------------------------------------
$resource = @$requestUri[3];

// Specialised, read-only representations of record-type-backed entities.
// These canonical routes are handled before ordinary /records/{id} output.
$recordPresentationTypes = array('querysource', 'document', 'layer');
$recordPresentation = ($resource === 'records'
    && in_array(@$requestUri[4], $recordPresentationTypes, true))
        ? (string)$requestUri[4]
        : null;
$is_record_presentation = ($recordPresentation !== null);

if($is_record_presentation){
    if($http_method !== 'GET'){
        exitWithError('Method not allowed', 405, array('Allow' => 'GET'));
    }
    if(!isset($requestUri[5]) || !is_numeric($requestUri[5]) || intval($requestUri[5]) < 1){
        exitWithError('Record presentation id is not defined', 400);
    }
}

// Map and timeline routes have method rules that differ from generic entities.
// Presentation definitions and file-backed datasource output are GET-only.
// POST is accepted only for ordinary map record/query searches and timeline searches.
$is_map_record_query = ($resource === 'map'
    && !in_array(@$requestUri[4], array('document', 'layer', 'data'), true));
$is_timeline_query = ($resource === 'time');

if($resource === 'map'){
    if(in_array(@$requestUri[4], array('document', 'layer', 'data'), true)){
        if($http_method !== 'GET'){
            exitWithError('Method not allowed', 405, array('Allow' => 'GET'));
        }
    }elseif(!in_array($http_method, array('GET', 'POST'), true)){
        exitWithError('Method not allowed', 405, array('Allow' => 'GET, POST'));
    }
}elseif($resource === 'time' && !in_array($http_method, array('GET', 'POST'), true)){
    exitWithError('Method not allowed', 405, array('Allow' => 'GET, POST'));
}

if($is_timeline_query && $http_method === 'POST'){
    if(stripos($contentType, 'application/json') === 0 && !is_array($json)){
        exitWithError('Invalid JSON request body', 400);
    }
    if(is_array($json)){
        foreach(array(
            'query', 'q', 'ids', 'timefields', 'timeFields', 'fields', 'resolveDetails',
            'rules', 'limit', 'offset', 'sort', 'filter'
        ) as $key){
            if(array_key_exists($key, $json)){ $req_params[$key] = $json[$key]; }
        }
        if(!array_key_exists('fields', $json)){ unset($req_params['fields']); }
        if(!isset($req_params['query']) && !isset($req_params['q']) && !isset($req_params['ids'])){
            $contractKeys = array(
                'timefields', 'timeFields', 'fields', 'resolveDetails', 'rules', 'limit', 'offset', 'sort', 'filter', 'debug'
            );
            $isList = empty($json) || array_keys($json) === range(0, count($json)-1);
            if($isList || empty(array_intersect(array_keys($json), $contractKeys))){
                $req_params['query'] = $json;
            }
        }
    }
}

if(($is_map_record_query || $is_timeline_query) && $http_method === 'POST'){
    $method = 'search';
}

// The modern records collection search is read-only for both GET and POST.
$is_record_query = ($resource === 'records' && !isset($requestUri[4]));
if($is_record_query){
    if(!in_array($http_method, array('GET', 'POST'), true)){
        exitWithError('Method not allowed', 405, array('Allow' => 'GET, POST'));
    }
    if($http_method === 'POST'
        && stripos($contentType, 'application/json') === 0
        && !is_array($json)){
        exitWithError('Invalid JSON request body', 400);
    }
    if($http_method === 'POST' && is_array($json)
        && !isset($req_params['query']) && !isset($req_params['q']) && !isset($req_params['ids'])){
        $contractKeys = array('limit', 'offset', 'fields', 'detail', 'resolveDetails', 'defs', 'sort', 'filter', 'debug');
        $isList = empty($json) || array_keys($json) === range(0, count($json)-1);
        if($isList || empty(array_intersect(array_keys($json), $contractKeys))){
            $req_params['query'] = $json;
        }
    }
    if($http_method === 'POST' && is_array($json)){
        if(array_key_exists('fields', $json)){
            $req_params['fields'] = $json['fields'];
        }else{
            // api.php's generic JSON handler temporarily places the whole body
            // in fields; that is not the records search output-field option.
            unset($req_params['fields']);
        }
    }
    $method = 'search';
}

// GET|POST /api/{db}/records/aggregate?op=count|rectypes|values|minmax|ranges
// (plan 20 Phase 3): counts, values and bounds over a query; read-only, the
// same query parameters as the records search. See RecordQueryController::aggregate().
$is_record_aggregate = ($resource === 'records' && @$requestUri[4] === 'aggregate' && empty($requestUri[5]));
if($is_record_aggregate){
    if(!in_array($http_method, array('GET', 'POST'), true)){
        exitWithError('Method not allowed', 405, array('Allow' => 'GET, POST'));
    }
    if($http_method === 'POST'
        && stripos($contentType, 'application/json') === 0
        && !is_array($json)){
        exitWithError('Invalid JSON request body', 400);
    }
    if($http_method === 'POST' && is_array($json)){
        foreach(array('query', 'q', 'ids', 'filter', 'op', 'field', 'via', 'text', 'sort', 'limit', 'offset',
            'groupby', 'ranges', 'match', 'debug', 'rid') as $key){
            if(array_key_exists($key, $json)){ $req_params[$key] = $json[$key]; }
        }
    }
    // api.php's generic JSON handler temporarily places the whole body in fields
    unset($req_params['fields']);
    $method = 'search';
}

// POST /api/{db}/records/cancel {"rid":...} stops a running query of the same
// user (KILL QUERY on the connection registered for that request id).
$is_query_cancel = ($resource === 'records' && @$requestUri[4] === 'cancel');
if($is_query_cancel){
    if($http_method !== 'POST'){
        exitWithError('Method not allowed', 405, array('Allow' => 'POST'));
    }
    if(is_array($json) && array_key_exists('rid', $json)){ $req_params['rid'] = $json['rid']; }
    $method = 'search';
}

// Record writes (plan 14): POST (insert), PUT, PATCH, DELETE /records/{id} and
// POST /records/{id}/duplicate|validate. See srv/Controller/RecordEditController.php.
// Logged-in users only; GET /records/{id} stays the read route below.
$is_record_edit = ($resource === 'records'
    && isset($requestUri[4]) && preg_match('/^-?\d+$/', (string)$requestUri[4])
    && $http_verb !== 'GET');
if($is_record_edit){
    if(!in_array($http_verb, array('POST', 'PUT', 'PATCH', 'DELETE'), true)){
        exitWithError('Method not allowed', 405, array('Allow' => 'GET, POST, PUT, PATCH, DELETE'));
    }
    $method = 'save'; // authentication required
}

// The modern graph collection returns renderer-neutral graph documents for the
// heurist-graph client. It is read-only for both GET and POST and has its own
// request contract (query, links, rule, limits) separate from /records.
$is_graph_query = ($resource === 'graph' && !isset($requestUri[4]));
if($is_graph_query){
    if(!in_array($http_method, array('GET', 'POST'), true)){
        exitWithError('Method not allowed', 405, array('Allow' => 'GET, POST'));
    }
    if($http_method === 'POST'
        && stripos($contentType, 'application/json') === 0
        && !is_array($json)){
        exitWithError('Invalid JSON request body', 400);
    }
    if($http_method === 'POST' && is_array($json)){
        $graphContractKeys = array('query', 'q', 'ids', 'links', 'rule', 'rules', 'limit', 'offset', 'limits', 'debug');
        if(!isset($req_params['query']) && !isset($req_params['q']) && !isset($req_params['ids'])){
            $isList = empty($json) || array_keys($json) === range(0, count($json)-1);
            if($isList || empty(array_intersect(array_keys($json), $graphContractKeys))){
                $req_params['query'] = $json;
            }
        }
        foreach($graphContractKeys as $key){
            if(array_key_exists($key, $json)){ $req_params[$key] = $json[$key]; }
        }
        // api.php's generic JSON handler temporarily places the whole body in fields.
        unset($req_params['fields']);
    }
    $method = 'search';
}

// The modern system collection is also a read contract. The optional entity
// segment selects a mapped system record type: /sys/filter or /sys/user.
// Writes (plan 20, §10.4) - POST /sys/{type}/0, PUT|PATCH|DELETE /sys/{type}/{id},
// POST /sys/{type}/{id}/validate|merge|assign, POST|DELETE /sys/tag/assign, POST /sys/reminder/execute -
// go to SystemEditController; they need a logged-in user.
$is_system_query = ($resource === 'sys');
// GET /sys/{user|group}/{id}/asset is answered by the write controller too (plan 20, 4d, plan 28a)
$is_system_asset = $is_system_query && (string)($requestUri[6] ?? '') === 'asset';
$is_system_write = $is_system_query && (!in_array($http_verb, array('GET', 'HEAD'), true) || $is_system_asset)
    && isset($requestUri[5]) && $requestUri[5] !== '';
if($is_system_write){
    if(!in_array($http_verb, $is_system_asset ? array('GET', 'PUT', 'DELETE') : array('POST', 'PUT', 'PATCH', 'DELETE'), true)){
        exitWithError('Method not allowed', 405, array('Allow'=>'GET, POST, PUT, PATCH, DELETE'));
    }
    if(in_array($http_verb, array('POST', 'PUT', 'PATCH'), true)
        && stripos($contentType, 'application/json') === 0
        && !is_array($json)){
        exitWithError('Invalid JSON request body', 400);
    }
    $is_system_query = false;
    // reading an asset is a read: a token with read:data is enough
    $method = $http_verb === 'GET' ? 'search' : 'save';
}
if($is_system_query){
    $hasSystemItem = isset($requestUri[5]) && $requestUri[5] !== '';
    // a record id, or a concept code of this database (resolved when the database is open)
    if($hasSystemItem && preg_match('/^(\d+-)?[1-9]\d*$/', (string)$requestUri[5]) !== 1){
        exitWithError('System record id is invalid', 400);
    }
    $allowedSystemMethods = $hasSystemItem ? array('GET') : array('GET', 'POST');
    if(!in_array($http_method, $allowedSystemMethods, true)){
        exitWithError('Method not allowed', 405, array('Allow'=>implode(', ', $allowedSystemMethods)));
    }
    if($http_method === 'POST'
        && stripos($contentType, 'application/json') === 0
        && !is_array($json)){
        exitWithError('Invalid JSON request body', 400);
    }
    if($http_method === 'POST' && is_array($json)){
        foreach(array(
            'query', 'q', 'ids', 'fields', 'detail', 'resolveDetails', 'rules', 'limit', 'offset', 'sort', 'filter'
        ) as $key){
            if(array_key_exists($key, $json)){ $req_params[$key] = $json[$key]; }
        }
        if(!array_key_exists('fields', $json)){ unset($req_params['fields']); }
        if(!isset($req_params['query']) && !isset($req_params['q']) && !isset($req_params['ids'])){
            $contractKeys = array('rules', 'limit', 'offset', 'fields', 'detail', 'resolveDetails', 'sort', 'filter', 'debug');
            $isList = empty($json) || array_keys($json) === range(0, count($json)-1);
            if($isList || empty(array_intersect(array_keys($json), $contractKeys))){
                $req_params['query'] = $json;
            }
        }
    }
    $method = 'search';
}

// Registered files as records (plan 20): GET|POST /files searches with the
// /records contract, GET /files/{id} gives one file record; uploads (/files/upload),
// registration and changes (POST/PUT/PATCH/DELETE /files/{id}) need a logged-in user;
// GET /files/{key}/asset|thumbnail|web may be read by guests (viewable files; asset was content until 2026-11-16).
// See srv/Controller/FileController.php for the routes and checks.
$is_files_query = ($resource === 'files');
$is_files_search = false;
if($is_files_query){
    $fileSegment = (string)($requestUri[4] ?? '');
    $is_files_content = in_array((string)($requestUri[5] ?? ''), array('asset', 'thumbnail', 'web'), true)
        && $fileSegment !== '' && !ctype_digit($fileSegment);
    // the search and /files/aggregate (op=count|rectypes) read the same JSON contract
    $is_files_search = (($fileSegment === '' || $fileSegment === 'aggregate')
        && empty($requestUri[5]) && in_array($http_verb, array('GET', 'POST'), true));
    if(!in_array($http_verb, array('GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'), true)){
        exitWithError('Method not allowed', 405, array('Allow'=>'GET, POST, PUT, PATCH, DELETE'));
    }
    if(in_array($http_verb, array('POST', 'PUT', 'PATCH'), true)
        && stripos($contentType, 'application/json') === 0
        && !is_array($json)){
        exitWithError('Invalid JSON request body', 400);
    }
    if($is_files_search && $http_verb === 'POST' && is_array($json)){
        $fileContractKeys = array('query', 'q', 'ids', 'fields', 'detail', 'op', 'resolveDetails', 'defs', 'limit', 'offset', 'sort', 'filter', 'total');
        foreach($fileContractKeys as $key){
            if(array_key_exists($key, $json)){ $req_params[$key] = $json[$key]; }
        }
        // api.php's generic JSON handler temporarily places the whole body in fields
        if(!array_key_exists('fields', $json)){ unset($req_params['fields']); }
        if(!isset($req_params['query']) && !isset($req_params['q']) && !isset($req_params['ids'])){
            $isList = empty($json) || array_keys($json) === range(0, count($json)-1);
            if($isList || empty(array_intersect(array_keys($json), $fileContractKeys))){
                $req_params['query'] = $json;
            }
        }
    }
    // reads stay "search" (content and thumbnails also for guests, below); writes need a login
    $method = ($is_files_search || $is_files_content || in_array($http_verb, array('GET', 'HEAD'), true)) ? 'search' : 'save';
}

// The modern definitions collection returns one cached database-structure
// snapshot for client query builders and the query-language describer.
// GET /api/{db}/def/snapshot  (read-only; will supersede /rty|/dty|/trm|/rst|/trl)
$is_def_query = ($resource === 'def');
if($is_def_query){
    if($http_method !== 'GET'){
        exitWithError('Method not allowed', 405, array('Allow' => 'GET'));
    }
    $defType = isset($requestUri[4]) && $requestUri[4] !== '' ? (string)$requestUri[4] : 'snapshot';
    if($defType !== 'snapshot'){
        exitWithError('Unknown definition resource: '.$defType, 404);
    }
    $method = 'search';
}

// Reports manager (plan 12): /api/{db}/reports[/{ref}[/{action}]]
// See srv/Controller/ReportController.php for the routes. Anonymous users may
// only list card reports and render one record; the controller checks the rest.

// Background jobs (plan 12): /api/{db}/jobs[/{id}[/cancel|result]], logged-in users only.
// See srv/Controller/JobController.php.
$is_jobs_query = ($resource === 'jobs');
if($is_jobs_query && !in_array($http_method, array('GET', 'POST', 'DELETE'), true)){
    exitWithError('Method not allowed', 405, array('Allow' => 'GET, POST, DELETE'));
}

// External services (special endpoint, plan 28): POST /api/{db}/external/translate
// {"text","target","source","format"}; logged-in users only. GET / POST /api/{db}/external/email: the email
// form of a website (plan 27h), guests allowed. See srv/Controller/ExternalServiceController.php.
$is_external_query = ($resource === 'external');
if($is_external_query){
    $external_get = (($requestUri[4] ?? '') === 'email');
    if($http_verb !== 'POST' && !($external_get && $http_verb === 'GET')){
        exitWithError('Method not allowed', 405, array('Allow' => $external_get ? 'GET, POST' : 'POST'));
    }
}

// Record-based entities (plan 27d, plan 28): /api/{db}/{entity}/{id}[/{action}] and /{entity}/{action},
// e.g. /website/{id}/assign, /page/0/import, /website/setup. A guest may GET a record or a field, with the
// visibility rule of /records (plan 28a); everything else needs a login. Served by the generic
// record controller (srv/Controller/RecordEditController.php::executeEntity) with the entity's hooks and
// actions (srv/Records/Entity/RecordEntityRegistry.php); POST /{entity}/{id}/execute starts its job.
$record_entity = Heurist\Records\Entity\RecordEntityRegistry::isEntity((string)$resource) ? (string)$resource : null;
if($record_entity !== null && !in_array($http_verb, array('GET', 'POST', 'PUT', 'PATCH', 'DELETE'), true)){
    exitWithError('Method not allowed', 405, array('Allow' => 'GET, POST, PUT, PATCH, DELETE'));
}

// Routes where auth processing is not needed here
$is_public_annotation_read =
    ($resource === 'annotations'
        && $method === 'search'
        && (
            // Canvas AnnotationPage, used by Mirador:
            //   /api/{db}/annotations/pages?uri={canvasUri}
            in_array(@$requestUri[4], array('pages', 'page'), true)

            // Single annotation record:
            //   /api/{db}/annotations/{annotationId}
            || (isset($requestUri[4]) && is_numeric($requestUri[4]) && !isset($requestUri[5]))

            // Manifest-scoped Canvas AnnotationPage:
            //   /api/{db}/annotations/{manifestRecID}/pages?uri={canvasUri}
            || (isset($requestUri[4]) && is_numeric($requestUri[4])
                && in_array(@$requestUri[5], array('pages', 'page'), true))

            // Manifest-scoped single annotation:
            //   /api/{db}/annotations/{manifestRecID}/{annotationId}
            || (isset($requestUri[4]) && is_numeric($requestUri[4])
                && isset($requestUri[5]) && is_numeric($requestUri[5]))
        ));

$skip_auth_processing =
    ($resource === 'login') ||
    ($resource === 'logout') ||
    $is_public_annotation_read ||
    ($resource === 'iiif') ||
    in_array($resource, ['dbs', 'databases'], true);

// Routes that may be used anonymously, but should still use
// current session/JWT if provided
$allow_anonymous = false;
if($method === 'search'){
    $publicSearchResources = array(
        'records', 'graph', 'dbs', 'databases',
        'rty', 'rectypes',
        'dty', 'fields', 
        'trm', 'terms', 'trl', 'termlinks',
        'rst', 'recstructure',
        'def',
        'fieldgroups', 'dtg',
        'rectypegroups', 'rtg',        
        'vocabularygroups', 'vcg',        
        'map', 'time'
    );
    $allow_anonymous = in_array($resource, $publicSearchResources, true);
    if($is_files_query && $is_files_content){
        $allow_anonymous = true; // file content and thumbnails; FileContent refuses login-required files
    }
}
// GET /sys: a guest (a published Explorer page, plan 27b §11.3) reads only the saved filters of
// group 4 "Website filters"; SystemQueryBuilder::appendAccess gives guests nothing else
if($is_system_query && in_array($http_verb, array('GET', 'HEAD'), true)){
    $allow_anonymous = true;
}
// GET /{entity}/{id}[/{field}]: RecordEditController::executeEntity refuses everything else for a guest
if($record_entity !== null && $http_verb === 'GET'){
    $allow_anonymous = true;
}
// the email form of a website (plan 27h): visitors are guests; the captcha, the same-site check and the rate
// limit of EmailFormService protect it
if($is_external_query && ($requestUri[4] ?? '') === 'email'){
    $allow_anonymous = true;
}

// GET /files/{key}/asset|web|thumbnail (plan 34): first as a guest without the legacy system (one connection; no
// session file, login check, settings or daily tasks); a public file is answered here. Only a file that needs a
// login (403 for a guest) goes on to the full initialisation with the session of the user.
if(!$skip_auth_processing && $is_files_query && $is_files_content && in_array($http_verb, array('GET', 'HEAD'), true)
    && !UJwt::get_auth_header()){
    list($guestDbFull, $guestDb) = mysql__get_names((string)@$req_params['db']);
    if($guestDb !== null && mysql__check_dbname($guestDb) === null){
        try{
            $guestRoot = Heurist\Files\StaticFileSender::root((string)($GLOBALS['defaultRootFileUploadPath'] ?? ''),
                (string)($_SERVER['DOCUMENT_ROOT'] ?? '')).$guestDb.'/';
            // legacy System::initPathConstants: the configured URL, else the default folder of the server
            $guestUrl = !empty($GLOBALS['allowWebAccessUploadedFiles'])
                ? (!isEmptyStr($GLOBALS['defaultRootFileUploadURL'] ?? '') ? $GLOBALS['defaultRootFileUploadURL']
                    : HEURIST_SERVER_URL.'/HEURIST/HEURIST_FILESTORE/').$guestDb.'/'
                : null;
            if(is_dir($guestRoot)){
                // CORS headers: sent above for every API request
                $guestContent = ServiceFactory::guestFileContent($guestDb, $guestDbFull, $guestRoot, $guestUrl);
                if($guestContent->trySendPublic($http_verb, (string)($requestUri[4] ?? ''), (string)($requestUri[5] ?? ''),
                    (string)($_SERVER['HTTP_RANGE'] ?? ''), filter_var($req_params['download'] ?? false, FILTER_VALIDATE_BOOLEAN))){
                    exit;
                }
            }
        }catch(\Throwable $e){
            // the normal request below reports it
        }
    }
}

if(!$skip_auth_processing){
    $system = new hserv\System();

    if(!$system->init(@$req_params['db'])){
        $system->errorExitApi(); // exits
    }

    // Validate any explicit Bearer credential, even when a cookie is present.
    if(UJwt::get_auth_header() || !$system->getUserId()){
        authenticateApiRequestWithJwt($system);
    }

    // Only require authentication for protected routes.
    if(!$allow_anonymous && !$system->getUserId()){
        exitWithError('Unauthorized', 401, [
            'WWW-Authenticate' => 'Bearer realm=\"api\"'
        ]);
    }

    // an entity record by its concept code: {this database id}-{record id} (plan 28 §2.1)
    if($resource === 'sys' || $record_entity !== null){
        $entityIdSegment = $resource === 'sys' ? 5 : 4;
        if(preg_match('/^(\d+)-(\d+)$/', (string)($requestUri[$entityIdSegment] ?? ''), $conceptId)){
            if(intval($conceptId[1]) !== ServiceFactory::fromLegacySystem($system)->registeredDatabaseId()){
                exitWithError('Record '.$requestUri[$entityIdSegment].' is not in this database', 404);
            }
            $requestUri[$entityIdSegment] = $conceptId[2];
        }
    }
}
// ----------------------------------------------------

if($is_def_query){

    $req_params['restapi'] = 1;
    $defType = isset($requestUri[4]) && $requestUri[4] !== ''
        ? (string)$requestUri[4] : 'snapshot';
    $controller = ServiceFactory::fromLegacySystem($system)->definitionController();
    $controller->output($req_params, $defType);
    $system->dbclose();
    exit;

}elseif($is_system_query){

    $req_params['restapi'] = 1;
    $systemType = isset($requestUri[4]) && $requestUri[4] !== ''
        ? (string)$requestUri[4] : null;
    $systemId = isset($requestUri[5]) && $requestUri[5] !== ''
        ? intval($requestUri[5]) : null;
    $systemField = isset($requestUri[6]) && $requestUri[6] !== '' ? (string)$requestUri[6] : null;
    $controller = ServiceFactory::fromLegacySystem($system)->systemQueryController();
    $controller->output($req_params, $systemType, $systemId, $systemField);
    $system->dbclose();
    exit;

}elseif($is_system_write){

    $req_params['restapi'] = 1;
    $controller = ServiceFactory::fromLegacySystem($system)->systemEditController();
    $controller->handleRequest(
        $http_verb,
        array_slice($requestUri, 4),
        $req_params,
        is_array($json) ? $json : null,
        array(
            'contentType' => $contentType,
            'origin' => $_SERVER['HTTP_ORIGIN'] ?? '',
            'host' => $_SERVER['HTTP_HOST'] ?? ''
        )
    );
    $system->dbclose();
    exit;

}elseif($is_files_query){

    $req_params['restapi'] = 1;
    $controller = ServiceFactory::fromLegacySystem($system)->fileController();
    $controller->handleRequest(
        $http_verb,
        array_slice($requestUri, 4),
        $req_params,
        is_array($json) ? $json : null,
        array(
            'contentType' => $contentType,
            'origin' => $_SERVER['HTTP_ORIGIN'] ?? '',
            'host' => $_SERVER['HTTP_HOST'] ?? '',
            'contentRange' => $_SERVER['HTTP_CONTENT_RANGE'] ?? '',
            'client' => $_SERVER['HTTP_X_HEURIST_CLIENT'] ?? '',
            'range' => $_SERVER['HTTP_RANGE'] ?? '',
            // a chunk of an upload (PUT /files/upload/{token}); JSON bodies come as $json
            'body' => (stripos($contentType, 'application/json') === 0) ? '' : $raw_body
        )
    );
    $system->dbclose();
    exit;

}elseif($is_record_aggregate){

    $req_params['restapi'] = 1;
    $controller = ServiceFactory::fromLegacySystem($system)->recordQueryController();
    $controller->outputAggregate($req_params);
    $system->dbclose();
    exit;

}elseif($is_query_cancel){

    $controller = ServiceFactory::fromLegacySystem($system)->queryCancelController();
    $controller->output($req_params);
    $system->dbclose();
    exit;

}elseif($is_record_edit){

    $controller = ServiceFactory::fromLegacySystem($system)->recordEditController();
    $controller->handleRequest(
        $http_verb,
        array_slice($requestUri, 4),
        $req_params,
        is_array($json) ? $json : null,
        array(
            'contentType' => $contentType,
            'origin' => $_SERVER['HTTP_ORIGIN'] ?? '',
            'host' => $_SERVER['HTTP_HOST'] ?? ''
        )
    );
    $system->dbclose();
    exit;

}elseif($is_graph_query){

    $req_params['restapi'] = 1;
    $controller = ServiceFactory::fromLegacySystem($system)->graphController();
    $controller->output($req_params);
    $system->dbclose();
    exit;

}elseif($is_jobs_query){

    $factory = ServiceFactory::fromLegacySystem($system);
    // srv Smarty engine; the legacy renderer only converts templates on import/export.
    // Job types: report-preview, report-generate (plan 12), export (plan 13), website-build (plan 27b)
    // and record-action (plan 33).
    $controller = $factory->jobController(array_merge($factory->reportJobHandlers(
        $factory->reportRenderer(new hserv\report\SmartyReportRenderer($system)),
        new hserv\report\ReportRecordWriter($system)
    ), $factory->exportJobHandlers(), $factory->websiteJobHandlers(), $factory->recordActionJobHandlers()));
    $controller->handleRequest(
        $http_method,
        array_slice($requestUri, 4),
        $req_params,
        is_array($json) ? $json : null
    );
    $system->dbclose();
    exit;

}elseif($is_external_query){

    $controller = ServiceFactory::fromLegacySystem($system)->externalServiceController();
    $controller->handleRequest(
        $http_verb,
        array_slice($requestUri, 4),
        is_array($json) ? $json : null,
        array(
            'contentType' => $contentType,
            'origin' => $_SERVER['HTTP_ORIGIN'] ?? '',
            'host' => $_SERVER['HTTP_HOST'] ?? ''
        )
    );
    $system->dbclose();
    exit;

}elseif($record_entity !== null){

    $factory = ServiceFactory::fromLegacySystem($system);
    $entityId = (string)($requestUri[4] ?? '');
    $entityJob = Heurist\Records\Entity\RecordEntityRegistry::job($record_entity);
    $reportEngine = static function() use ($factory, $system): array {
        return array($factory->reportRenderer(new hserv\report\SmartyReportRenderer($system)), new hserv\report\ReportRecordWriter($system));
    };
    $factory->useReportEngine($reportEngine);
    $controller = $factory->recordEditController(new hserv\web\WebsiteDefinitions($system));
    $req_params['uploads'] = $_FILES;
    $entityRequest = array(
        'contentType' => $contentType,
        'origin' => $_SERVER['HTTP_ORIGIN'] ?? '',
        'host' => $_SERVER['HTTP_HOST'] ?? ''
    );
    if((string)($requestUri[5] ?? '') === 'execute' && ctype_digit($entityId) && $entityJob !== null){
        // the entity's job (e.g. website-build); state and result on /jobs/{id}
        if($controller->allowEntityExecute($record_entity, $http_verb, intval($entityId), $entityRequest)){
            list($reportRenderer, $reportWriter) = $reportEngine();
            $controller = $factory->jobController($record_entity === 'output'
                ? $factory->reportJobHandlers($reportRenderer, $reportWriter) : $factory->websiteJobHandlers());
            $controller->handleRequest('POST', array(), $req_params, array('type' => $entityJob,
                // a website build: the Generate options of the body (plan 27m §2.1)
                'params' => $record_entity === 'output' ? array('output' => intval($entityId))
                    : array('id' => intval($entityId), 'options' => is_array($json) ? $json : array())));
        }
    }else{
        $controller->handleEntityRequest($record_entity, $http_verb, array_slice($requestUri, 4), $req_params,
            is_array($json) ? $json : null, $entityRequest);
    }
    $system->dbclose();
    exit;

}elseif($is_record_presentation){

    $req_params['restapi'] = 1;
    $controller = ServiceFactory::fromLegacySystem($system)->recordPresentationController();
    $controller->handleRequest($recordPresentation, intval($requestUri[5]));

}elseif(in_array(@$requestUri[3], array('map', 'time'), true)) {

    $req_params['restapi'] = 1;

    if($requestUri[3]==='time'){
        $controller = ServiceFactory::fromLegacySystem($system)->timeDataController();
        $controller->output($req_params);

    }elseif(in_array(@$requestUri[4], array('document', 'layer'), true)){

        $controller = ServiceFactory::fromLegacySystem($system)->recordPresentationController();
        $controller->handleRequest((string)$requestUri[4], intval(@$requestUri[5]));

    }elseif(@$requestUri[4] === 'data'){
        // File-backed datasource: KML/KMZ/CSV/TSV/GeoJSON/SHP.
        // GET /api/{db}/map/data/{recID}?format=geojson|rawfile|source
        $controller = new LegacyMapDataController($system, $req_params);
        $controller->outputDataSource(intval(@$requestUri[5]));

    }else{
        // Ordinary Heurist record/query GeoJSON.
        $controller = ServiceFactory::fromLegacySystem($system)->mapDataController();
        $recordId = isset($requestUri[4]) && is_numeric($requestUri[4])
            ? intval($requestUri[4])
            : null;
        $controller->outputRecordGeoJson($req_params, $recordId);
    }

}elseif (@$requestUri[3]=='iiif') {

    // IIIF Presentation API routes, for example:
    //   /api/{db}/iiif/manifest/{manifestRecID}
    //   /api/{db}/iiif/manifest/{ulf_ObfuscatedFileID}
    //   /api/{db}/iiif/canvas/{ulf_ObfuscatedFileID}
    //   /api/{db}/iiif/canvas/{canvasRecID}       // alias; output id is canonical
    //   /api/{db}/iiif/annotations/{ulf_ObfuscatedFileID}
    //
    // Do not confuse /iiif/annotations/{fileObfuscatedId}, which is a linked
    // IIIF AnnotationPage for a Canvas/file, with /annotations/{annotationRecID},
    // which is the annotation-record REST API handled below by DbAnnotations.

    if($method=='search'){ //GET method
        $req_params['resource'] = @$requestUri[4];
        $req_params['id'] = @$requestUri[5];
        $req_params['restapi'] = 1; //set http response code

        include_once '../../hserv/controller/iiif_presentation.php';
    }else{
        exitWithError('Method not allowed', 405, array('Allow' => 'GET'));
    }

}elseif (@$entities[@$requestUri[3]]=='System') {
    //login and logout actions

    $system = new hserv\System();
    if( ! $system->init($req_params['db']) ){
        //get error and response
        $system->errorExitApi();//exit from script
    }

    if($requestUri[3]==='login'){
        if(!$system->doLogin(USanitize::inputString($req_params['fields']['login']??$req_params['login']??null),
                             $req_params['fields']['password']??$req_params['password']??null, 'shared'))
        {
            $system->errorExitApi();
        }else{
            $lifetime = time() + 24*60*60;     //day
            USystem::sessionUpdateCookies($lifetime);
        }

    }elseif($requestUri[3]==='logout'){
        $system->doLogout();
    }

    $system->dbclose();
}
else
{
    //action
    $requestedResource = @$requestUri[3];
    $req_params['entity'] = @$entities[$requestedResource];
    $req_params['a'] = $method;
    $req_params['restapi'] = 1; //set http response code

    // Modern public response format is initially limited to the four
    // definition resources. Explicit API response context tells the shared
    // entity search layer to retain its full internal result for formatting
    // at the entityScrud.php controller boundary.
    $definitionResources = array(
        'dbs' => 'databases',
        'databases' => 'databases',
        'rty' => 'rectypes',
        'rectypes' => 'rectypes',
        'dty' => 'fields',
        'fields' => 'fields',
        'trm' => 'terms',
        'terms' => 'terms',
        'trl' => 'termlinks',
        'termlinks' => 'termlinks',
        'rst' => 'recstructure',
        'recstructure' => 'recstructure'
    );

    if($method === 'search' && isset($definitionResources[$requestedResource])){
        $apiResponseContext = array(
            'mode' => 'collection',
            'entity' => $definitionResources[$requestedResource]
        );

        if($apiResponseContext['entity'] === 'recstructure'){
            // /recstructure/{recordTypeId} returns all fields for a record type.
            // /recstructure/{recordTypeId}/{detailTypeId} returns one field.
            if(isset($requestUri[4]) && $requestUri[4] !== ''){
                $req_params['rst_RecTypeID'] = $requestUri[4];
                $apiResponseContext['recordTypeId'] = intval($requestUri[4]);
            }
            if(isset($requestUri[5]) && $requestUri[5] !== ''){
                $req_params['rst_DetailTypeID'] = $requestUri[5];
                $apiResponseContext['detailTypeId'] = intval($requestUri[5]);
                $apiResponseContext['mode'] = 'item';
            }
            if(!isset($req_params['details'])){
                $req_params['details'] = 'structure';
            }
        }elseif(isset($requestUri[4]) && $requestUri[4] !== ''){
            $primaryFields = array(
                'rectypes' => 'rty_ID',
                'fields' => 'dty_ID',
                'terms' => 'trm_ID',
                'databases' => 'sys_Database'
            );
            $req_params[$primaryFields[$apiResponseContext['entity']]] = $requestUri[4];
            $apiResponseContext['mode'] = 'item';
        }

        $req_params['api_response_context'] = $apiResponseContext;
    }

    // Public term-link filters use concise API parameter names.
    if(in_array($requestedResource, array('trl', 'termlinks'), true)){
        if(isset($req_params['parentId'])){
            $req_params['trl_ParentID'] = $req_params['parentId'];
        }
        if(isset($req_params['termId'])){
            $req_params['trl_TermID'] = $req_params['termId'];
        }
    }

    if(@$requestUri[3]=='annotations'){
        // Supported annotation API paths:
        //   /api/{db}/annotations/pages?uri={canvasUri}
        //   /api/{db}/annotations/{annotationId}
        //   /api/{db}/annotations/{manifestRecID}/pages?uri={canvasUri}
        //   /api/{db}/annotations/{manifestRecID}/{annotationId}
        if(isset($requestUri[5])){
            if($method!=='search'){ //temporary remarked - to show all annotations per canvas
                $req_params['manifestRecID'] = intval($requestUri[4]);    
            }
            $req_params['recID'] = $requestUri[5];
        }elseif(isset($requestUri[4])){
            // A single path segment after /annotations is the annotation id,
            // not a Manifest id. Manifest-scoped routes always have two
            // segments: /annotations/{manifestRecID}/pages or
            // /annotations/{manifestRecID}/{annotationId}.
            $req_params['recID'] = $requestUri[4];
        }

        if(intval(@$req_params['manifestRecID'])>0){
            if(!isset($req_params['fields']) || !is_array($req_params['fields'])){
                $req_params['fields'] = array();
            }
            $req_params['fields']['manifestRecID'] = intval($req_params['manifestRecID']);
        }

        if($method=='add' || $method=='save'){
            if(!isset($req_params['fields']) || !is_array($req_params['fields'])){
                $req_params['fields'] = array();
            }
            // This API route is used by the Mirador annotation adapter.
            // DbAnnotations decides the actual state from this source marker.
            if(!isset($req_params['fields']['source'])){
                $req_params['fields']['source'] = 'mirador';
            }
        }
    }elseif(@$requestUri[4]!=null && !isset($definitionResources[$requestedResource])){
      $req_params['recID'] = $requestUri[4];
    }

    if($req_params['entity']=='Records'){
        $isRecordQueryRequest = !isset($requestUri[4]);

        if($isRecordQueryRequest){
            // POST /records uses a read contract, not the generic entity-write
            // fields object. Restore its explicit query parameters from JSON.
            if(is_array($json)){
                foreach(array(
                    'query', 'q', 'ids', 'fields', 'detail', 'resolveDetails', 'defs', 'limit', 'offset',
                    'sort', 'filter', 'debug'
                ) as $key){
                    if(array_key_exists($key, $json)){ $req_params[$key] = $json[$key]; }
                }
            }
            $controller = ServiceFactory::fromLegacySystem($system)->recordQueryController();
            $controller->output($req_params);
            $system->dbclose();
            exit;
        }

        if($method=='search' && is_numeric($requestUri[4]) && intval($requestUri[4]) > 0){
            // GET /records/{id}: the /records record object and meta (srv), with
            // fields (default _all), detail=ids, resolveDetails and defs.
            // GET /records/{id}/{field}: one field, by local id or concept code (plan 28 §9.4).
            $controller = ServiceFactory::fromLegacySystem($system)->recordQueryController();
            if(isset($requestUri[5]) && $requestUri[5] !== ''){
                $controller->outputField($req_params, intval($requestUri[4]), (string)$requestUri[5]);
            }else{
                $controller->outputItem($req_params, intval($requestUri[4]));
            }
            $system->dbclose();
            exit;
        }

        if($method=='search'){
            // Public records API always returns the stable JSON representation.
            // Export-specific options remain available to direct/internal
            // record_output.php callers but are not part of this API contract.
            $req_params['format'] = 'json';
            unset($req_params['fmt'], $req_params['extended'], $req_params['depth'], $req_params['linkmode']);

            $apiResponseContext = array(
                'entity' => 'records',
                'mode' => isset($requestUri[4]) && $requestUri[4] !== '' ? 'item' : 'collection'
            );
            include_once '../../hserv/controller/record_output.php';
        }else{
            exitWithError('Method not allowed', 405, array('Allow' => 'GET'));
        }
    }else{
        include_once '../../hserv/controller/entityScrud.php';
    }
}
exit;

/**
 * ADDED:
 * Authenticate current API request from Authorization: Bearer <jwt>
 * and set current user into System.
 *
 * @param hserv\System $system
 * @return void
 */
function authenticateApiRequestWithJwt($system){

    global $jwt_Secret;

    if(!isset($jwt_Secret) || strlen($jwt_Secret) < 8){
        // An explicit credential must not fall back to cookie authentication.
        if(UJwt::get_auth_header()){
            exitWithError('Invalid token', 401, ['WWW-Authenticate' => 'Bearer error="invalid_token"']);
        }
        return;
    }

    $auth = UJwt::get_auth_header();
    if(!$auth){
        return;
    }

    if(!preg_match('/^Bearer\s+(.+)$/i', $auth, $m)){
        exitWithError('Invalid Authorization header', 401, [
            'WWW-Authenticate' => 'Bearer error="invalid_request"'
        ]);
    }

    global $method, $http_verb;
    $requiredScope = $method === 'search' && in_array($http_verb, ['GET', 'HEAD'], true)
        ? 'read:data' : 'write:data';
    try {
        UJwt::authenticateApiToken($system, $m[1], $jwt_Secret, $requiredScope);
    } catch (\DomainException $error) {
        $code = $error->getCode() === 403 ? 403 : 401;
        exitWithError($error->getMessage(), $code, [
            'WWW-Authenticate' => $code === 403
                ? 'Bearer error="insufficient_scope"' : 'Bearer error="invalid_token"'
        ]);
    }
}

/**
 * Outputs a JSON error message and exits the script.
 *
 * Sets the HTTP response code and content type, then prints a JSON
 * encoded error message before terminating the script.
 *
 * @param string $message The error message.
 * @param int $code The HTTP status code.
 * @param array $headers Optional response headers.
 * @return void
 */
function exitWithError($message, $code, $headers = array(), $error_code = null){

    if($error_code === null){
        if($code === 401 || $code === 403){
            $error_code = HEURIST_REQUEST_DENIED;
        }elseif($code === 404){
            $error_code = HEURIST_NOT_FOUND;
        }elseif($code === 409){
            $error_code = HEURIST_ACTION_BLOCKED;
        }elseif($code >= 500){
            $error_code = HEURIST_SYSTEM_FATAL;
        }else{
            $error_code = HEURIST_INVALID_REQUEST;
        }
    }

    header(HEADER_CORS_POLICY);
    header(CTYPE_JSON);

    foreach($headers as $k => $v){
        header("$k: $v");
    }

    http_response_code($code);
    print json_encode(array(
        'status' => $code,
        'error' => $error_code,
        'message' => $message
    ));
    exit;
}

/**
 * Converts an HTTP method to a corresponding action string.
 *
 * Maps HTTP methods (GET, POST, PUT, DELETE) to internal action
 * identifiers ('search', 'add', 'save', 'delete').
 *
 * @param string $method The HTTP method string.
 * @return string|null The corresponding action string, or null if the method is not recognized.
 */
function getAction($method){
    if($method=='GET'){
        return 'search';
    }elseif($method=='POST'){ // add new
        return 'add';
    }elseif($method=='PUT'){ // replace
        return 'save';
    }elseif($method=='DELETE'){
        return 'delete';
    }else{
        return null;
    }
}
?>
