<?php
/**
 * Runs one legacy scheduled report for dailyCronJobs.php.
 * The parent process sets the deadline and reads the result from descriptor 3.
 */
if (PHP_SAPI !== 'cli') {
    exit('This function must be run from the shell');
}

$resultStream = fopen('php://fd/3', 'w');
if ($resultStream === false) {
    exit(2);
}

$request = json_decode(stream_get_contents(STDIN), true);
if (!is_string($request['db'] ?? null) || !is_array($request['params'] ?? null)) {
    exit(2);
}

require_once dirname(__DIR__, 3) . '/autoload.php';
require_once dirname(__DIR__, 3) . '/hserv/records/search/recordFile.php';

$system = new hserv\System();
if ($system->init($request['db'], true, false)) {
    $report = new hserv\report\ReportExecute($system);
    $report->setParameters($request['params']);
    $completed = $report->execute();
    $error = $report->getError();
} else {
    $completed = false;
    $error = $system->getErrorMsg();
}

fwrite($resultStream, json_encode(['completed' => $completed, 'error' => $error], JSON_INVALID_UTF8_SUBSTITUTE));
fclose($resultStream);
