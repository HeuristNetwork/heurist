<?php
/**
 * Generate the Heurist definitions exchange formats using an existing System.
 *
 * The public structure-export endpoints and the safeguard exporter share these
 * renderers. No HTTP request, header, session change or request-global mutation
 * is needed when producing structure files from an authenticated backup.
 *
 * Based on getDBStructureAsSQL.php and getDBStructureAsXML.php.
 * @project Heurist academic knowledge management system
 * @copyright (C) 2005-2023 University of Sydney, (C) 2024 onwards Heurist Network
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
 * @author Tom Murtagh, Kim Jackson, Stephen White, Artem Osmakov, Ian Johnson
 */
namespace hserv\structure\export;

use hserv\structure\ConceptCode;

class DbStructureExport
{
    private $system;
    private $mysqli;
    private $dbID;

    public function __construct($system)
    {
        $this->system = $system;
        $this->mysqli = $system->getMysqli();
        $this->dbID = $system->settings->get('sys_dbRegisteredID');
    }

    /**
     * Render the existing SQL definitions exchange format (HTML unless plain=1).
     * Strict mode aborts a safeguard if a table cannot be read.
     */
    public function outputSQL(array $options = [], bool $strict = false): void
    {
        $isHTML = ($options['plain'] ?? null) != 1;
        $pretty = !empty($options['pretty']);
        $eol = "<br>\n"; // Retain the exchange file's historical formatting.
        if ($isHTML) {
            print '<html><head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"></head><body>'."\n";
        }
        print '-- Heurist Definitions Exchange File  generated: '.date('d M Y @ H:i').$eol;
        print '-- Installation = '.HEURIST_BASE_URL.$eol;
        print '-- Database = '.$this->system->dbname().$eol;
        print '-- Program Version: '.HEURIST_VERSION.$eol;
        // The importer checks this line's format.
        print '-- Database Version: '.getDbVersion($this->mysqli);
        if ($isHTML) {
            print "<br><br>\n";
        }

        $tables = [
            ['RECORD TYPE GROUPS', 'defRecTypeGroups'],
            ['DETAIL TYPE GROUPS', 'defDetailTypeGroups'],
            ['VOCABULARY GROUPS', 'defVocabularyGroups'],
            ['ONTOLOGIES', 'defOntologies'],
            ['TERMS', 'defTerms'],
            ['TERMS REFERENCES', 'defTermsLinks', ', defTerms where trl_TermID=trm_ID AND trl_ParentID!=trm_ParentTermID'],
            ['RECORD TYPES', 'defRecTypes'],
            ['DETAIL TYPES', 'defDetailTypes'],
            ['RECORD STRUCTURE', 'defRecStructure'],
            ['RELATIONSHIP CONSTRAINTS', 'defRelationshipConstraints'],
            ['FILE EXTENSIONS TO MIME TYPES', 'defFileExtToMimetype'],
            ['Definitions translations', 'defTranslations'],
            ['SAVED SEARCHES', 'usrSavedSearches'],
            ['Dashboard entries', 'sysDashboard'],
            ['DEF CALC FUNCTIONS', 'defCalcFunctions'],
            ['DEF CROSSWALK', 'defCrosswalk'],
            ['DEF URL PREFIXES', 'defURLPrefixes']
        ];
        foreach ($tables as $table) {
            $this->printSQLTable($table[0], $table[1], $table[2] ?? '', $isHTML, $pretty, $strict);
        }
        if (!empty($options['includeUgrps'])) {
            if (!$this->system->isAdmin()) {
                print '<html><body><p>You do not have sufficient privileges to list users</p><p><a href='.HEURIST_BASE_URL.'>Return to Heurist</a></p></body></html>';
                return;
            }
            foreach ([
                ['Users and Groups', 'sysUGrps'],
                ['Users to Group membership and roles', 'sysUsrGrpLinks'],
                ["User's hyperlink filters", 'usrHyperlinkFilters'],
                ["User's tags", 'usrTags']
            ] as $table) {
                $this->printSQLTable($table[0], $table[1], '', $isHTML, $pretty, $strict);
            }
        }
        print "\n>>EndOfFile>>\n";
        if ($isHTML) {
            print '</body></html>';
        }
    }

    private function printSQLTable($desc, $table, $where, $isHTML, $pretty, $strict): void
    {
        print "\n\n\n-- $desc \n";
        if ($isHTML) {
            print '<p>';
        }
        $fields = mysql__select_assoc2($this->mysqli, 'SHOW COLUMNS FROM '.$table);
        if ($table === 'defTermsLinks') {
            array_shift($fields); // Do not export the primary key.
        }
        if (!$fields) {
            $this->sqlTableError($table, $strict);
            return;
        }
        $names = array_keys($fields);
        $columns = '`'.implode('`,`', $names).'`';
        print "-- $columns \n";
        $res = $this->mysqli->query("select $columns from $table".$where);
        if (!$res) {
            $this->sqlTableError($table, $strict);
            return;
        }

        if ($isHTML) {
            print '<p>';
        }
        print "\n>>StartData>>\n";
        $idField = $names[0];
        $prefix = substr($idField, 0, 3);
        try {
            while ($row = $res->fetch_assoc()) {
                if ($prefix === 'rty' && !($row[$idField] > 0)) {
                    continue;
                }
                $values = [];
                foreach ($fields as $field => $type) {
                    $values[] = $this->exchangeValue($row, $field, $type, $idField);
                }
                print "('".implode("','", $values)."'),";
                if ($pretty) {
                    print '<br>';
                }
            }
        } finally {
            $res->close();
        }
        print ">>EndData>>\n";
        if ($isHTML) {
            print '<p>&nbsp;<p>&nbsp;<p>';
        }
    }

    private function sqlTableError($table, $strict): void
    {
        if ($strict) {
            throw new \RuntimeException('Cannot export definitions table '.$table);
        }
        print '-- '.$this->mysqli->error;
    }

    private function exchangeValue($row, $field, $type, $idField)
    {
        $value = $row[$field];
        if (strpos($type, 'text') !== false || strpos($type, 'varchar') !== false) {
            return htmlspecialchars($this->mysqli->real_escape_string((string)$value));
        }
        if (strpos($field, 'OriginatingDBID') !== false && !($value > 0)) {
            return $this->dbID;
        }
        if (strpos($field, 'IDInOriginatingDB') !== false && $this->dbID > 0 && !($value > 0)) {
            return $row[$idField];
        }
        return $value;
    }

    /** Render the existing XML definitions exchange format, including subsets. */
    public function outputXML(array $options = []): void
    {
        $rtyIDs = $options['rty'] ?? null;
        $dtyIDs = $options['dty'] ?? null;
        $trmIDs = $options['trm'] ?? null;
        $subset = $rtyIDs !== null || $dtyIDs !== null || $trmIDs !== null;
        $extraTermIDs = [];
        $connected = ($options['connected_rty'] ?? null) == 1;
        $includeTerms = ($options['include_term'] ?? null) == 1;

        if ($rtyIDs !== null) {
            $rtyIDs = $this->prepareMixedIds('rty', $rtyIDs);
            if ($rtyIDs !== null && ($connected || $includeTerms)) {
                $this->getRelevantIDs($rtyIDs, $extraTermIDs, $connected, $includeTerms);
            }
        }
        if ($dtyIDs !== null) {
            $dtyIDs = $this->prepareMixedIds('dty', $dtyIDs);
        }
        if ($trmIDs !== null) {
            $trmIDs = $this->prepareMixedIds('trm', $trmIDs);
        }
        if ($subset && $extraTermIDs !== []) {
            $trmIDs = is_array($trmIDs) ? array_unique(array_merge($trmIDs, $extraTermIDs), SORT_NUMERIC) : $extraTermIDs;
        }

        print XML_HEADER;
        print "\n\n<hml_structure>";
        if ($subset && $rtyIDs === null && $dtyIDs === null && $trmIDs === null) {
            print "\n<error>Definition not found</error>\n</hml_structure>";
            return;
        }

        print "\n\n<!--Heurist Definitions Exchange File, generated: ".date('d M Y @ H:i')."-->";
        print "\n<HeuristBaseURL>".htmlspecialchars(HEURIST_BASE_URL, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</HeuristBaseURL>';
        print "\n<HeuristDBName>".htmlspecialchars($this->system->dbname(), ENT_XML1 | ENT_QUOTES, 'UTF-8').'</HeuristDBName>';
        print "\n<HeuristProgVersion>".HEURIST_VERSION.'</HeuristProgVersion>';
        print "\n<HeuristDBVersion>".getDbVersion($this->mysqli).'</HeuristDBVersion>';

        if (!$subset) {
            foreach (['defRecTypeGroups', 'defDetailTypeGroups', 'defVocabularyGroups', 'defOntologies'] as $table) {
                $this->printXMLTable($table);
            }
        }
        foreach ([
            ['defTerms', $trmIDs],
            ['defRecTypes', $rtyIDs],
            ['defDetailTypes', $dtyIDs],
            ['defRecStructure', $rtyIDs]
        ] as $table) {
            if (!$subset || $table[1] !== null) {
                $this->printXMLTable($table[0], $table[1]);
            }
        }
        if (!$subset) {
            foreach (['defRelationshipConstraints', 'defFileExtToMimetype', 'defTranslations', 'sysDashboard',
                'defCalcFunctions', 'defCrosswalk', 'defURLPrefixes'] as $table) {
                $this->printXMLTable($table);
            }
        }
        if (empty($options['includeUgrps'])) {
            print "\n\n<!-- User and group information not requested -->\n\n</hml_structure>";
            return;
        }
        if (!$this->system->isAdmin()) {
            print "\n\n<!-- You do not have sufficient privileges to list users and groups -->\n</hml_structure>";
            return;
        }
        if (!$subset) {
            foreach (['sysUGrps', 'sysUsrGrpLinks', 'usrHyperlinkFilters', 'usrTags'] as $table) {
                $this->printXMLTable($table);
            }
        }
        print "\n</hml_structure>";
    }

    private function printXMLTable($table, $ids = []): void
    {
        $tag = substr($table, 3);
        print "\n\n<$tag>";
        $fields = mysql__select_assoc2($this->mysqli, 'SHOW COLUMNS FROM '.$table);
        if (!$fields) {
            throw new \RuntimeException('Cannot read definitions table '.$table);
        }
        $names = array_keys($fields);
        $columns = '`'.implode('`,`', $names).'`';
        print "\n\n<!-- $columns -->";
        $idField = $names[0];
        $prefix = substr($idField, 0, 3);
        $where = '';
        if (!empty($ids)) {
            $filter = count($ids) === 1 ? '= '.reset($ids) : 'IN ('.implode(',', $ids).')';
            $where = ($prefix === 'rst' ? ' where rst_RecTypeID ' : " where $idField ").$filter;
        }
        $res = $this->mysqli->query("select $columns from $table$where");
        if (!$res) {
            throw new \RuntimeException('Cannot export definitions table '.$table);
        }
        try {
            while ($row = $res->fetch_assoc()) {
                if ($prefix === 'rty' && !($row[$idField] > 0)) {
                    continue;
                }
                print "<$prefix>";
                foreach ($fields as $field => $type) {
                    $value = $this->exchangeValue($row, $field, $type, $idField);
                    print "<$field>$value</$field>";
                }
                print "</$prefix>\n";
            }
        } finally {
            $res->close();
        }
        print "</$tag>";
    }

    private function prepareMixedIds(string $entity, $ids): ?array
    {
        $method = ['rty' => 'getRecTypeLocalID', 'dty' => 'getDetailTypeLocalID', 'trm' => 'getTermLocalID'][$entity];
        $parts = is_array($ids) ? $ids : explode(',', (string)$ids);
        $prepared = [];
        foreach ($parts as $part) {
            $id = (int)ConceptCode::$method($part);
            if ($id > 0) {
                $prepared[] = $id;
            }
        }
        return $prepared ?: null;
    }

    private function getRelevantIDs(array &$recTypeIDs, array &$termIDs, bool $connected, bool $includeTerms): void
    {
        $query = "SELECT rst_RecTypeID, dty_Type, dty_PtrTargetRectypeIDs, dty_JsonTermIDTree
            FROM defDetailTypes INNER JOIN defRecStructure ON rst_DetailTypeID = dty_ID
            WHERE (dty_Type = 'enum' OR dty_Type = 'resource') AND rst_RecTypeID = ?";
        $newRtyIDs = [];
        foreach ($recTypeIDs as $rtyID) {
            if (!isPositiveInt($rtyID)) {
                continue;
            }
            $results = mysql__select_param_query($this->mysqli, $query, ['i', $rtyID]);
            if (!$results) {
                continue;
            }
            try {
                while ($row = $results->fetch_assoc()) {
                    if (!empty($row['dty_PtrTargetRectypeIDs']) && $connected) {
                        $newRtyIDs = array_merge($newRtyIDs, prepareIds($row['dty_PtrTargetRectypeIDs']));
                    } elseif (!empty($row['dty_JsonTermIDTree']) && $includeTerms) {
                        $termIDs = array_merge($termIDs, prepareIds($row['dty_JsonTermIDTree']));
                    }
                }
            } finally {
                $results->close();
            }
        }
        $termIDs = array_unique($termIDs, SORT_NUMERIC);
        $recTypeIDs = array_unique(array_merge($recTypeIDs, $newRtyIDs), SORT_NUMERIC);
    }
}
