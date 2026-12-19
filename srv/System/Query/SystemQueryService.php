<?php
/**
* SystemQueryService.php - Search and retrieval for mapped system records
*
* Executes the common SearchRequest/SearchResult contract for legacy system
* entities and emits universal rec_* headers plus resolved logical fields.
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
use Heurist\Definitions\DefinitionLookup;
use Heurist\Files\EntityImageStorage;
use Heurist\Records\Query\QueryValidationException;
use Heurist\Records\Query\SearchRequest;
use Heurist\Records\Query\SearchResult;
use Heurist\Runtime\RuntimeContext;
use Heurist\System\Bookmarks\BookmarkRecordOutput;
use Heurist\System\Entity\EntityRecordOutput;
use Heurist\System\Reminders\ReminderRecordOutput;
use Heurist\System\Groups\GroupRecordOutput;
use Heurist\System\Users\UserRecordOutput;
use Heurist\System\Tags\TagRecordOutput;
use Heurist\Users\UserGroupRepository;

/** Orchestrates filter/user query compilation, execution and record output. */
final class SystemQueryService
{
    private DatabaseInterface $database;
    private RuntimeContext $runtime;
    private SystemEntitySchemaRegistry $schemas;
    /** Images of users and groups (their rec_ThumbnailURL); null without a file store. */
    private ?EntityImageStorage $entityImages;

    /** @var array<string,int> Record-based entity => local record type id (they are searched on the Records pair). */
    private array $recordEntities;
    /** @var callable|null Search with the /records parameters (RecordQueryController::execute). */
    private $recordSearch;
    /** @var callable|null `(entity, ids) => items`: the values of a search besides the records. */
    private $recordItems;

    /** @var array<int,string>|null Current user's role per group, loaded once. */
    private ?array $roles = null;

    /**
     * @param array<string,int> $recordEntities Record-based entity => local record type id.
     * @param callable|null $recordSearch `(params) => response` of the /records search.
     * @param callable|null $recordItems `(entity, ids) => items`, added as meta.items.
     */
    public function __construct(
        DatabaseInterface $database,
        RuntimeContext $runtime,
        ?SystemEntitySchemaRegistry $schemas = null,
        ?EntityImageStorage $entityImages = null,
        array $recordEntities = array(),
        ?callable $recordSearch = null,
        ?callable $recordItems = null
    ) {
        $this->database = $database;
        $this->runtime = $runtime;
        $this->schemas = $schemas ?? new SystemEntitySchemaRegistry();
        $this->entityImages = $entityImages;
        $this->recordEntities = $recordEntities;
        $this->recordSearch = $recordSearch;
        $this->recordItems = $recordItems;
    }

    /**
     * The entity of a value of the t predicate or of the path: its name or alias, a record type id
     * or a record type concept code (plan 28 §2.1).
     *
     * @throws QueryValidationException Not an entity of /sys.
     */
    public function resolveType(string $value): string
    {
        $name = $this->schemas->normalizeType($value);
        if($this->schemas->has($name) || isset($this->recordEntities[$name])){ return $name; }
        if(preg_match('/^\d+(-\d+)?$/', $name) === 1){
            $local = DefinitionLookup::shared($this->database)->localId('rty', $name);
            if($local > 0){
                foreach(SystemEntitySchemaRegistry::ENTITIES as $type){
                    if($this->recordOutput($type)->mapping()->rectypeId() === $local){ return $type; }
                }
                $entity = array_search($local, $this->recordEntities, true);
                if($entity !== false){ return (string)$entity; }
            }
        }
        throw new QueryValidationException('Unsupported system record type: '.$value);
    }

    /** The entity of a request: of the path, else of the t predicate, else `filter`. */
    private function requestType($query, ?string $pathType): string
    {
        if($pathType !== null && trim($pathType) !== ''){ return $this->resolveType($pathType); }
        $value = $this->schemas->findTypeValue($query);
        return $value === null ? 'filter' : $this->resolveType((string)$value);
    }

    /**
     * Search of a record-based entity: the /records search with `t` = its record type, so the output
     * and the visibility are those of /records. When the entity moves to sysRecords only the table
     * pair of that search changes.
     */
    private function searchRecordEntity(string $entity, array $params)
    {
        if($this->recordSearch === null){
            throw new QueryValidationException('Unsupported system record type: '.$entity);
        }
        $query = $this->structured($params['query'] ?? $params['q'] ?? null);
        unset($params['q']);
        if(($query === null || $query === '') && isset($params['ids'])){ $query = array(array('ids'=>$params['ids'])); }
        $params['query'] = $this->withRecordType($query, $entity);
        $response = call_user_func($this->recordSearch, $params);
        if($this->recordItems !== null && is_array($response) && isset($response['records'])){
            $ids = array_map(static function($record): int { return intval(is_array($record) ? ($record['rec_ID'] ?? 0) : $record); }, $response['records']);
            $items = call_user_func($this->recordItems, $entity, $ids);
            if(!empty($items)){ $response['meta']['items'] = $items; }
        }
        return $response;
    }

    /** A query with its t predicates as the record type id of the entity; one is added when there is none. */
    private function withRecordType($query, string $entity)
    {
        $rectype = $this->recordEntities[$entity];
        if(is_string($query) && trim($query) !== ''){
            $found = false;
            $text = preg_replace_callback(SystemEntitySchemaRegistry::TEXT_TYPE,
                function(array $match) use ($entity, $rectype, &$found){
                    $this->assertType($match[2], $entity);
                    $found = true;
                    return $match[1].'t:'.$rectype;
                }, $query);
            return $found ? $text : 't:'.$rectype.' '.$text;
        }
        if(!is_array($query) || empty($query)){ return array(array('t'=>$rectype)); }
        $found = false;
        $query = $this->replaceType($query, $entity, $rectype, $found);
        return $found ? $query : array(array('t'=>$rectype), array('all'=>array_keys($query) === range(0, count($query)-1) ? $query : array($query)));
    }

    private function replaceType(array $query, string $entity, int $rectype, bool &$found): array
    {
        foreach($query as $key => $value){
            if(is_string($key) && in_array(strtolower($key), array('t', 'type', 'typeid', 'typename'), true)){
                $this->assertType((string)(is_array($value) ? reset($value) : $value), $entity);
                $query[$key] = (string)$rectype;
                $found = true;
            }elseif(is_array($value)){
                $query[$key] = $this->replaceType($value, $entity, $rectype, $found);
            }
        }
        return $query;
    }

    /** @throws QueryValidationException A t value of another entity than the one searched. */
    private function assertType(string $value, string $entity): void
    {
        if($this->resolveType($value) !== $entity){
            throw new QueryValidationException('System query type does not match '.$entity);
        }
    }

    /**
     * One field of a record: GET /{entity}/{id}/{field} with the envelope of /{entity}/{id}?fields={field}.
     * The field is a local id or a concept code.
     *
     * @return array|null The response; null for an unknown field, or when the record is not available.
     */
    public function executeField(array $params, string $pathType, int $recordId, string $field): ?array
    {
        $output = $this->recordOutput($this->resolveType($pathType));
        $fieldId = $output !== null && preg_match('/^\d+(-\d+)?$/', $field) === 1
            ? DefinitionLookup::shared($this->database)->localId('dty', $field) : 0;
        if($fieldId < 1 || !isset($output->mapping()->fields()[$fieldId])){ return null; }
        $params['fields'] = (string)$fieldId;
        return $this->execute($params, $pathType, $recordId);
    }

    /** Execute a collection or item request and return its stable representation. */
    public function execute(array $params, ?string $pathType = null, ?int $recordId = null)
    {
        $rawQuery = $params['query'] ?? $params['q'] ?? null;
        $type = $this->requestType($rawQuery, $pathType);
        if(isset($this->recordEntities[$type]) && !$this->schemas->has($type)){
            return $this->searchRecordEntity($type, $params);
        }
        $schema = $this->schemas->get($type);
        // the t predicate may name the entity in every way resolveType knows
        $schema['isType'] = function(string $value) use ($type): bool {
            try{
                return $this->resolveType($value) === $type;
            }catch(QueryValidationException $error){
                return false;
            }
        };
        $builder = new SystemQueryBuilder($this->database, $this->runtime, $schema);

        if($recordId !== null){
            if($recordId < 1){ throw new QueryValidationException('System record id is not defined'); }
            $rawQuery = array(array('t'=>$type), array('ids'=>$recordId));
        }elseif(($rawQuery === null || $rawQuery === '') && isset($params['ids'])){
            $rawQuery = array(array('t'=>$type), array('ids'=>$params['ids']));
        }elseif($rawQuery === null || $rawQuery === ''){
            $rawQuery = array(array('t'=>$type), array('_all'=>true));
        }

        if(!empty($params['rules'])){
            throw new QueryValidationException('rules are not supported for system records');
        }
        $query = $builder->normalize($rawQuery);
        if(isset($params['filter']) && $params['filter'] !== '' && $params['filter'] !== null){
            $filter = $this->structured($params['filter']);
            $query[] = array('all'=>$builder->normalize($filter));
        }
        $legacyFilterTypes = $this->extractLegacyFilterTypePredicate($query, $schema);
        $request = new SearchRequest($query, array(
            'limit'=>$recordId === null ? ($params['limit'] ?? 1000) : 1,
            'offset'=>$recordId === null ? ($params['offset'] ?? 0) : 0,
            'fields'=>$params['fields'] ?? null,
            'detail'=>$params['detail'] ?? null,
            'resolveDetails'=>$params['resolveDetails'] ?? false,
            'sort'=>$params['sort'] ?? null
        ));
        list($ids, $total) = empty($legacyFilterTypes)
            ? $this->executeSqlPage($builder, $request, $params)
            : $this->executeLegacyFilterTypePage($builder, $request, $params, $schema, $legacyFilterTypes);
        $result = new SearchResult($ids, $total, $request->offset, $request->limit);

        if($request->detail === 'ids'){ return $result->toArray(); }
        // a mapped type is given in the record format (plan 20, §10.1: tags from 4a, bookmarks and reminders from 4b,
        // users and groups from 4d)
        $output = $this->recordOutput($type);
        if($output !== null){ return $this->recordResponse($output, $type, $ids, $params, $recordId, $result); }
        $selection = $this->selectFields($request->fields, $schema, $recordId !== null);
        $records = $this->loadRecords($ids, $schema, $selection);
        if($recordId !== null){ return $records[0] ?? null; }
        $meta = array(
            'database'=>$params['db'] ?? $this->runtime->databaseName,
            'entity'=>'sys',
            'type'=>$type,
            'fields'=>array(
                'headers'=>$selection['outputs'],
                'details'=>$this->fieldMetadata($selection['fields'], $schema)
            )
        );
        if($type === 'user' || $type === 'group' || $type === 'tag'){
            // lets clients tell which of the listed users is the caller, and
            // whether the list is complete (administrator) or restricted
            $meta['currentUser'] = $this->currentUserMeta();
        }
        return array(
            'records'=>$records,
            'meta'=>$meta,
            'pagination'=>$this->pagination($result, $params)
        );
    }

    /** The record-format output of a mapped type; null for a type still in the former format. */
    private function recordOutput(string $type): ?EntityRecordOutput
    {
        switch($type){
            case 'tag': return new TagRecordOutput($this->database, $this->runtime);
            case 'bookmark': return new BookmarkRecordOutput($this->database, $this->runtime);
            case 'reminder': return new ReminderRecordOutput($this->database, $this->runtime);
            // users and groups (plan 20, Phase 4d)
            case 'user': case 'group':
                $output = $type === 'user' ? new UserRecordOutput($this->database, $this->runtime) : new GroupRecordOutput($this->database, $this->runtime);
                // rec_ThumbnailURL: the entity image (plan 24 review)
                $output->setEntityImages($this->entityImages);
                return $output;
        }
        return null;
    }

    /**
     * A mapped type in the record format: a collection as /records, an item as /files/{id}
     * ({records: [one], meta}); null when the item is not found.
     */
    private function recordResponse(EntityRecordOutput $output, string $type, array $ids, array $params, ?int $recordId, SearchResult $result): ?array
    {
        $resolve = !empty($params['resolveDetails']) && $params['resolveDetails'] !== '0' && $params['resolveDetails'] !== 'false';
        $records = $output->records($ids, $params['fields'] ?? null, $recordId !== null, $resolve);
        if($recordId !== null && empty($records['records'])){ return null; }
        $response = array(
            'records' => $records['records'],
            'meta' => array(
                'database' => $params['db'] ?? $this->runtime->databaseName,
                'entity' => 'sys',
                'type' => $type,
                'fields' => array('headers' => $records['headers'], 'details' => $records['fields']),
                'currentUser' => $this->currentUserMeta()
            )
        );
        // bookmarks: whether the private notes are encrypted, and those that cannot be read
        if($output instanceof BookmarkRecordOutput){ $response['meta']['privateInfo'] = $output->privateInfoMeta(); }
        if($recordId === null){ $response['pagination'] = $this->pagination($result, $params); }
        return $response;
    }

    private function selectFields($value, array $schema, bool $item): array
    {
        $requested = array();
        if(is_array($value)){ $requested = $value; }
        elseif(is_string($value) && trim($value) !== ''){ $requested = preg_split('/\s*,\s*/', trim($value)); }

        $headerAliases = array(
            'rec_id'=>'id', 'rec_rectypeid'=>'type', 'rec_title'=>'title',
            'rec_modified'=>'modified', 'rec_ownerugrpid'=>'owner', 'type'=>'type', 't'=>'type'
        );
        $headers = array('id'=>true, 'type'=>true, 'title'=>true);
        $fields = array();
        if($item && empty($requested)){
            foreach($schema['headers'] as $name=>$unused){ $headers[$name] = true; }
            foreach($schema['fields'] as $name=>$unused){ $fields[$name] = true; }
        }
        foreach($requested as $field){
            $field = strtolower(trim((string)$field));
            $field = preg_replace('/^f:/', '', $field);
            $field = $headerAliases[$field] ?? $field;
            if($field === 'type'){ $headers['type'] = true; }
            elseif(isset($schema['headers'][$field])){ $headers[$field] = true; }
            elseif(isset($schema['fields'][$field]) && empty($schema['fields'][$field]['queryOnly'])){ $fields[$field] = true; }
            elseif($field !== ''){ throw new QueryValidationException('Unknown '.$schema['type'].' output field: '.$field); }
        }
        $outputs = array('rec_ID', 'rec_RecTypeID', 'rec_Title');
        foreach($headers as $name=>$unused){
            if(isset($schema['headers'][$name])){ $outputs[] = $schema['headers'][$name]['output']; }
        }
        return array(
            'headers'=>array_keys($headers),
            'fields'=>array_keys($fields),
            'outputs'=>array_values(array_unique($outputs))
        );
    }

    private function loadRecords(array $ids, array $schema, array $selection): array
    {
        if(empty($ids)){ return array(); }
        $columns = array();
        foreach($selection['headers'] as $name){
            if($name === 'type' || !isset($schema['headers'][$name])){ continue; }
            $definition = $schema['headers'][$name];
            $columns[$definition['output']] = $definition['column'];
        }
        foreach($selection['fields'] as $name){
            $columns['field_'.$name] = $schema['fields'][$name]['column'];
        }
        $select = array();
        foreach($columns as $output=>$column){ $select[] = 's.'.$column.' AS '.$output; }
        $sql = 'SELECT '.implode(',', $select).' FROM '.$schema['table'].' s WHERE s.'
            .$schema['headers']['id']['column'].' IN ('.implode(',', array_fill(0, count($ids), '?')).')';
        if($schema['constraint']){ $sql .= ' AND '.$schema['constraint']; }
        $rows = $this->database->fetchAll($sql, $ids);
        $byId = array();
        foreach($rows as $row){
            $record = array(
                'rec_ID'=>intval($row['rec_ID']),
                'rec_RecTypeID'=>$schema['type'],
                'rec_Title'=>(string)($row['rec_Title'] ?? '')
            );
            foreach($selection['headers'] as $name){
                if($name === 'type' || !isset($schema['headers'][$name])){ continue; }
                $output = $schema['headers'][$name]['output'];
                if(in_array($output, array('rec_ID', 'rec_Title'), true)){ continue; }
                if(array_key_exists($output, $row)){ $record[$output] = $row[$output]; }
            }
            if(!empty($selection['fields'])){
                $record['details'] = array();
                foreach($selection['fields'] as $name){
                    $definition = $schema['fields'][$name];
                    $output = $definition['output'] ?? $name;
                    $value = !empty($definition['virtual'])
                        ? $this->legacyVirtualFieldValue($name, $row['field_'.$name] ?? null)
                        : ($row['field_'.$name] ?? null);
                    $record['details'][$output] = array(array('value'=>$value));
                }
            }
            $byId[$record['rec_ID']] = $record;
        }
        $ordered = array();
        foreach($ids as $id){ if(isset($byId[$id])){ $ordered[] = $byId[$id]; } }
        return $ordered;
    }

    private function fieldMetadata(array $fields, array $schema): array
    {
        $result = array();
        foreach($fields as $name){
            $field = $schema['fields'][$name];
            $result[] = array(
                'code'=>$field['output'] ?? $name,
                'name'=>$field['name'], 'type'=>$field['type']
            );
        }
        return $result;
    }

    /** Execute the ordinary SQL-paginated system query. */
    private function executeSqlPage(
        SystemQueryBuilder $builder, SearchRequest $request, array $params
    ): array {
        $compiled = $builder->build(
            $request->query, $request->limit, $request->offset,
            $request->sort, array_key_exists('sort', $params)
        );
        $total = intval($this->database->fetchValue(
            $compiled['count']->sql, $compiled['count']->values, 0
        ));
        $ids = array_map('intval', $this->database->fetchColumn(
            $compiled['ids']->sql, $compiled['ids']->values
        ));
        return array($ids, $total);
    }

    /*
     * LEGACY SAVED-FILTER TYPE COMPATIBILITY
     * --------------------------------------
     * filterType is not a physical usrSavedSearches column. Until filters move
     * to sysRecords/sysDetails, remove this virtual predicate before SQL is
     * compiled, classify every accessible candidate from svs_Query, and apply
     * offset/limit only after classification. Delete this block when filterType
     * becomes a normal resolved system field.
     */

    /** Remove top-level/conjunctive filterType predicates and return their values. */
    private function extractLegacyFilterTypePredicate(array &$query, array $schema): array
    {
        if($schema['type'] !== 'filter'){ return array(); }
        $types = array();
        $query = $this->stripLegacyFilterTypePredicates($query, $types, true);
        return array_values(array_unique($types));
    }

    private function stripLegacyFilterTypePredicates(array $group, array &$types, bool $conjunctive): array
    {
        $result = array();
        foreach($group as $predicate){
            $key = (string)array_keys($predicate)[0];
            $value = $predicate[$key];
            $normalizedKey = strtolower($key);
            if(in_array($normalizedKey, array('filtertype', 'f:filtertype', 'field:filtertype'), true)){
                if(!$conjunctive){
                    throw new QueryValidationException('filterType is supported only as an AND predicate');
                }
                foreach($this->normalizeLegacyFilterTypes($value) as $type){ $types[] = $type; }
                continue;
            }
            if(in_array($normalizedKey, array('all', 'any', 'not'), true) && is_array($value)){
                $predicate[$key] = $this->stripLegacyFilterTypePredicates(
                    $value, $types, $conjunctive && $normalizedKey === 'all'
                );
            }
            $result[] = $predicate;
        }
        return $result;
    }

    private function normalizeLegacyFilterTypes($value): array
    {
        $values = is_array($value) ? $value : preg_split('/\s*,\s*/', trim((string)$value));
        $result = array();
        foreach($values as $type){
            $type = strtolower(trim((string)$type));
            if(!in_array($type, array('faceted', 'rules', 'filter'), true)){
                throw new QueryValidationException('Unknown filterType: '.$type);
            }
            $result[] = $type;
        }
        if(empty($result)){ throw new QueryValidationException('filterType is not defined'); }
        return $result;
    }

    /** Query all ordinary candidates, classify them, then apply API pagination. */
    private function executeLegacyFilterTypePage(
        SystemQueryBuilder $builder,
        SearchRequest $request,
        array $params,
        array $schema,
        array $filterTypes
    ): array {
        $countQuery = $builder->build(
            $request->query, 1, 0, $request->sort, array_key_exists('sort', $params)
        );
        $candidateTotal = intval($this->database->fetchValue(
            $countQuery['count']->sql, $countQuery['count']->values, 0
        ));
        if($candidateTotal<1){ return array(array(), 0); }
        $allQuery = $builder->build(
            $request->query, $candidateTotal, 0,
            $request->sort, array_key_exists('sort', $params)
        );
        $candidateIds = array_map('intval', $this->database->fetchColumn(
            $allQuery['ids']->sql, $allQuery['ids']->values
        ));
        $filteredIds = $this->filterLegacySavedSearchIds($candidateIds, $schema, $filterTypes);
        $total = count($filteredIds);
        return array(array_slice($filteredIds, $request->offset, $request->limit), $total);
    }

    /** Load only svs_ID/svs_Query and retain the original SQL result order. */
    private function filterLegacySavedSearchIds(array $ids, array $schema, array $filterTypes): array
    {
        if(empty($ids)){ return array(); }
        $idColumn = $schema['headers']['id']['column'];
        $queryColumn = $schema['fields']['query']['column'];
        $sql = 'SELECT '.$idColumn.' AS id,'.$queryColumn.' AS query_value FROM '.$schema['table']
            .' WHERE '.$idColumn.' IN ('.implode(',', array_fill(0, count($ids), '?')).')';
        $rows = $this->database->fetchAll($sql, $ids);
        $typeById = array();
        foreach($rows as $row){
            $typeById[intval($row['id'])] = $this->classifyLegacySavedSearch($row['query_value'] ?? null);
        }
        return array_values(array_filter($ids, static function($id) use ($typeById, $filterTypes){
            return isset($typeById[$id]) && in_array($typeById[$id], $filterTypes, true);
        }));
    }

    /** Derive the temporary public filterType value from svs_Query JSON. */
    private function classifyLegacySavedSearch($value): string
    {
        $decoded = is_array($value) ? $value : json_decode(trim((string)$value), true);
        if(!is_array($decoded)){ return 'filter'; }
        if(array_key_exists('facets', $decoded)){ return 'faceted'; }
        $query = trim((string)($decoded['q'] ?? ''));
        $rules = $decoded['rules'] ?? '';
        $hasRules = is_array($rules) ? !empty($rules) : trim((string)$rules) !== '';
        return $query === '' && $hasRules ? 'rules' : 'filter';
    }

    private function legacyVirtualFieldValue(string $name, $source)
    {
        if($name === 'filtertype'){ return $this->classifyLegacySavedSearch($source); }
        if($name === 'role'){ return $this->currentUserRoles()[intval($source)] ?? 'none'; }
        if($name === 'ownername'){ return $this->ownerName(intval($source)); }
        return null;
    }

    /** @var array<int,string> Names of users/groups already looked up. */
    private array $ownerNames = array();

    /** Name of a user or group (tag owner), looked up once per ID. */
    private function ownerName(int $id): string
    {
        if(!array_key_exists($id, $this->ownerNames)){
            $this->ownerNames[$id] = UserGroupRepository::shared($this->database)->name($id);
        }
        return $this->ownerNames[$id];
    }

    /**
     * Who the caller is: ID, name (so that a client needs no user list for its own
     * name) and whether they administer the database.
     */
    private function currentUserMeta(): array
    {
        $userId = $this->runtime->userId;
        return array(
            'id' => $userId,
            'name' => $userId > 0 ? $this->ownerName($userId) : '',
            'isAdmin' => $this->runtime->isAdmin || $this->runtime->isDbOwner
        );
    }

    /** Load the current user's group roles (admin/member) from sysUsrGrpLinks. */
    private function currentUserRoles(): array
    {
        if($this->roles !== null){ return $this->roles; }
        $this->roles = UserGroupRepository::shared($this->database)->roles($this->runtime->userId);
        return $this->roles;
    }

    private function pagination(SearchResult $result, array $params): array
    {
        $pagination = array('total'=>$result->total, 'offset'=>$result->offset, 'limit'=>$result->limit);
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
        if($uri !== ''){
            $pagination['self'] = $uri;
            if($result->offset+$result->limit < $result->total){
                $next = $params;
                $next['offset'] = $result->offset+$result->limit;
                $next['limit'] = $result->limit;
                unset($next['query']);
                $pagination['next'] = strtok($uri, '?').'?'.http_build_query($next);
            }
        }
        return $pagination;
    }

    private function structured($value)
    {
        if(!is_string($value)){ return $value; }
        $decoded = json_decode(trim($value), true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }
}
