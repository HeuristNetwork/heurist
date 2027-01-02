<?php
/**
 * Local HML structure import (Design > AI assist).
 *
 * Like DbsImport (HML record import / Browse templates), import groups and
 * vocabularies, then types, fields and placements, using source -> local ID
 * maps. Unlike remote template import, the source is untrusted local XML and
 * existing definitions are never rewritten. The plan is also used read-only
 * for preview; the exact same merge is run inside a transaction on approval.
 *
 * @project Heurist academic knowledge management system
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
 */
class XmlStructureImport
{
    public const MAX_BYTES = 8 * 1024 * 1024;
    private const TABLES = [
        'RecTypeGroups'=>'rtg', 'DetailTypeGroups'=>'dtg', 'VocabularyGroups'=>'vcg',
        'Ontologies'=>'ont', 'RecTypes'=>'rty', 'Terms'=>'trm', 'DetailTypes'=>'dty',
        'RecStructure'=>'rst', 'TermsLinks'=>'trl', 'RelationshipConstraints'=>'rcs'
    ];
    // These are not database structure needed for the AI design workflow.
    private const IGNORED = [
        'FileExtToMimetype', 'Translations', 'Dashboard', 'CalcFunctions', 'Crosswalk', 'URLPrefixes',
        'UGrps', 'UsrGrpLinks', 'HyperlinkFilters', 'Tags'
    ];
    private const HEADERS = ['HeuristBaseURL', 'HeuristDBName', 'HeuristProgVersion', 'HeuristDBVersion'];
    private array $source = [], $target = [], $columns = [], $map = [], $new = [], $report = [], $warnings = [];
    private array $metadata = [];
    private int $temporaryId = 0;
    private bool $apply = false;
    private $system;
    private $db;
    private int $dbId;

    public function __construct($system)
    {
        $this->system = $system;
        $this->db = $system->getMysqli();
        $this->dbId = (int)$system->settings->get('sys_dbRegisteredID');
    }

    private static function fail(string $message): void
    {
        throw new InvalidArgumentException($message);
    }

    /** Parse only the structure-export dialect, not HML records, XSD or SQL. */
    public static function parse(string $xml, bool $legacy = false): array
    {
        if (strlen($xml) > self::MAX_BYTES || trim($xml) === '') {
            self::fail('Choose a non-empty XML file no larger than 8 MB.');
        }
        // No DTD, entity definitions, external resources or XInclude.
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $xml)) {
            self::fail('DTD and entity declarations are not allowed.');
        }
        $old = libxml_use_internal_errors(true);
        try {
            $doc = new DOMDocument();
            if (!$doc->loadXML($xml, LIBXML_NONET) || $doc->doctype) {
                $err = libxml_get_last_error();
                self::fail('Invalid XML'.($err ? ' at line '.$err->line.': '.trim($err->message) : '.'));
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($old);
        }
        $root = $doc->documentElement;
        if ($root->tagName !== 'hml_structure' || $root->namespaceURI) {
            self::fail('Expected a Heurist structure XML file (hml_structure), not a data export or an XML Schema (XSD).');
        }
        $encoding = $root->getAttribute('textEncoding');
        if ($encoding && !in_array($encoding, ['mysql', 'xml'], true)) {
            self::fail('Unknown structure text encoding.');
        }
        $legacy = $encoding === 'mysql' || (!$encoding && $legacy);
        $result = ['rows'=>[], 'metadata'=>[], 'warnings'=>[]];
        $seen = [];
        $count = 0;
        foreach ($root->childNodes as $section) {
            if (!$section instanceof DOMElement) { continue; }
            $name = $section->tagName;
            if ($section->namespaceURI || isset($seen[$name])) {
                self::fail('Repeated or namespaced XML section: '.$name);
            }
            $seen[$name] = true;
            if (in_array($name, self::HEADERS, true)) {
                $result['metadata'][$name] = trim(self::scalar($section));
                continue;
            }
            if (in_array($name, self::IGNORED, true)) {
                if ($section->getElementsByTagName('*')->length) {
                    $result['warnings'][] = $name.' is not imported.';
                }
                continue;
            }
            if (!isset(self::TABLES[$name])) {
                self::fail('Unsupported XML section: '.$name);
            }
            $p = self::TABLES[$name];
            foreach ($section->childNodes as $element) {
                if (!$element instanceof DOMElement) { continue; }
                if ($element->tagName !== $p || $element->namespaceURI || ++$count > 30000) {
                    self::fail('Unexpected row or too many definitions in '.$name.'.');
                }
                $row = [];
                foreach ($element->childNodes as $field) {
                    if (!$field instanceof DOMElement) { continue; }
                    $key = $field->tagName;
                    if ($field->namespaceURI || !preg_match('/^'.$p.'_[A-Za-z0-9]+$/D', $key) || array_key_exists($key, $row)) {
                        self::fail('Unexpected or repeated column: '.$key);
                    }
                    $value = self::scalar($field);
                    if ($field->getAttribute('nil') === 'true') {
                        if ($value !== '') { self::fail('Non-empty nil value: '.$key); }
                        $value = null;
                    } elseif ($legacy) {
                        // Undo only the MySQL escape sequences used by the old
                        // exporter. SQL is never executed from XML.
                        $value = strtr($value, ["\\\\"=>"\\", "\\'"=>"'", '\\"'=>'"', '\\n'=>"\n",
                            '\\r'=>"\r", '\\0'=>"\0", '\\Z'=>"\x1a"]);
                    }
                    if ($value !== null && strpos($value, "\0") !== false) {
                        self::fail('NUL character in '.$key);
                    }
                    $row[$key] = $value;
                }
                $id = self::id($row[$p.'_ID'] ?? null, $p.'_ID');
                if (isset($result['rows'][$p][$id])) { self::fail('Duplicate '.$p.' ID '.$id); }
                $result['rows'][$p][$id] = $row;
            }
        }
        if (!$count) { self::fail('No importable definitions found.'); }
        if (!isset($seen['TermsLinks']) && !empty($result['rows']['trm'])) {
            $result['warnings'][] = 'This file has no TermsLinks section. Vocabulary parent-child hierarchies are imported; any additional term references in the original database are not available.';
        }
        return $result;
    }

    private static function scalar(DOMElement $element): string
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement || $child instanceof DOMEntityReference) {
                self::fail('Expected plain text in '.$element->tagName.'.');
            }
        }
        return $element->textContent;
    }

    private static function id($value, string $where, bool $optional = false): int
    {
        if ($optional && ($value === null || $value === '' || preg_match('/^0+$/D', (string)$value))) { return 0; }
        if (!preg_match('/^[0-9]{1,10}$/D', (string)$value) || (int)$value < 1 || (int)$value > 4294967295) {
            self::fail('Invalid identifier in '.$where.'.');
        }
        return (int)$value;
    }

    /** Read actual table schemas; no identifier from an upload goes into SQL. */
    private function loadTarget(bool $lock): void
    {
        foreach (self::TABLES as $name=>$p) {
            $table = 'def'.$name;
            $this->columns[$p] = [];
            $res = $this->db->query('SHOW FULL COLUMNS FROM '.$table);
            if (!$res) { throw new RuntimeException('Cannot read '.$table); }
            while ($col = $res->fetch_assoc()) { $this->columns[$p][$col['Field']] = $col; }
            $res->close();
            $res = $this->db->query('SELECT * FROM '.$table.' ORDER BY '.$p.'_ID'.($lock ? ' FOR UPDATE' : ''));
            if (!$res) { throw new RuntimeException('Cannot read '.$table); }
            $this->target[$p] = [];
            while ($row = $res->fetch_assoc()) { $this->target[$p][(int)$row[$p.'_ID']] = $row; }
            $res->close();
        }
    }

    private function fingerprint(): string
    {
        return hash('sha256', serialize($this->target));
    }

    /**
     * Preview performs no SQL writes. Commit rechecks the fingerprint with
     * definition rows locked, then applies the same plan in one transaction.
     */
    public function run(array $parsed, ?string $expectedFingerprint = null): array
    {
        $this->apply = $expectedFingerprint !== null;
        $this->source = $parsed['rows'];
        $this->metadata = $parsed['metadata'];
        $this->warnings = $parsed['warnings'];
        $this->map = $this->new = $this->report = [];
        $this->temporaryId = 0;
        if ($this->apply && !$this->db->begin_transaction()) {
            throw new RuntimeException('Could not start the structure import transaction.');
        }
        try {
            $this->loadTarget($this->apply);
            $fingerprint = $this->fingerprint();
            if ($this->apply && !hash_equals($expectedFingerprint, $fingerprint)) {
                self::fail('The database structure changed after preview. Please preview the file again.');
            }
            $version = $this->metadata['HeuristDBVersion'] ?? '';
            if ($version !== '' && (!preg_match('/^\d+(?:\.\d+){1,3}$/D', $version)
                || version_compare($version, getDbVersion($this->db), '>'))) {
                self::fail('This file requires a newer or unrecognised database structure version: '.$version);
            }
            if ($version === '') { $this->warnings[] = 'No database version provided; definitions are checked against the current database schema.'; }

            $this->validateRows();
            $this->merge();
            if ($this->apply && !$this->db->commit()) {
                throw new RuntimeException('Could not commit the structure import.');
            }
        } catch (Throwable $e) {
            if ($this->apply) { $this->db->rollback(); }
            throw $e;
        }
        if ($this->apply) {
            try { $this->system->cleanDefCache(); }
            catch (Throwable $e) {
                error_log('XML structure import cache refresh: '.$e->getMessage());
                $this->warnings[] = 'The structure was imported, but its cache could not be refreshed. Contact the administrator.';
            }
        }
        return ['fingerprint'=>$fingerprint, 'report'=>$this->report,
            'warnings'=>array_values(array_unique($this->warnings)), 'metadata'=>$this->metadata];
    }

    private function validateRows(): void
    {
        foreach ($this->source as $p=>&$rows) {
            $concepts = [];
            foreach ($rows as $id=>&$row) {
                foreach ($row as $key=>&$val) {
                    $col = $this->columns[$p][$key] ?? null;
                    if (!$col) { self::fail('Unknown column '.$key.' in '.$p.' #'.$id.'.'); }
                    if ($key === $p.'_ID' || str_ends_with($key, '_Modified') || $val === null) { continue; }
                    $type = $col['Type'];
                    if ($val === '' && (!preg_match('/^(varchar|char|text|.*text)/i', $type))) {
                        // Old XML exports NULL as an empty element.
                        $val = $col['Null'] === 'YES' ? null : $col['Default'];
                        continue;
                    }
                    if (preg_match('/^(tinyint|smallint|mediumint|int|bigint)/i', $type)) {
                        if (!preg_match('/^-?[0-9]+$/D', $val)) { self::fail('Expected an integer in '.$key.' (#'.$id.').'); }
                        $val = (int)$val;
                        $bits = ['tinyint'=>8, 'smallint'=>16, 'mediumint'=>24, 'int'=>32, 'bigint'=>63];
                        preg_match('/^[a-z]+/i', $type, $m);
                        $unsigned = str_contains($type, 'unsigned');
                        $bounds = $bits[strtolower($m[0])];
                        if ($val < ($unsigned ? 0 : -2**($bounds-1)) || $val > 2**($unsigned ? $bounds : $bounds-1)-1) {
                            self::fail('Number outside permitted range in '.$key.' (#'.$id.').');
                        }
                    } elseif (str_starts_with($type, 'enum(')) {
                        preg_match_all("/'([^']*)'/", $type, $matches);
                        if (!in_array($val, $matches[1], true)) { self::fail('Invalid value for '.$key.' (#'.$id.'): '.$val); }
                    } elseif (preg_match('/^(varchar|char)\((\d+)\)/i', $type, $m)
                        && mb_strlen($val) > (int)$m[2]) {
                        self::fail('Text too long for '.$key.' (#'.$id.').');
                    }
                    if (is_string($val) && preg_match('/(?:URL|URI)$/i', $key)
                        && preg_match('/^\s*(?:javascript|vbscript|data|file):/i', html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) {
                        self::fail('Unsafe URL in '.$key.' (#'.$id.').');
                    }
                    // Ordinary descriptive markup is supported; active content is not.
                    if (is_string($val) && preg_match('/<\s*\/?\s*(script|iframe|object|embed|svg|math|style|link|meta|form|base|input|button)\b|\bon[a-z]+\s*=|\b(?:javascript|vbscript)\s*:|(?:href|src)\s*=\s*[\x22\x27]?\s*data\s*:/i',
                        html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) {
                        self::fail('Active content is not permitted in '.$key.' (#'.$id.').');
                    }
                }
                unset($val);
                if (in_array($p, ['rty', 'dty', 'trm', 'ont'], true)) {
                    $concept = $this->concept($p, $row, $id);
                    if ($concept && isset($concepts[$concept])) {
                        self::fail('Duplicate originating concept code '.$concept.' in '.$p.'.');
                    }
                    if ($concept) { $concepts[$concept] = true; }
                }
            }
            unset($row);
        }
        unset($rows);
    }

    private static function nameKey(string $name): string { return mb_strtolower(trim($name)); }

    private function name(array $row, string $key): string
    {
        $value = trim((string)($row[$key] ?? ''));
        if ($value === '') { self::fail('Missing '.$key.'.'); }
        return $value;
    }

    private function concept(string $p, array $row, int $id, bool $target = false): string
    {
        $origin = (int)($row[$p.'_OriginatingDBID'] ?? 0);
        $code = (int)($row[$p.'_IDInOriginatingDB'] ?? 0);
        if ($origin && !$code) { self::fail('Incomplete originating concept code for '.$p.' #'.$id.'.'); }
        if (!$origin && $target && $this->dbId > 0) { return $this->dbId.'-'.$id; }
        return $origin ? $origin.'-'.$code : '';
    }

    private function ref(string $p, $value, string $where, bool $optional = false): ?int
    {
        $id = self::id($value, $where, $optional);
        if (!$id) { return null; }
        if (!isset($this->map[$p][$id])) { self::fail('Missing referenced '.$p.' #'.$id.' in '.$where.'. Include its definition in the XML.'); }
        return $this->map[$p][$id];
    }

    private function csv(string $p, $value, string $where): ?string
    {
        if ($value === null || trim((string)$value) === '') { return null; }
        $ids = [];
        foreach (explode(',', (string)$value) as $v) { $ids[] = $this->ref($p, trim($v), $where); }
        return implode(',', array_unique($ids));
    }

    // Current vocabulary assignments are single IDs. Legacy JSON trees and
    // comma-separated IDs are also accepted, remapping keys and values once.
    private function terms($value, string $where): ?string
    {
        if ($value === null || trim((string)$value) === '') { return null; }
        $value = trim((string)$value);
        if ($value[0] !== '{' && $value[0] !== '[') { return $this->csv('trm', $value, $where); }
        $tree = json_decode($value, false, 64, JSON_THROW_ON_ERROR);
        $walk = function ($node) use (&$walk, $where) {
            if ($node instanceof stdClass) {
                $out = new stdClass();
                foreach ($node as $key=>$child) {
                    $out->{(string)$this->ref('trm', $key, $where)} = $walk($child);
                }
                return $out;
            }
            if (is_array($node)) { return array_map($walk, $node); }
            if ($node === null || $node === '') { return $node; }
            return (string)$this->ref('trm', $node, $where);
        };
        return json_encode($walk($tree), JSON_THROW_ON_ERROR);
    }

    private function note(string $p, int $id, string $label, string $action, int $target): void
    {
        $this->report[] = ['kind'=>$p, 'source'=>$id, 'label'=>$label, 'action'=>$action,
            'target'=>$target > 0 ? $target : null];
    }

    /** Concept code has precedence; provisional definitions may reuse by
     * name only (terms must also have the same parent). Never match bare IDs. */
    private function match(string $p, int $id, array $row, string $nameKey, bool $conceptual = true): ?int
    {
        $name = $this->name($row, $nameKey);
        $code = $conceptual ? $this->concept($p, $row, $id) : '';
        $byCode = $byName = [];
        foreach ($this->target[$p] as $tid=>$existing) {
            if ($code && $tid > 0 && $this->concept($p, $existing, $tid, true) === $code) { $byCode[] = $tid; }
            if ($p === 'trm' && (int)($row['trm_ParentTermID'] ?? 0) !== (int)($existing['trm_ParentTermID'] ?? 0)) { continue; }
            if (self::nameKey($name) === self::nameKey((string)$existing[$nameKey])) { $byName[] = $tid; }
        }
        if (count($byCode)>1 || count($byName)>1) { self::fail('Ambiguous existing definition: '.$name.'.'); }
        if ($byCode) {
            $tid = $byCode[0];
            if ($byName && $byName[0] !== $tid) { self::fail('Name and concept code identify different definitions: '.$name.'.'); }
        } elseif ($byName) {
            $tid = $byName[0];
            if ($code) { self::fail('Name conflict for '.$name.' (concept '.$code.'). Use the existing concept code or a different name.'); }
        } else { return null; }
        if ($tid < 0 || in_array($tid, $this->map[$p] ?? [], true)) { self::fail('Duplicate source definition: '.$name.'.'); }
        foreach (['dty_Type', 'trm_Domain', 'rtg_Domain', 'vcg_Domain', 'rty_Type', 'rty_FlagAsFieldset'] as $key) {
            if (array_key_exists($key, $row) && (string)$row[$key] !== (string)($this->target[$p][$tid][$key] ?? '')) {
                self::fail('Incompatible existing definition: '.$name.' ('.$key.').');
            }
        }
        if ($p === 'trm' && (int)($row['trm_ParentTermID'] ?? 0) !== (int)($this->target[$p][$tid]['trm_ParentTermID'] ?? 0)) {
            self::fail('The existing term '.$name.' has a different owning parent. Its hierarchy will not be changed.');
        }
        if ($name !== (string)$this->target[$p][$tid][$nameKey]) {
            $name .= ' → '.$this->target[$p][$tid][$nameKey];
        }
        $this->note($p, $id, $name, 'Reuse unchanged', $tid);
        return $tid;
    }

    /** Actual writes use the same structure library as DbsImport. Additional
     * export columns not handled by that library use bound parameters; only
     * newly inserted rows may be extended. */
    private function insert(string $p, int $id, array $row, string $label): int
    {
        unset($row[$p.'_ID'], $row[$p.'_Modified'], $row[$p.'_LocallyModified'], $row[$p.'_locallyModified']);
        foreach ($row as $key=>$value) {
            if ($value === null && $this->columns[$p][$key]['Null'] === 'NO') { unset($row[$key]); }
        }
        // Purify descriptive HTML in new definitions, using the same
        // sanitizer as other Heurist content tools. Raw XML entities were
        // decoded by DOM; plain text is not passed through the HTML cleaner.
        foreach ($row as $key=>&$value) {
            if (is_string($value) && preg_match('/<\s*\/?[a-z][^>]*>/i', $value)) {
                if (!preg_match('/(?:Description|HelpText|Documentation)$/i', $key)) {
                    self::fail('HTML markup is not permitted in '.$key.' ('.$label.').');
                }
                $original = $value;
                \hserv\utilities\USanitize::purifyHTML($value);
                if ($value !== $original) {
                    $this->warnings[] = 'HTML in '.$key.' for '.$label.' was sanitised.';
                }
            }
        }
        unset($value);
        if ($this->apply) {
            $tid = $this->insertUsingStructureLibrary($p, $row);
        } else {
            $tid = --$this->temporaryId;
        }
        $this->target[$p][$tid] = $row + [$p.'_ID'=>$tid];
        $this->new[$p][$id] = $tid;
        $this->note($p, $id, $label, 'Add', $tid);
        return $tid;
    }

    private function table(string $p): string { return 'def'.array_search($p, self::TABLES, true); }

    private function write(string $sql, array $values, bool $insert = false): int
    {
        $params = [str_repeat('s', count($values)), ...array_values($values)];
        $result = mysql__exec_param_query($this->db, $sql, $params, true);
        if (!is_numeric($result) || ($insert && $result < 1)) { throw new RuntimeException('Database refused a structure change.'); }
        return (int)$result;
    }

    private function patch(string $p, int $id, array $row): void
    {
        if (!$row) { return; }
        $this->target[$p][$id] = array_replace($this->target[$p][$id], $row);
        if (!$this->apply) { return; }
        // No updates to existing definitions (only newly allocated IDs).
        if (!in_array($id, $this->new[$p] ?? [], true)) { throw new LogicException('Not a newly imported definition.'); }
        $set = implode(',', array_map(fn($key)=>'`'.$key.'`=?', array_keys($row)));
        $this->write('UPDATE '.$this->table($p).' SET '.$set.' WHERE '.$p.'_ID=?', [...array_values($row), $id]);
    }

    private function insertUsingStructureLibrary(string $p, array $row): int
    {
        global $rtyColumnNames, $dtyColumnNames, $trmColumnNames;
        // Structure library also assigns local concept codes to new definitions.
        $known = match ($p) {
            'rty'=>$rtyColumnNames, 'dty'=>$dtyColumnNames, 'trm'=>$trmColumnNames, default=>null
        };
        if ($known !== null) {
            $standard = array_intersect_key($row, $known);
            // Fieldsets are not set by createDetailTypes; supplied after creation.
            if ($p === 'dty') { unset($standard['dty_FieldSetRectypeID']); }
            $names = array_keys($standard);
            $values = array_values($standard);
            $result = match ($p) {
                'rty'=>createRectypes($names, [['common'=>$values]], false, false),
                'dty'=>createDetailTypes($names, ['common'=>$values]),
                'trm'=>updateTerms($names, null, $values, $this->db)
            };
            if (!is_numeric($result) || !$result) { throw new RuntimeException('Cannot add '.$p.': '.strip_tags((string)$result)); }
            $tid = abs((int)$result);
            $extra = array_diff_key($row, $standard);
            if ($extra) {
                $set = implode(',', array_map(fn($key)=>'`'.$key.'`=?', array_keys($extra)));
                $this->write('UPDATE '.$this->table($p).' SET '.$set.' WHERE '.$p.'_ID=?', [...array_values($extra), $tid]);
            }
            return $tid;
        }
        // The legacy importer does not preserve all exported columns in these
        // tables, so use its parameterised SQL helper on live-validated columns.
        $keys = implode(',', array_map(fn($key)=>'`'.$key.'`', array_keys($row)));
        $tid = $this->write('INSERT INTO '.$this->table($p).' ('.$keys.') VALUES ('
            .implode(',', array_fill(0, count($row), '?')).')', $row, true);
        if ($p === 'ont' && empty($row['ont_OriginatingDBID'])) {
            $this->write('UPDATE defOntologies SET ont_OriginatingDBID=?,ont_IDInOriginatingDB=?,ont_NameInOriginatingDB=? WHERE ont_ID=?',
                [$this->dbId, $tid, $row['ont_ShortName'], $tid]);
        }
        return $tid;
    }

    private function add(string $p, int $id, array $row, string $nameKey, bool $conceptual = true): int
    {
        $name = $this->name($row, $nameKey);
        $tid = $this->match($p, $id, $row, $nameKey, $conceptual);
        if ($tid === null) {
            if ($conceptual && $this->dbId > 0 && (int)($row[$p.'_OriginatingDBID'] ?? 0) === $this->dbId) {
                self::fail('Unknown concept code from the target database for '.$name.'. New definitions must have no originating database ID.');
            }
            if ($p === 'trm' && !empty($row['trm_Code'])) {
                foreach ($this->target['trm'] as $term) {
                    if ((int)($term['trm_ParentTermID'] ?? 0) === (int)($row['trm_ParentTermID'] ?? 0)
                        && self::nameKey((string)($term['trm_Code'] ?? '')) === self::nameKey($row['trm_Code'])) {
                        self::fail('Duplicate term code in the same branch: '.$row['trm_Code']);
                    }
                }
            }
            if ($conceptual && $this->concept($p, $row, $id) && empty($row[$p.'_NameInOriginatingDB'])) {
                $row[$p.'_NameInOriginatingDB'] = $name;
            }
            if ($conceptual && !$this->concept($p, $row, $id)) {
                // A provisional identity belongs to the target, not to the
                // fictitious source IDs used in the AI-generated file.
                $row[$p.'_OriginatingDBID'] = null;
                $row[$p.'_IDInOriginatingDB'] = null;
            }
            $tid = $this->insert($p, $id, $row, $name);
        }
        return $this->map[$p][$id] = $tid;
    }

    private function merge(): void
    {
        foreach (['rtg'=>'rtg_Name', 'dtg'=>'dtg_Name', 'vcg'=>'vcg_Name', 'ont'=>'ont_ShortName'] as $p=>$name) {
            foreach ($this->source[$p] ?? [] as $id=>$row) {
                if ($p === 'dtg') { $row['dtg_Description'] = $row['dtg_Description'] ?? ''; }
                if ($p === 'ont') { $row['ont_FullName'] = $row['ont_FullName'] ?? $this->name($row, $name); }
                $this->add($p, $id, $row, $name, $p === 'ont');
            }
        }
        foreach ($this->source['rty'] ?? [] as $id=>$row) {
            $row['rty_RecTypeGroupID'] = $this->ref('rtg', $row['rty_RecTypeGroupID'] ?? null, 'rty_RecTypeGroupID');
            $row['rty_RecTypeModelIDs'] = $this->csv('rtg', $row['rty_RecTypeModelIDs'] ?? null, 'rty_RecTypeModelIDs');
            $row['rty_Description'] = $row['rty_Description'] ?? '';
            $row['rty_Type'] = $row['rty_Type'] ?? 'normal';
            $row['rty_FlagAsFieldset'] = $row['rty_FlagAsFieldset'] ?? 0;
            $row['rty_TitleMask'] = ''; // resolved after all fields have been attached
            unset($row['rty_CanonicalTitleMask']);
            $tid = $this->add('rty', $id, $row, 'rty_Name');
            if (isset($this->new['rty'][$id]) && !empty($row['rty_AlternativeRecEditor'])) {
                self::fail('Alternative record editors are not imported ('.$row['rty_Name'].').');
            }
        }
        $pending = $this->source['trm'] ?? [];
        while ($pending) {
            $next = [];
            foreach ($pending as $id=>$row) {
                $parent = self::id($row['trm_ParentTermID'] ?? null, 'trm_ParentTermID', true);
                if ($parent && !isset($this->map['trm'][$parent])) {
                    if (!isset($this->source['trm'][$parent])) { self::fail('Missing parent term #'.$parent.'.'); }
                    $next[$id] = $row;
                    continue;
                }
                $row['trm_ParentTermID'] = $parent ? $this->map['trm'][$parent] : null;
                $row['trm_OntID'] = $this->ref('ont', $row['trm_OntID'] ?? null, 'trm_OntID', true) ?? 0;
                $row['trm_VocabularyGroupID'] = $this->ref('vcg', $row['trm_VocabularyGroupID'] ?? null, 'trm_VocabularyGroupID', true) ?? 0;
                $row['trm_Domain'] = $row['trm_Domain'] ?? 'enum';
                if ($parent && $row['trm_Domain'] !== ($this->target['trm'][$row['trm_ParentTermID']]['trm_Domain'] ?? 'enum')) {
                    self::fail('Term domain differs from its parent (#'.$id.').');
                }
                $row['trm_Depth'] = $parent ? (int)($this->target['trm'][$row['trm_ParentTermID']]['trm_Depth'] ?? 1)+1 : 1;
                if ($row['trm_Depth'] > 64) { self::fail('Vocabulary hierarchy too deep.'); }
                $row['trm_ChildCount'] = 0;
                $row['trm_AddedByImport'] = 1;
                $row['trm_InverseTermID'] = null;
                $tid = $this->add('trm', $id, $row, 'trm_Label');
                // The normal defTerms insert trigger creates the owning link.
                if (isset($this->new['trm'][$id]) && $parent) {
                    $this->target['trl'][--$this->temporaryId] = ['trl_ParentID'=>$row['trm_ParentTermID'], 'trl_TermID'=>$tid];
                }
            }
            if (count($next) === count($pending)) { self::fail('Circular term parent hierarchy.'); }
            $pending = $next;
        }
        foreach ($this->source['trm'] ?? [] as $id=>$row) {
            $inverse = self::id($row['trm_InverseTermID'] ?? null, 'trm_InverseTermID', true);
            if (!$inverse) { continue; }
            $tid = $this->map['trm'][$id];
            $iid = $this->ref('trm', $inverse, 'trm_InverseTermID');
            if (self::id($this->source['trm'][$inverse]['trm_InverseTermID'] ?? null, 'inverse term', true) !== $id) {
                self::fail('Inverse term definitions must be reciprocal (#'.$id.').');
            }
            if (isset($this->new['trm'][$id]) && isset($this->new['trm'][$inverse])) {
                $this->patch('trm', $tid, ['trm_InverseTermID'=>$iid]);
            } elseif ((int)($this->target['trm'][$tid]['trm_InverseTermID'] ?? 0) !== $iid) {
                self::fail('An inverse relationship would change an existing term (#'.$id.').');
            }
        }
        foreach ($this->source['dty'] ?? [] as $id=>$row) {
            $this->name($row, 'dty_Type');
            $row['dty_DetailTypeGroupID'] = $this->ref('dtg', $row['dty_DetailTypeGroupID'] ?? null, 'dty_DetailTypeGroupID');
            $row['dty_PtrTargetRectypeIDs'] = $this->csv('rty', $row['dty_PtrTargetRectypeIDs'] ?? null, 'dty_PtrTargetRectypeIDs');
            $row['dty_FieldSetRectypeID'] = $this->ref('rty', $row['dty_FieldSetRectypeID'] ?? null, 'dty_FieldSetRectypeID', true);
            foreach (['dty_JsonTermIDTree', 'dty_TermIDTreeNonSelectableIDs'] as $key) {
                $row[$key] = $this->terms($row[$key] ?? null, $key);
            }
            $tid = $this->add('dty', $id, $row, 'dty_Name');
            if (!isset($this->new['dty'][$id])) {
                foreach (['dty_PtrTargetRectypeIDs', 'dty_FieldSetRectypeID', 'dty_JsonTermIDTree', 'dty_TermIDTreeNonSelectableIDs'] as $key) {
                    if ((string)$row[$key] !== (string)($this->target['dty'][$tid][$key] ?? '')) {
                        $this->warnings[] = 'Existing base field '.$row['dty_Name'].' has different pointer or vocabulary settings; the existing settings take precedence.';
                        break;
                    }
                }
            }
        }
        foreach ($this->source['rst'] ?? [] as $id=>$row) {
            $rty = self::id($row['rst_RecTypeID'] ?? null, 'rst_RecTypeID');
            $dty = self::id($row['rst_DetailTypeID'] ?? null, 'rst_DetailTypeID');
            $row['rst_RecTypeID'] = $this->ref('rty', $rty, 'rst_RecTypeID');
            $row['rst_DetailTypeID'] = $this->ref('dty', $dty, 'rst_DetailTypeID');
            $label = $this->source['rty'][$rty]['rty_Name'].' / '.($row['rst_DisplayName'] ?? $this->source['dty'][$dty]['dty_Name']);
            $existing = $this->findPair('rst', ['rst_RecTypeID'=>$row['rst_RecTypeID'], 'rst_DetailTypeID'=>$row['rst_DetailTypeID']]);
            if ($existing !== null) {
                if ($existing < 0 || in_array($existing, $this->new['rst'] ?? [], true)) { self::fail('Duplicate field placement: '.$label); }
                $this->note('rst', $id, $label, 'Reuse unchanged', $existing);
                continue;
            }
            if (!empty($row['rst_CalcFunctionID']) || !empty($row['rst_CalcFieldMask'])
                || !empty($row['rst_PointerBrowseFilter']) || $this->source['dty'][$dty]['dty_Type'] === 'calculated') {
                self::fail('Calculated fields and pointer browse filters require manual configuration: '.$label.'.');
            }
            $row['rst_DisplayName'] = $row['rst_DisplayName'] ?? $this->source['dty'][$dty]['dty_Name'];
            $row['rst_DisplayDetailTypeGroupID'] = $this->ref('dtg', $row['rst_DisplayDetailTypeGroupID'] ?? null, 'rst_DisplayDetailTypeGroupID', true);
            $row['rst_PtrFilteredIDs'] = $this->csv('rty', $row['rst_PtrFilteredIDs'] ?? null, 'rst_PtrFilteredIDs');
            foreach (['rst_FilteredJsonTermIDTree', 'rst_TermIDTreeNonSelectableIDs'] as $key) {
                $row[$key] = $this->terms($row[$key] ?? null, $key);
            }
            $type = $this->source['dty'][$dty]['dty_Type'];
            if (isset($row['rst_DefaultValue']) && $row['rst_DefaultValue'] !== '') {
                if (in_array($type, ['enum', 'relmarker', 'relationtype'], true)) {
                    $row['rst_DefaultValue'] = $this->terms($row['rst_DefaultValue'], 'rst_DefaultValue');
                } elseif (in_array($type, ['resource', 'file'], true)) {
                    self::fail('Record and file defaults cannot be imported: '.$label.'.');
                }
            }
            if (isset($row['rst_NumericLargestValueUsed'])) {
                $row['rst_NumericLargestValueUsed'] = 0; // preserve enabled auto-increment, not live counter
            }
            if (!empty($row['rst_MaxValues']) && (int)($row['rst_MinValues'] ?? 0) > (int)$row['rst_MaxValues']) {
                self::fail('Minimum repeat count exceeds maximum: '.$label.'.');
            }
            if (!isset($this->new['rty'][$rty]) && ($row['rst_RequirementType'] ?? '') === 'required') {
                $this->warnings[] = 'A required field will be added to an existing record type: '.$label.'. Existing records are not populated.';
            }
            $this->insert('rst', $id, $row, $label);
        }
        foreach ($this->source['trl'] ?? [] as $id=>$row) {
            $row['trl_ParentID'] = $this->ref('trm', $row['trl_ParentID'] ?? null, 'trl_ParentID');
            $row['trl_TermID'] = $this->ref('trm', $row['trl_TermID'] ?? null, 'trl_TermID');
            $existing = $this->findPair('trl', ['trl_ParentID'=>$row['trl_ParentID'], 'trl_TermID'=>$row['trl_TermID']]);
            if ($existing !== null) { continue; }
            if ($this->hasTermPath($row['trl_TermID'], $row['trl_ParentID'])) { self::fail('A term reference would form a circular vocabulary.'); }
            $this->insert('trl', $id, $row, 'Term reference #'.$id);
        }
        foreach ($this->new['trm'] ?? [] as $id=>$tid) {
            $count = 0;
            foreach ($this->target['trl'] as $link) {
                if ((int)$link['trl_ParentID'] === $tid) { $count++; }
            }
            // This historic signed tinyint counter is not authoritative.
            $this->patch('trm', $tid, ['trm_ChildCount'=>min(127, $count)]);
        }
        foreach ($this->source['rcs'] ?? [] as $id=>$row) {
            foreach (['rcs_SourceRectypeID'=>'rty', 'rcs_TargetRectypeID'=>'rty', 'rcs_TermID'=>'trm'] as $key=>$p) {
                $row[$key] = $this->ref($p, $row[$key] ?? null, $key, true);
            }
            $existing = $this->findPair('rcs', array_intersect_key($row, array_flip(['rcs_SourceRectypeID', 'rcs_TargetRectypeID', 'rcs_TermID'])));
            if ($existing !== null) {
                if ($existing < 0 || in_array($existing, $this->new['rcs'] ?? [], true)) { self::fail('Duplicate relationship constraint #'.$id.'.'); }
                $this->note('rcs', $id, 'Relationship constraint #'.$id, 'Reuse unchanged', $existing);
            } else {
                $this->insert('rcs', $id, $row, 'Relationship constraint #'.$id);
            }
        }
        foreach ($this->new['rty'] ?? [] as $id=>$tid) {
            $mask = $this->source['rty'][$id]['rty_TitleMask'] ?? null;
            if ($mask !== null) {
                preg_match_all('/(?<=[\[.])(?:0-)?([0-9]+)(?=\]|\.)/', $mask, $matches);
                foreach ($matches[1] as $sourceField) {
                    if (!isset($this->map['dty'][(int)$sourceField])) {
                        self::fail('Title mask refers to missing source field #'.$sourceField.' for '.$this->source['rty'][$id]['rty_Name'].'.');
                    }
                }
            }
            if ($mask === null) {
                $this->warnings[] = 'No title mask specified for '.$this->source['rty'][$id]['rty_Name'].'; [id] will be used until you set a title mask.';
            }
        }
        if ($this->apply) { $this->saveTitleMasks(); }
    }

    private function findPair(string $p, array $keys): ?int
    {
        foreach ($this->target[$p] as $id=>$row) {
            $matches = true;
            foreach ($keys as $key=>$value) {
                if ((int)($row[$key] ?? 0) !== (int)$value) { $matches = false; break; }
            }
            if ($matches) { return $id; }
        }
        return null;
    }

    private function hasTermPath(int $start, int $end): bool
    {
        $seen = [];
        $pending = [$start];
        while ($pending) {
            $id = array_pop($pending);
            if ($id === $end) { return true; }
            if (isset($seen[$id])) { continue; }
            $seen[$id] = true;
            foreach ($this->target['trl'] as $row) {
                if ((int)$row['trl_ParentID'] === $id) { $pending[] = (int)$row['trl_TermID']; }
            }
        }
        return false;
    }

    private function saveTitleMasks(): void
    {
        TitleMask::set_fields_correspondence($this->map['dty'] ?? []);
        try {
            foreach ($this->new['rty'] ?? [] as $id=>$tid) {
                $mask = $this->source['rty'][$id]['rty_TitleMask'] ?? '[id]';
                if ($mask === '') { continue; }
                // The exported canonical mask uses single dots, whereas
                // TitleMask mode 1 expects double-dot human-readable paths.
                // Only convert known canonical-style bracket expressions.
                $mask = preg_replace_callback('/\[([^\[\]]+)\]/', function ($m) {
                    $path = $m[1];
                    if (preg_match('/^(?:[0-9]+-)?[0-9]+\.(?!\.)[0-9a-z{}.-]+$/iD', $path)
                        && !str_contains($path, '..')) {
                        $path = str_replace('.', '..', $path);
                    }
                    $path = preg_replace_callback('/\{(?:0-)?([0-9]+)\}/', function ($r) {
                        $source = (int)$r[1];
                        if (!isset($this->map['rty'][$source])) { self::fail('Missing record type #'.$source.' in title mask.'); }
                        return '{'.$this->map['rty'][$source].'}';
                    }, $path);
                    $path = preg_replace('/(?:^|(?<=\.))0-(\d+)(?=$|\.)/', '$1', $path);
                    return '['.$path.']';
                }, $mask);
                $coded = TitleMask::execute($mask, $tid, 1, null, ERROR_REP_MSG);
                if (is_array($coded) || !$coded) {
                    self::fail('Invalid title mask for '.$this->source['rty'][$id]['rty_Name'].'. '.(is_array($coded) ? strip_tags(implode(' ', $coded)) : ''));
                }
                $this->patch('rty', $tid, ['rty_TitleMask'=>$coded]);
            }
        } finally {
            TitleMask::set_fields_correspondence(null);
        }
    }
}
