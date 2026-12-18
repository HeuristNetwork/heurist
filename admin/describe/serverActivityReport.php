<?php
/**
 * serverActivityReport.php - Instructions for generating a privileged server report.
 * @project Heurist academic knowledge management system
 * @package Admin
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
 *
 * Use the same authorization as dbStatistics.php. The browser does not execute
 * commands, request SSH credentials, or have access to the diagnostic files.
 */
define('ADMIN_PWD_REQUIRED', 1);
define('MANAGER_REQUIRED', 1);
define('PDIR', '../../');
require_once __DIR__.'/../../hclient/framecontent/initPageMin.php';

header('Cache-Control: no-store');
$script = dirname(__DIR__, 2).'/server_management/code_setup_and_monitor/server-config-report.sh';
$command = 'sudo bash '.escapeshellarg($script).' 0 new';
$prompt = 'Analyse this output from a Heurist server and report on any issues, including the following reported issue:'
    ."\n\n[Describe the issue, time, database, Heurist version, operation, expected and actual results. Attach relevant screenshots and error messages.]"
    ."\n\nIdentify likely causes, supporting evidence and recommended corrective actions. Distinguish confirmed problems from hypotheses. Note any missing diagnostic information.";
function reportEscape($value) {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex,nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Heurist server activity report</title>
    <?php include_once __DIR__.'/../../hclient/framecontent/initPageCss.php'; ?>
    <style>
        .report-instructions {max-width: 850px; margin: 20px auto; padding: 0 20px 24px; line-height: 1.5;}
        .report-instructions h3 {margin: 22px 0 6px;}
        .report-instructions p {margin: 8px 0;}
        .report-instructions textarea {width: 100%; box-sizing: border-box; padding: 8px; resize: vertical; font-family: monospace;}
        .report-instructions button {margin: 5px 0 0;}
    </style>
</head>
<body class="popup">
    <div class="banner"><h2>Server activity log (for issue resolution)</h2></div>
    <main class="report-instructions">
        <p>This report collects server configuration, current activity, resource usage and recent errors. It helps system administrators investigate performance, lockups, database errors, permissions and other operational problems. It does not repair or reconfigure the server.</p>
        <h3>1. Reproduce the issue</h3>
        <p>If safe, reproduce the problem immediately before running the script, or run it while the issue is occurring. For example, reproduce a lockup, slow operation or incorrect result. Note the time, database, Heurist version and operation, and capture relevant screenshots, browser console errors and error messages.</p>
        <h3>2. Generate a fresh report</h3>
        <p>Open your normal SSH terminal and connect to the server using an account with sudo privileges. Run the following command on the server:</p>
        <textarea id="report-command" readonly rows="3"><?php echo reportEscape($command); ?></textarea>
        <button type="button" data-copy="report-command">Copy command</button>
        <?php if (!is_file($script)) { ?>
            <p><strong>Note:</strong> The script is not present in this installation. Ask the administrator to install it or use the path to another up-to-date installation on the server.</p>
        <?php } ?>
        <p>The script prints the full pathname of the report in <code>/var/log/heurist/server-reports/</code>. Nightly reports are also stored there. Reports are retained for 30 days.</p>
        <h3>3. Retrieve the report</h3>
        <p>Reports are readable only by root. To retrieve a report, copy it into a private file owned by your SSH account. Replace REPORT_FILENAME.txt with the filename printed by the script:</p>
        <textarea id="report-retrieve" readonly rows="4">report_copy=$(mktemp "$HOME/heurist-server-report.XXXXXXXX.txt") &amp;&amp;
sudo cat -- /var/log/heurist/server-reports/REPORT_FILENAME.txt &gt; "$report_copy" &amp;&amp;
printf '%s\n' "$report_copy"</textarea>
        <button type="button" data-copy="report-retrieve">Copy retrieval command</button>
        <p>Use your usual SFTP or SCP client to download the printed file to your computer. Remove the private copy from the server when no longer needed. Do not copy it into a web-accessible directory.</p>
        <h3>4. Analyse the report</h3>
        <p>Examine the report yourself or attach it to an AI assistant with an instruction such as the following. Include relevant screenshots and the description of the reported issue.</p>
        <textarea id="report-prompt" readonly rows="8"><?php echo reportEscape($prompt); ?></textarea>
        <button type="button" data-copy="report-prompt">Copy AI instruction</button>
        <p><strong>Confidentiality:</strong> review the report before sharing. Logs may contain database names, internal paths, IP addresses, SQL fragments or personal information. Remove any sensitive information not needed for the diagnosis. Follow your organisation's rules for external AI services.</p>
        <p id="copy-status" role="status" aria-live="polite"></p>
    </main>
    <script>
        // Clipboard API on HTTPS; otherwise leave the text selected for copying.
        document.querySelectorAll('button[data-copy]').forEach(function(button) {
            button.addEventListener('click', async function() {
                const field = document.getElementById(button.dataset.copy);
                const status = document.getElementById('copy-status');
                field.focus(); field.select();
                try {
                    await navigator.clipboard.writeText(field.value);
                    status.textContent = 'Copied to clipboard.';
                } catch (error) {
                    status.textContent = 'Text selected. Use your normal Copy command.';
                }
            });
        });
    </script>
</body>
</html>
