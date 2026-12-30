<?php
/**
 * Common helpers for the experimental AI database design assistant.
 *
 * @project     Heurist academic knowledge management system
 * @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
 */

function dbAIIsEnabled(): bool
{
    global $experimental;
    return isset($experimental) && $experimental === true;
}

function dbAIRequireEnabled(): void
{
    if (!dbAIIsEnabled()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        echo HEURIST_EXPERIMENTAL_UNAVAILABLE_MESSAGE;
        exit;
    }
}

/**
 * With no database, download the core definitions; otherwise export the
 * selected database's current structure. The endpoint enforces access itself.
 */
function dbAIDownloadUrl(?string $database = null): string
{
    $url = HEURIST_BASE_URL.'admin/setup/dbAI/dbAIDownload.php';
    return $database === null ? $url : $url.'?db='.rawurlencode($database);
}
