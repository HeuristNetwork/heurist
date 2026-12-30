<?php
/**
 * Shared introductory text for the startup page and Design > AI assist.
 * The caller supplies $dbAIDownloadUrl, selecting the core or current structure.
 */
if (!isset($dbAIDownloadUrl)) {
    http_response_code(404);
    exit;
}
?>
<p>Use an AI assistant to help you design a Heurist database or extend an existing database structure.</p>
<p><a href="<?=htmlspecialchars($dbAIDownloadUrl, ENT_QUOTES, 'UTF-8')?>">Download AI database design instructions and structure (ZIP)</a>.
    Extract the two files and upload them together to your preferred AI assistant to start a guided conversation about your project and its database requirements.</p>
