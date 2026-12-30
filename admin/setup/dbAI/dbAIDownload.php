<?php
/**
 * Download a ZIP containing the AI design instructions and either the core
 * definitions (no db parameter) or the current database's full structure XML.
 *
 * @project     Heurist academic knowledge management system
 * @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
 */
require_once __DIR__.'/../../../autoload.php';
require_once __DIR__.'/dbAICommon.php';
dbAIRequireEnabled();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit;
}

$currentDatabase = array_key_exists('db', $_GET);
if ($currentDatabase) {
    if (!is_string($_GET['db']) || trim($_GET['db']) === '') {
        http_response_code(400);
        exit('A valid database name is required.');
    }
    // Require manager access to the named database, using the normal session.
    $_REQUEST['db'] = $_GET['db'];
    define('MANAGER_REQUIRED', 1);
    require_once __DIR__.'/../../../hclient/framecontent/initPageMin.php';
}

$instructions = __DIR__.'/dbAIDesignPrompts.md';
$coreDefinitions = __DIR__.'/../dbcreate/coreDefinitions.txt';
$zipPath = false;

try {
    if (!class_exists('ZipArchive') || !is_readable($instructions)
        || (!$currentDatabase && !is_readable($coreDefinitions))) {
        throw new RuntimeException('AI design package files or ZIP support are unavailable.');
    }

    $structure = null;
    if ($currentDatabase) {
        // Use the canonical exporter, without any user/group data or subset
        // parameters supplied by the request. Do not make a loopback HTTP call.
        define('HEURIST_AI_DESIGN_STRUCTURE_EXPORT', true);
        ob_start();
        try {
            require __DIR__.'/../../../hserv/structure/export/getDBStructureAsXML.php';
            $structure = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        // Do not distribute a partial export or an HTML/error response.
        $xml = $structure ? @simplexml_load_string($structure, 'SimpleXMLElement', LIBXML_NONET) : false;
        if ($xml === false || $xml->getName() !== 'hml_structure' || isset($xml->error)) {
            throw new RuntimeException('Unable to export the database structure.');
        }
        unset($xml);
    }

    // Use the existing private scratch directory for database downloads and
    // the server's standard temporary directory for the public core package.
    $scratchDir = $currentDatabase ? HEURIST_SCRATCH_DIR : HEURIST_SCRATCHSPACE_DIR;
    if (!is_dir($scratchDir) || !is_writable($scratchDir)) {
        throw new RuntimeException('AI design scratch directory is unavailable.');
    }
    $zipPath = @tempnam($scratchDir, 'dbai_');
    if ($zipPath === false) {
        throw new RuntimeException('Unable to create the AI design package.');
    }
    register_shutdown_function(static function () use ($zipPath) {
        if (is_file($zipPath)) {
            @unlink($zipPath);
        }
    });

    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Unable to open the AI design ZIP archive.');
    }
    $added = $zip->addFile($instructions, 'dbAIDesignPrompts.md');
    if ($currentDatabase) {
        $added = $zip->addFromString('Database_Structure.xml', $structure) && $added;
    } else {
        $added = $zip->addFile($coreDefinitions, 'coreDefinitions.txt') && $added;
    }
    if (!$zip->close() || !$added) {
        throw new RuntimeException('Unable to complete the AI design package.');
    }

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="Heurist_AI_database_design.zip"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: '.filesize($zipPath));
    readfile($zipPath);
} catch (Throwable $e) {
    error_log('AI database design download: '.$e->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Unable to prepare the AI database design package. Please contact Heurist support.';
    }
} finally {
    if ($zipPath !== false && is_file($zipPath)) {
        @unlink($zipPath);
    }
}
