<?php
/**
* SystemQueryBuilder.php - Mapped system-record query compiler
*
* Reuses the common Heurist query parser and SQL predicate helpers while
* translating canonical keywords through a system entity schema.
*
* @project     Heurist academic knowledge management system
* @package     System\Query
* @link        https://HeuristNetwork.org
* @copyright   (C) 2026 Heurist Network Association. All rights reserved.
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @author      Artem Osmakov   <osmakov@gmail.com>
* @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
* @since       8.0
*/

declare(strict_types=1);
namespace Heurist\System\Query;

use Heurist\Database\DatabaseInterface;
use Heurist\Records\Query\CompiledQuery;
use Heurist\Records\Query\QueryValidationException;
use Heurist\Records\Query\UnsupportedQueryException;
use Heurist\Records\Query\Parser\RecordQueryParser;
use Heurist\Records\Query\Compiler\FieldPredicateCompiler;
use Heurist\Records\Query\Compiler\SqlBuildContext;
use Heurist\Records\Query\Compiler\SqlTables;
use Heurist\Runtime\RuntimeContext;

/** Compiles one filter/user query against its current legacy storage. */
final class SystemQueryBuilder
{
    /** "Website filters": saved filters owned by this workgroup are readable by everyone, guests included. */
    public const WEB_FILTERS_GROUP = 4;

    private RuntimeContext $runtime;
    private RecordQueryParser $parser;
    private FieldPredicateCompiler $values;
    private array $schema;

    /** Table names of the record and user tables in the SQL text (plan 15). */
    private SqlTables $tables;

    public function __construct(DatabaseInterface $database, RuntimeContext $runtime, array $schema)
    {
        $this->runtime = $runtime;
        $this->schema = $schema;
        $this->parser = new RecordQueryParser(array_keys($schema['fields']));
        $this->tables = new SqlTables();
        $this->values = new FieldPredicateCompiler($database, $this->tables);
    }

    /** Normalize through the shared record-query parser. */
    public function normalize($query): array
    {
        return $this->parser->normalize($query);
    }

    /** Build IDs/count SQL and retain the shared normalized query DTO. */
    public function build($query, int $limit, int $offset, $sort = null, bool $sortProvided = false): array
    {
        $normalized = $this->normalize($query);
        $state = new SqlBuildContext(array(
            'userId'=>$this->runtime->userId,
            'groupIds'=>$this->runtime->groupIds,
            'isDbOwner'=>$this->runtime->isDbOwner,
            'hasAccess'=>$this->runtime->hasAccess
        ));
        $where = $this->compileGroup($normalized, 'AND', $state);
        $this->appendAccess($where, $state);
        $base = ' FROM '.$this->schema['table'].' '.$this->schema['alias'].' WHERE '.implode(' AND ', $where);
        $order = $this->compileSort($normalized, $state, $sort, $sortProvided);
        $idColumn = $this->column($this->schema['headers']['id']);
        $count = new CompiledQuery($this->tables->resolve('SELECT COUNT(DISTINCT '.$idColumn.')'.$base),
            $state->types(), $state->values(), $normalized);

        $idState = new SqlBuildContext($state->context());
        $idWhere = $this->compileGroup($normalized, 'AND', $idState);
        $this->appendAccess($idWhere, $idState);
        $idBase = ' FROM '.$this->schema['table'].' '.$this->schema['alias'].' WHERE '.implode(' AND ', $idWhere);
        $idOrder = $this->compileSort($normalized, $idState, $sort, $sortProvided);
        $idState->bind($limit, 'i');
        $idState->bind($offset, 'i');
        // One table, no joins: IDs are unique. DISTINCT would break ORDER BY under ONLY_FULL_GROUP_BY (error 3065)
        $ids = new CompiledQuery($this->tables->resolve('SELECT '.$idColumn.$idBase.$idOrder.' LIMIT ? OFFSET ?'),
            $idState->types(), $idState->values(), $normalized);
        return array('ids'=>$ids, 'count'=>$count);
    }

    private function compileGroup(array $group, string $operator, SqlBuildContext $state): array
    {
        $conditions = array();
        foreach($group as $predicate){
            $key = (string)array_keys($predicate)[0];
            $value = $predicate[$key];
            list($base, $suffix) = $this->parser->predicateParts($key);
            if(in_array($base, array('sortby', 'sort', 's'), true)){ continue; }
            if(in_array($base, array('any', 'all', 'not'), true)){
                $nested = $this->parser->normalizeQueryArray($value);
                $parts = $this->compileGroup($nested, $base === 'any' ? 'OR' : 'AND', $state);
                $expression = '('.implode($base === 'any' ? ' OR ' : ' AND ', $parts).')';
                $conditions[] = $base === 'not' ? 'NOT '.$expression : $expression;
                continue;
            }
            $conditions[] = $this->compilePredicate($base, $suffix, $value, $state);
        }
        if(empty($conditions)){ $conditions[] = '1=1'; }
        if($operator === 'OR' && count($conditions)>1){ return array('('.implode(' OR ', $conditions).')'); }
        return $conditions;
    }

    private function compilePredicate(string $base, string $suffix, $value, SqlBuildContext $state): string
    {
        switch($base){
            case '_all': return '1=1';
            case 't': case 'type': case 'typeid': case 'typename':
                $requested = is_array($value) ? reset($value) : $value;
                $requested = strtolower(trim((string)$requested));
                // SystemQueryService::resolveType: a name, a record type id or a concept code (plan 28a)
                $isType = $this->schema['isType'] ?? null;
                $matches = $isType !== null ? $isType($requested) : $requested === $this->schema['type'];
                if(!$matches){
                    throw new QueryValidationException('System query type does not match '.$this->schema['type']);
                }
                return '1=1';
            case 'id': case 'ids':
                return $this->idCondition($value, $state);
            case 'title':
                return $this->titleCondition($value, $state);
            case 'modified':
                return $this->values->headerDateCondition($this->column($this->schema['headers']['modified']), $value, $state);
            case 'owner': case 'workgroup': case 'wg':
                if(!isset($this->schema['headers']['owner'])){
                    throw new UnsupportedQueryException('owner is not available for '.$this->schema['type']);
                }
                return $this->ownerCondition($value, $state);
            case 'user':
                return $this->userScopeCondition($value, $state);
            case 'f': case 'field':
                if($suffix === 'record' && $this->schema['type'] === 'tag'){
                    return $this->recordTagsCondition($value, $state);
                }
                if($suffix === 'group' && $this->schema['type'] === 'user'){
                    return $this->groupMembersCondition($value, $state);
                }
                // f without a field: the text of the record, its title (the search box of a record list)
                if($suffix === ''){
                    return $this->titleCondition($value, $state);
                }
                if(!isset($this->schema['fields'][$suffix])){
                    throw new QueryValidationException('Unknown '.$this->schema['type'].' field: '.$suffix);
                }
                $field = $this->schema['fields'][$suffix];
                return $field['type'] === 'integer'
                    ? $this->values->integerCondition($this->column($field), $value, $state)
                    : $this->textCondition($this->column($field), $value, $state);
            default:
                throw new UnsupportedQueryException('Predicate is not supported for system records: '.$base);
        }
    }

    /**
     * owner: one group/user ID with an optional comparison (integerCondition), or a list
     * "0,4,6" (IN; a leading "-" excludes the list). Owner 0 is a valid ID (Everyone).
     */
    private function ownerCondition($value, SqlBuildContext $state): string
    {
        $column = $this->column($this->schema['headers']['owner']);
        $text = is_array($value) ? implode(',', $value) : trim((string)$value);
        if(!preg_match('/^(-?)\s*(\d+(?:\s*,\s*\d+)+)$/', $text, $match)){
            return $this->values->integerCondition($column, $value, $state);
        }
        $ids = array_values(array_unique(array_map('intval', preg_split('/\s*,\s*/', $match[2]))));
        foreach($ids as $id){ $state->bind($id, 'i'); }
        return $column.($match[1] === '-' ? ' NOT IN (' : ' IN (').implode(',', array_fill(0, count($ids), '?')).')';
    }

    /**
     * `user`: records of a given user (an id or `current`) - tags: the user's personal
     * tags and the tags of the groups they belong to; groups: the groups they belong
     * to (member or admin). Visibility still applies (appendAccess).
     */
    private function userScopeCondition($value, SqlBuildContext $state): string
    {
        $text = strtolower(trim((string)(is_array($value) ? reset($value) : $value)));
        $userId = in_array($text, array('current', 'currentuser', 'current_user'), true)
            ? $this->runtime->userId : intval($text);
        if($userId < 1 || (!ctype_digit($text) && $userId !== $this->runtime->userId)){
            throw new QueryValidationException('user requires a user ID or "current"');
        }
        $memberOf = 'SELECT ugl_GroupID FROM {memberships} WHERE ugl_UserID=?';
        if($this->schema['type'] === 'tag'){
            $state->bind($userId, 'i'); $state->bind($userId, 'i');
            return '('.$this->column($this->schema['headers']['owner']).'=? OR '
                .$this->column($this->schema['headers']['owner']).' IN ('.$memberOf.'))';
        }
        if($this->schema['type'] === 'group'){
            $state->bind($userId, 'i');
            return $this->column($this->schema['headers']['id']).' IN ('.$memberOf.')';
        }
        throw new UnsupportedQueryException('user is not available for '.$this->schema['type']);
    }

    /** `group` (users only): the members of a group (the mirror of `user` on groups, plan 28a). */
    private function groupMembersCondition($value, SqlBuildContext $state): string
    {
        $text = trim((string)(is_array($value) ? reset($value) : $value));
        if(!ctype_digit($text) || intval($text) < 1){
            throw new QueryValidationException('group requires a group ID');
        }
        $state->bind(intval($text), 'i');
        return $this->column($this->schema['headers']['id']).' IN (SELECT ugl_UserID FROM {memberships} WHERE ugl_GroupID=?)';
    }

    /** `record` (tags only): the tags attached to the given record(s). */
    private function recordTagsCondition($value, SqlBuildContext $state): string
    {
        if($this->schema['type'] !== 'tag'){
            throw new UnsupportedQueryException('record is available for tags only');
        }
        $items = is_array($value) ? $value : preg_split('/\s*,\s*/', trim((string)$value));
        $ids = array();
        foreach($items as $item){
            if(!ctype_digit((string)$item) || intval($item) < 1){
                throw new QueryValidationException('Invalid record ID: '.(string)$item);
            }
            $ids[] = intval($item);
        }
        $ids = array_values(array_unique($ids));
        if(empty($ids)){ return '0=1'; }
        foreach($ids as $id){ $state->bind($id, 'i'); }
        return $this->column($this->schema['headers']['id']).' IN (SELECT rtl_TagID FROM {tagLinks} WHERE rtl_RecID IN ('
            .implode(',', array_fill(0, count($ids), '?')).'))';
    }

    private function idCondition($value, SqlBuildContext $state): string
    {
        $items = is_array($value) ? $value : preg_split('/\s*,\s*/', trim((string)$value));
        $ids = array();
        foreach($items as $item){
            if(!is_numeric($item) || intval($item)<1){
                throw new QueryValidationException('Invalid system record ID: '.(string)$item);
            }
            $ids[] = intval($item);
        }
        $ids = array_values(array_unique($ids));
        if(empty($ids)){ return '0=1'; }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        foreach($ids as $id){ $state->bind($id, 'i'); }
        return $this->column($this->schema['headers']['id']).' IN ('.$placeholders.')';
    }

    /** The title: its column, or any of its search columns (a user: login and names). */
    private function titleCondition($value, SqlBuildContext $state): string
    {
        $title = $this->schema['headers']['title'];
        $columns = $title['search'] ?? array($title['column']);
        $conditions = array();
        foreach($columns as $column){ $conditions[] = $this->textCondition($this->column(array('column' => $column)), $value, $state); }
        return count($conditions) === 1 ? $conditions[0] : '('.implode(' OR ', $conditions).')';
    }

    private function textCondition(string $column, $value, SqlBuildContext $state): string
    {
        if(strpos(trim((string)$value), '@') === 0){
            throw new UnsupportedQueryException('Full-text predicates are not supported for legacy system tables');
        }
        return $this->values->scalarCondition($column, $value, $state);
    }

    private function appendAccess(array &$where, SqlBuildContext $state): void
    {
        if($this->schema['constraint']){ $where[] = $this->schema['constraint']; }
        if(!$this->runtime->hasAccess || $this->runtime->userId < 1){
            // guests: only the website filters (saved filters of WEB_FILTERS_GROUP); nothing else
            if($this->schema['type'] === 'filter'){
                $state->bind(self::WEB_FILTERS_GROUP, 'i');
                $where[] = $this->column($this->schema['headers']['owner']).'=?';
            }else{
                $where[] = '0=1';
            }
            return;
        }
        if(in_array($this->schema['type'], array('user', 'group'), true)){
            // Database administrators see every user and group; other users
            // see only themselves and the groups they belong to.
            if($this->runtime->isAdmin || $this->runtime->isDbOwner){ return; }
            $visible = $this->schema['type'] === 'user'
                ? array($this->runtime->userId)
                : array_values(array_diff($this->runtime->groupIds, array($this->runtime->userId)));
            $visible = array_values(array_unique(array_filter(array_map('intval', $visible),
                static function($id){return $id>0;})));
            if(empty($visible)){ $where[] = '0=1'; return; }
            foreach($visible as $id){ $state->bind($id, 'i'); }
            $where[] = $this->column($this->schema['headers']['id'])
                .' IN ('.implode(',', array_fill(0, count($visible), '?')).')';
            return;
        }
        if($this->schema['type'] === 'tag'){
            // tags: the database administrators see all; others their own and their groups' tags
            if($this->runtime->isAdmin || $this->runtime->isDbOwner){ return; }
            $owners = array_values(array_unique(array_filter(array_map('intval',
                array_merge(array($this->runtime->userId), $this->runtime->groupIds)), static function($id){ return $id > 0; })));
            if(empty($owners)){ $where[] = '0=1'; return; }
            foreach($owners as $id){ $state->bind($id, 'i'); }
            $where[] = $this->column($this->schema['headers']['owner']).' IN ('.implode(',', array_fill(0, count($owners), '?')).')';
            return;
        }
        if($this->schema['type'] === 'bookmark' || $this->schema['type'] === 'reminder'){
            // bookmarks: the user's own only (also for administrators); reminders: the user's own, the database owner all
            if($this->schema['type'] === 'reminder' && $this->runtime->isDbOwner){ return; }
            $state->bind($this->runtime->userId, 'i');
            $where[] = $this->column($this->schema['headers']['owner']).'=?';
            return;
        }
        if($this->schema['type'] !== 'filter' || $this->runtime->isDbOwner){ return; }
        // Owner 0 is the legacy public scope; System::hasAccess(0) permits it
        // for every authenticated user. Website filters are readable by everyone.
        $owners = array_merge(array(0, self::WEB_FILTERS_GROUP, $this->runtime->userId), $this->runtime->groupIds);
        $owners = array_values(array_unique(array_filter(
            array_map('intval', $owners), static function($id){return $id>=0;}
        )));
        if(empty($owners)){ $where[] = '0=1'; return; }
        $placeholders = implode(',', array_fill(0, count($owners), '?'));
        foreach($owners as $id){ $state->bind($id, 'i'); }
        $where[] = $this->column($this->schema['headers']['owner']).' IN ('.$placeholders.')';
    }

    private function compileSort(array $query, SqlBuildContext $state, $sort, bool $provided): string
    {
        if(!$provided){
            foreach($query as $predicate){
                $key = (string)array_keys($predicate)[0];
                list($base) = $this->parser->predicateParts($key);
                if(in_array($base, array('sortby', 'sort', 's'), true)){ $sort = $predicate[$key]; break; }
            }
        }
        if($sort === null || $sort === '' || $sort === array()){
            return ' ORDER BY '.$this->column($this->schema['headers']['title']).' ASC';
        }
        if(is_array($sort)){
            $field = (string)array_keys($sort)[0];
            $direction = strtoupper((string)reset($sort));
        }else{
            $text = trim((string)$sort);
            $direction = strpos($text, '-') === 0 ? 'DESC' : 'ASC';
            $field = ltrim($text, '-');
            if(preg_match('/^([^\s]+)\s+(asc|desc)$/i', $field, $matches)){
                $field = $matches[1]; $direction = strtoupper($matches[2]);
            }
        }
        $field = strtolower(preg_replace('/^f:/i', '', trim($field)));
        $aliases = array(
            'rec_id'=>'id', 'rec_rectypeid'=>'type', 'rec_title'=>'title',
            'rec_modified'=>'modified', 'rec_ownerugrpid'=>'owner'
        );
        $field = $aliases[$field] ?? $field;
        if($field === 'type'){
            throw new QueryValidationException('System record type is constant and cannot be sorted');
        }
        $definition = $this->schema['headers'][$field] ?? $this->schema['fields'][$field] ?? null;
        if(!$definition){ throw new QueryValidationException('Unknown sort field: '.$field); }
        if(!empty($definition['virtual'])){
            throw new UnsupportedQueryException('Virtual system field cannot be sorted: '.$field);
        }
        return ' ORDER BY '.$this->column($definition).' '.($direction === 'DESC' ? 'DESC' : 'ASC');
    }

    private function column(array $definition): string
    {
        return $this->schema['alias'].'.'.$definition['column'];
    }
}
