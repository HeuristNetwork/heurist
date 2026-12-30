<?php
/**
 * Design > AI assist > AI database design assistant.
 *
 * @project     Heurist academic knowledge management system
 * @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
 */
define('PDIR', '../../../');
define('MANAGER_REQUIRED', 1);

require_once __DIR__.'/../../../autoload.php';
require_once __DIR__.'/dbAICommon.php';
dbAIRequireEnabled();

require_once __DIR__.'/../../../hclient/framecontent/initPageMin.php';

$dbAIDownloadUrl = dbAIDownloadUrl($system->dbname());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex,nofollow">
    <title>AI database design assistant</title>
    <?php include_once __DIR__.'/../../../hclient/framecontent/initPageCss.php'; ?>
</head>
<body class="popup ui-heurist-design" style="margin:15px 20px !important; color:black">
    <div class="banner">
        <h2>AI database design assistant</h2>
    </div>
    <div style="width:90%;max-width:900px">
        <?php include __DIR__.'/dbAIDesignIntro.php'; ?>
    </div>
</body>
</html>
