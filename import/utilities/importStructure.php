<?php
/**
 * Design > AI assist > Import structure (XML).
 *
 * @project Heurist academic knowledge management system
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
 */
define('PDIR', '../../');
define('MANAGER_REQUIRED', 1);

require_once __DIR__.'/../../autoload.php';
require_once __DIR__.'/../../admin/setup/dbAI/dbAICommon.php';
dbAIRequireEnabled();
require_once __DIR__.'/../../hclient/framecontent/initPageMin.php';
require_once __DIR__.'/../../hserv/structure/import/XmlStructureImport.php';
require_once __DIR__.'/../../hserv/structure/edit/saveStructureLib.php';

header('Cache-Control: no-store');
$mysqli = $system->getMysqli(); // shared structure library uses global connection
$locked = \hserv\synchronisation\SyncFeature::isStructureLocked($system);
$session = $system->session();
$dbname = $system->dbname();
$dbkey = $system->dbnameFull();
$user = $system->getUserId();
$key = 'ai_structure_import';
$stage = 'upload';
$error = '';
$result = null;
$filename = '';
$token = bin2hex(random_bytes(32));
$state = ['token'=>$token, 'user'=>$user, 'expires'=>time()+1800];

function structureImportEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if (!$locked && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // Atomically consume the single-use form token before preview or import.
    $submitted = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';
    $prior = $session->updateDb($dbkey, function (&$dbSession) use ($key, $submitted, $user) {
        $prior = $dbSession[$key] ?? null;
        if (!$prior || $prior['expires'] < time() || $prior['user'] !== $user
            || !hash_equals($prior['token'], $submitted)) { return null; }
        unset($dbSession[$key]);
        return $prior;
    });
    try {
        if (!$prior) {
            throw new InvalidArgumentException('This import form has expired or was opened in another tab. Please choose the file again.');
        }
        $action = $_POST['action'] ?? '';
        if ($action === 'preview') {
            $upload = $_FILES['structure'] ?? null;
            if (!$upload || $upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])
                || $upload['size'] > XmlStructureImport::MAX_BYTES) {
                throw new InvalidArgumentException('Choose an XML file up to 8 MB (the server upload limit may be lower).');
            }
            $xml = file_get_contents($upload['tmp_name'], false, null, 0, XmlStructureImport::MAX_BYTES+1);
            if ($xml === false) { throw new RuntimeException('Unable to read the uploaded file.'); }
            $parsed = XmlStructureImport::parse($xml, isset($_POST['legacy']));
            $result = (new XmlStructureImport($system))->run($parsed);
            $filename = basename($upload['name']);
            $state += ['parsed'=>$parsed, 'fingerprint'=>$result['fingerprint'], 'filename'=>$filename];
            $stage = 'preview';
        } elseif ($action === 'import') {
            if (!isset($prior['parsed'], $prior['fingerprint']) || ($_POST['confirm'] ?? '') !== '1') {
                throw new InvalidArgumentException('Preview the structure and confirm the proposed changes before importing.');
            }
            // The uploaded file and target snapshot are bound to the session,
            // database, user and one-time token; no request IDs are trusted.
            $filename = $prior['filename'];
            $result = (new XmlStructureImport($system))->run($prior['parsed'], $prior['fingerprint']);
            $stage = 'done';
        } elseif ($action !== 'cancel') {
            throw new InvalidArgumentException('Unknown import action.');
        }
    } catch (InvalidArgumentException | JsonException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('XML structure import '.$dbname.': '.$e->getMessage());
        $error = 'The structure import could not be completed. Any uncommitted changes were rolled back. Check the server error log or contact the database administrator.';
    }
}

if (!$locked && !$session->setDbValue($dbkey, $key, $state)) {
    $error = 'Cannot establish an import session. Please log in again.';
    $stage = 'blocked';
}

$labels = ['rtg'=>'Record type groups', 'dtg'=>'Field type groups', 'vcg'=>'Vocabulary groups',
    'ont'=>'Ontologies', 'rty'=>'Record types', 'trm'=>'Vocabularies and terms', 'dty'=>'Base field types',
    'rst'=>'Fields in record types', 'trl'=>'Additional term references', 'rcs'=>'Relationship constraints'];
$counts = [];
foreach ($result['report'] ?? [] as $entry) {
    $kind = $entry['kind'];
    if (!isset($counts[$kind])) { $counts[$kind] = ['Add'=>0, 'Reuse unchanged'=>0]; }
    $counts[$kind][$entry['action']]++;
}
$adds = array_sum(array_column($counts, 'Add'));
$e = 'structureImportEscape';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex,nofollow">
    <title>Import structure (XML)</title>
    <?php include_once __DIR__.'/../../hclient/framecontent/initPageCss.php'; ?>
    <style>
        .xml-import {max-width:1000px;line-height:1.55}
        .xml-import fieldset{margin:16px 0;padding:14px;border:1px solid #bbb}
        .xml-import table{border-collapse:collapse;width:100%;margin:12px 0}
        .xml-import th,.xml-import td{padding:5px 9px;border-bottom:1px solid #ddd;text-align:left;overflow-wrap:anywhere}
        .xml-import .number{text-align:right}
        .xml-import .notice{background:#f5f0d7;padding:12px;margin:12px 0}
        .xml-import .error{background:#fce5e6;padding:12px;margin:12px 0}
        .xml-import .success{background:#e5f2e3;padding:12px;margin:12px 0}
        .xml-import .actions{display:flex;align-items:center;gap:12px;margin:16px 0;flex-wrap:wrap}
        .xml-import details{margin:12px 0}
        .xml-import summary{cursor:pointer;font-weight:bold}
        .xml-import button{padding:5px 14px;cursor:pointer}
    </style>
</head>
<body class="popup ui-heurist-design" style="margin:15px 20px !important;color:black">
<div class="xml-import">
    <div class="banner"><h2>Import structure (XML)</h2></div>
    <p>Import database structure definitions into <strong><?= $e($dbname) ?></strong> from a Heurist structure XML file, for example one produced by the AI database design assistant.</p>
    <?php if ($locked): ?>
        <div class="notice" role="alert">This is a satellite database. Its structure is controlled by the master database; perform the import on the master.</div>
    <?php else: ?>
        <?php if ($error): ?><div class="error" role="alert"><?= $e($error) ?></div><?php endif; ?>
        <?php if ($stage === 'upload'): ?>
            <p>This imports the structure (record types, base fields, fields in record types, groups, vocabularies, terms and relationship constraints), <strong>not records, media files or user accounts.</strong> It accepts the Heurist <code>hml_structure</code> format, as downloaded via Design &gt; Download &gt; Structure (XML), not an arbitrary XML schema (XSD).</p>
            <p>Like Browse templates, the importer matches existing definitions by their originating concept codes. Definitions without a registered concept code can reuse an existing definition with the same name (terms must have the same owning parent). Different concept codes with the same name are reported as conflicts.</p>
            <p>Existing definitions are not renamed, removed or overwritten. New fields may be added to existing record types and new terms to existing vocabularies. Review the preview and make a safeguard backup before importing into an important database.</p>
            <form method="post" enctype="multipart/form-data" action="?db=<?= rawurlencode($dbname) ?>">
                <input type="hidden" name="token" value="<?= $e($token) ?>">
                <input type="hidden" name="action" value="preview">
                <fieldset>
                    <legend>1. Select the XML structure file</legend>
                    <label for="structure">XML file (up to 8 MB)</label><br>
                    <input type="file" id="structure" name="structure" accept=".xml,application/xml,text/xml" required>
                    <p><label><input type="checkbox" name="legacy" value="1"> File is an older, unmarked Heurist export (undo MySQL text escaping)</label></p>
                    <p class="heurist-helper3">Leave unchecked for AI-generated XML. Newly marked exports specify their text encoding automatically.</p>
                </fieldset>
                <div class="actions"><button type="submit" class="ui-button ui-widget ui-corner-all">Validate and preview</button></div>
            </form>
            <details><summary>What is not imported?</summary>
                <p>Records, media, icons, accounts, dashboards, mappings, translations and calculation functions are not imported. New calculated fields, alternate record editors, pointer browse filters and record/file defaults must be configured manually. All definitions referred to by new pointers, groups, terms and fieldsets must be present in the XML.</p>
            </details>
        <?php elseif ($stage === 'preview' || $stage === 'done'): ?>
            <div class="<?= $stage === 'done' ? 'success' : 'notice' ?>" role="status">
                <?php if ($stage === 'done'): ?>
                    <strong>Structure import completed.</strong> <?= $adds ?> new definitions or placements added. Existing definitions retained. No records imported.
                <?php else: ?>
                    <strong>Preview — no database changes made.</strong> <?= $adds ?> new definitions or placements proposed.
                <?php endif; ?>
            </div>
            <p><strong>File:</strong> <?= $e($filename) ?>
                <?php if (!empty($result['metadata']['HeuristDBName'])): ?>
                    · Source database: <?= $e($result['metadata']['HeuristDBName']) ?>
                <?php endif; ?>
                <?php if (!empty($result['metadata']['HeuristDBVersion'])): ?>
                    · Structure version: <?= $e($result['metadata']['HeuristDBVersion']) ?>
                <?php endif; ?>
            </p>
            <table>
                <thead><tr><th>Definition</th><th class="number"><?= $stage === 'done' ? 'Added' : 'To add' ?></th><th class="number">Reused unchanged</th></tr></thead>
                <tbody>
                <?php foreach ($counts as $kind=>$count): ?>
                    <tr><td><?= $e($labels[$kind]) ?></td><td class="number"><?= $count['Add'] ?></td><td class="number"><?= $count['Reuse unchanged'] ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($result['warnings']): ?>
                <div class="notice"><strong>Please note</strong><ul>
                    <?php foreach ($result['warnings'] as $warning): ?><li><?= $e($warning) ?></li><?php endforeach; ?>
                </ul></div>
            <?php endif; ?>
            <details open><summary><?= $stage === 'done' ? 'Import report' : 'Proposed additions' ?></summary>
                <table>
                    <thead><tr><th>Definition</th><th>Source ID</th><th>Name</th><?php if ($stage === 'done'): ?><th>Local ID</th><?php endif; ?></tr></thead>
                    <tbody>
                    <?php foreach ($result['report'] as $entry): if ($entry['action'] !== 'Add') {continue;} ?>
                        <tr><td><?= $e($labels[$entry['kind']]) ?></td><td><?= $entry['source'] ?></td><td><?= $e($entry['label']) ?></td><?php if ($stage === 'done'): ?><td><?= $entry['target'] ?></td><?php endif; ?></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
            <details><summary>Existing definitions to retain</summary>
                <table>
                    <thead><tr><th>Definition</th><th>Source ID</th><th>Name</th><th>Local ID</th></tr></thead>
                    <tbody>
                    <?php foreach ($result['report'] as $entry): if ($entry['action'] === 'Add') {continue;} ?>
                        <tr><td><?= $e($labels[$entry['kind']]) ?></td><td><?= $entry['source'] ?></td><td><?= $e($entry['label']) ?></td><td><?= $entry['target'] ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
            <?php if ($stage === 'preview' && $adds): ?>
                <form method="post" action="?db=<?= rawurlencode($dbname) ?>" id="confirm-import">
                    <input type="hidden" name="token" value="<?= $e($token) ?>">
                    <input type="hidden" name="action" value="import">
                    <fieldset><legend>2. Confirm import</legend>
                        <label><input type="checkbox" name="confirm" value="1" required> I have reviewed these additions and wish to import them into <?= $e($dbname) ?>.</label>
                        <p>Title masks and database constraints are checked when the changes are applied. If the structure changes after preview or an import error occurs, the import is stopped.</p>
                        <button class="ui-button ui-widget ui-corner-all" type="submit">Import structure</button>
                    </fieldset>
                </form>
            <?php endif; ?>
            <form method="post" action="?db=<?= rawurlencode($dbname) ?>">
                <input type="hidden" name="token" value="<?= $e($token) ?>">
                <button class="ui-button ui-widget ui-corner-all" name="action" value="cancel" type="submit"><?= $stage === 'preview' && $adds ? 'Cancel / choose another file' : 'Choose another file' ?></button>
            </form>
            <?php if ($stage === 'done'): ?>
                <p>Open Manage record types to review the imported structure. If a previously opened panel still shows the old definitions, refresh the Heurist page.</p>
                <script>
                try {
                    const host = window.parent.hWin || window.parent;
                    if (host.HAPI4) {
                        host.HAPI4.EntityMgr.emptyEntityData(null);
                        host.HAPI4.SystemMgr.get_defs_all(true, host.document);
                    }
                } catch (error) { /* Reload instructions remain visible. */ }
                </script>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
<script>
document.getElementById('confirm-import')?.addEventListener('submit', function () {
    this.querySelector('button').disabled = true;
    this.querySelector('button').textContent = 'Importing…';
});
</script>
</body>
</html>
