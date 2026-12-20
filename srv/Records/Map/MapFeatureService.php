<?php
/**
* MapFeatureService.php - Modern record-query map feature pipeline
*
* @project     Heurist academic knowledge management system
* @package     Records\Map
* @link        https://HeuristNetwork.org
* @copyright   (C) 2026 Heurist Network Association. All rights reserved.
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @author      Artem Osmakov   <osmakov@gmail.com>
* @author      Ian Johnson     <ian.johnson@heuristnetwork.org>
* @since       8.0
*/

namespace Heurist\Records\Map;

use Heurist\Database\DatabaseInterface;
use Heurist\Runtime\RuntimeContext;

use Heurist\Records\Data\RecordDataService;
use Heurist\Records\Expansion\ExpansionEngine;
use Heurist\Records\Expansion\ExpansionRequest;
use Heurist\Records\Expansion\ExpansionRuleParser;
use Heurist\Records\Query\QueryValidationException;
use Heurist\Records\Query\RecordSearchService;
use Heurist\Records\Query\SearchRequest;
use Heurist\Records\Query\QueryExecutor;
use Heurist\Records\Query\Compiler\QueryBuilder;
use Heurist\Records\Time\TimeDataService;

/** Coordinates search, requested expansion, geometry retrieval and presentation. */
final class MapFeatureService
{
    private const BATCH_SIZE = 500;

    /** @var QueryBuilder */
    private $builder;
    /** @var RecordSearchService */
    private $search;
    /** @var RecordDataService */
    private $data;
    /** @var ExpansionEngine */
    private $expansion;
    /** @var MapFieldSelector */
    private $selector;
    /** @var GeoJsonGeometryConverter */
    private $converter;
    private RuntimeContext $runtime;
    /** Time spans of the records for `when=1` (plan 41 §4: map filter by the timeline range). */
    private ?TimeDataService $time;

    public function __construct(
        DatabaseInterface $database,
        RuntimeContext $runtime,
        ?RecordSearchService $search = null,
        ?RecordDataService $data = null,
        ?ExpansionEngine $expansion = null,
        ?MapFieldSelector $selector = null,
        ?GeoJsonGeometryConverter $converter = null,
        ?TimeDataService $time = null
    ) {
        $this->time = $time;
        $executor = new QueryExecutor($database);
        $this->runtime = $runtime;
        $this->builder = new QueryBuilder($database);
        $this->search = $search ?? new RecordSearchService($database, $runtime, $this->builder, $executor);
        $this->data = $data ?? new RecordDataService($database, $runtime);
        $this->expansion = $expansion ?? new ExpansionEngine($executor, $this->search);
        $this->selector = $selector ?? new MapFieldSelector();
        $this->converter = $converter ?? new GeoJsonGeometryConverter();
    }

    /** Prepare an iterable GeoJSON feature result for a query page. */
    public function createStream(array $params): MapFeatureStream
    {
        $selection = $this->selector->parse($params['geofields'] ?? $params['geoFields'] ?? null);
        $network = $this->networkSelections($params, $selection);
        // a network needs every place of a record: a place outside the extent would break its path
        $extent = $network !== null ? null : $this->normalizeExtent($params['extent'] ?? null);
        $query = $params['query'] ?? $params['q'] ?? null;
        if(($query === null || $query === '') && isset($params['ids'])){
            $query = array(array('ids'=>$params['ids']));
        }
        if($query === null || $query === ''){ $query = array(array('_all'=>true)); }
        $normalizedQuery = $this->builder->normalize($query);
        // A native-only viewport can safely constrain top-record pagination.
        // Linked geometry constrains its terminal expansion instead, because
        // the top record commonly has no geometry of its own.
        if($extent !== null && $extent[0]<=$extent[2] && empty($selection['linked'])){
            $normalizedQuery[] = array('geo'=>$this->extentObject($extent));
        }
        $request = new SearchRequest($normalizedQuery, array(
            'limit'=>$params['limit'] ?? 1000,
            'offset'=>$params['offset'] ?? 0,
            'detail'=>'ids'
        ));
        $searchResult = $this->search->search($request);
        foreach($network ?? array($selection) as $part){
            $this->validateGeoFields(array_merge(
                array_map(static function($id){
                    return array('fieldId'=>$id, 'pathCode'=>null);
                }, $part['native']),
                array_map(static function($field){
                    return array('fieldId'=>$field['fieldId'], 'pathCode'=>$field['code']);
                }, $part['linked'])
            ));
        }

        $mode = $this->outputMode($params);
        $state = array();
        $features = $this->featuresForIds($searchResult->ids, $selection, array(
            'mode'=>$mode,
            'simplify'=>$this->boolean($params['simplify'] ?? false),
            'extent'=>$extent,
            'properties'=>$this->time !== null && $this->boolean($params['when'] ?? false)
                ? function(array $topIds): array { return $this->whenProperties($topIds); } : null,
            'story'=>$this->boolean($params['story'] ?? false) ? $this->storyDefinitions() : null,
            'network'=>$network
        ), $state);

        $meta = function() use ($searchResult, $mode, $extent, &$state): array {
            $result = array(
                'database'=>$this->databaseName(),
                'totalRecords'=>$searchResult->total,
                'returnedRecords'=>$state['returnedRecords'],
                'returnedFeatures'=>$state['returnedFeatures'],
                'offset'=>$searchResult->offset,
                'limit'=>$searchResult->limit,
                'isPartial'=>$searchResult->offset>0
                    || $searchResult->offset+$state['returnedRecords']<$searchResult->total,
                'geoOutputMode'=>$mode
            );
            if($extent !== null){ $result['extent'] = $this->extentObject($extent); }
            if($mode === 'features' && !empty($state['paths'])){
                $result['records'] = array_values($state['records']);
                $result['paths'] = $state['paths'];
            }
            return $result;
        };
        return new MapFeatureStream($features, $meta);
    }

    /**
     * GeoJSON features of the given top records, loaded in batches.
     *
     * @param array $ids Top record ids, in output order.
     * @param array $selection MapFieldSelector::parse() result (native and linked geo fields).
     * @param array $options mode ("records"|"features"), simplify (bool), extent (array|null),
     *        properties (callable fn(array $topIds): array<int,array> - extra feature
     *        properties per record id), onBatch (callable fn(int $done) - after each batch),
     *        story (storyDefinitions() or null - places by role of story elements, plan 27q4 §12),
     *        network (networkSelections() or null - places by role of any record, plan 27q4 §24: in "records" mode one
     *        feature per record with `story`, in "features" mode the individual features with `_role`).
     * @param array $state Filled while iterating: returnedRecords, returnedFeatures,
     *        records and paths of linked geometry (for the metadata).
     * @return \Generator<array> Features.
     */
    public function featuresForIds(array $ids, array $selection, array $options, array &$state): \Generator
    {
        $mode = (string)($options['mode'] ?? 'records');
        $simplify = !empty($options['simplify']);
        $extent = $options['extent'] ?? null;
        $extraProperties = is_callable($options['properties'] ?? null) ? $options['properties'] : null;
        $onBatch = is_callable($options['onBatch'] ?? null) ? $options['onBatch'] : null;
        $story = is_array($options['story'] ?? null) ? $options['story'] : null;
        $network = is_array($options['network'] ?? null) ? $options['network'] : null;
        // the fields to read, by role of a network; without one a single part
        $parts = $network ?? array(''=>$selection);
        $done = 0;
        $state = array(
            'returnedRecords'=>count($ids),
            'returnedFeatures'=>0,
            'records'=>array(),
            'paths'=>array()
        );
        $pathIds = array();
        foreach($parts as $part){
            foreach($part['linked'] as $field){
                if(!isset($pathIds[$field['traversal']])){
                    $id = (string)(count($pathIds)+1);
                    $pathIds[$field['traversal']] = $id;
                    $state['paths'][$id] = $field['traversal'];
                }
            }
        }

        foreach(array_chunk($ids, self::BATCH_SIZE) as $topIds){
            $topRecords = $this->data->loadRecords($topIds, array('rec_Title'), array());
            $extra = $extraProperties !== null ? (array)call_user_func($extraProperties, $topIds) : array();
            $topById = array();
            foreach($topRecords as $record){
                $id = intval($record['rec_ID']);
                $topById[$id] = isset($extra[$id]) ? array_merge($record, $extra[$id]) : $record;
            }
            $geometries = array_fill_keys($topIds, array());
            // story elements: their places by role and their Animation and Styles; one feature per element
            $stories = $story !== null ? $this->storyProperties($topRecords, $story, $simplify) : array();
            foreach($stories as $storyId=>$storyValue){
                if(!isset($topById[$storyId])){ continue; }
                if($network === null){
                    $topById[$storyId]['story'] = $storyValue;
                }elseif($mode === 'features' && $storyValue['settings'] !== null){
                    // the element's own Animation and Styles go with its individual features
                    $topById[$storyId]['_settings'] = $storyValue['settings'];
                }
            }
            $places = array();

            foreach($parts as $role=>$part){
                $roleProperty = $network !== null ? array('_role'=>$role) : array();
                $suffix = $network !== null ? ':'.$role : '';
                $nativeFields = $part['native'];
                if($part['allNative']){
                    $nativeFields = array_values(array_unique(array_merge(
                        $nativeFields,
                        array_diff($this->data->findFieldIdsByType($topIds, 'geo'), $part['excluded'] ?? array())
                    )));
                }
                $nativeValues = $this->data->loadFieldValues(
                    $topIds, $nativeFields, array('extent'=>$extent)
                );
                foreach($topIds as $topId){
                    foreach($nativeFields as $fieldId){
                        $index = 0;
                        foreach($nativeValues[$topId][$fieldId] ?? array() as $value){
                            $geometry = $this->geometry($value, $simplify);
                            if($geometry === null){ continue; }
                            $index++;
                            if($mode === 'features'){
                                $state['returnedFeatures']++;
                                yield $this->feature(
                                    (string)$topId.':'.$fieldId.':'.$index.$suffix,
                                    ($topById[$topId] ?? array('rec_ID'=>(string)$topId)) + $roleProperty,
                                    $geometry
                                );
                            }elseif($network !== null){
                                $places[$topId][$role][] = $geometry;
                            }else{
                                $geometries[$topId][] = $geometry;
                            }
                        }
                    }
                }

                $linkedByTraversal = array();
                foreach($part['linked'] as $field){
                    // fields of the relationship records apart: the extent is not a condition on the related record
                    $linkedByTraversal[$field['traversal'].(empty($field['relation']) ? '' : '|rel')][] = $field;
                }
                foreach($linkedByTraversal as $fields){
                    $traversal = $fields[0]['traversal'];
                    $relation = !empty($fields[0]['relation']);
                    $graph = $this->expansion->expand(new ExpansionRequest(
                        $topIds,
                        $this->expansionRules($traversal, $relation ? null : $extent),
                        array('includeHeaders'=>true)
                    ));
                    $graphArray = $graph->toArray();
                    $recordTypes = array();
                    foreach($graphArray['records'] as $record){
                        $recordId = intval($record['rec_ID']);
                        $recordTypes[$recordId] = intval($record['rec_RecTypeID'] ?? 0);
                        $state['records'][$recordId] = array(
                            'rec_ID'=>(string)$recordId,
                            'rec_RecTypeID'=>(string)($record['rec_RecTypeID'] ?? ''),
                            'rec_Title'=>$record['rec_Title'] ?? null
                        );
                    }
                    $internalPathId = null;
                    foreach($graph->getPaths() as $id=>$code){
                        if($code === $traversal){ $internalPathId = (string)$id; }
                    }
                    if($internalPathId === null){ continue; }
                    $occurrences = $graph->getOccurrences($internalPathId);
                    if($relation){ $occurrences = $this->expansion->relationOccurrences($occurrences); }
                    $owners = array();
                    foreach($occurrences as $occurrence){
                        $chain = $occurrence['recordIds'] ?? array();
                        if(!empty($chain)){ $owners[intval(end($chain))] = intval(end($chain)); }
                    }
                    foreach($fields as $field){
                        $values = $this->data->loadFieldValues(
                            array_values($owners),
                            array($field['fieldId']),
                            array('extent'=>$extent)
                        );
                        $occurrenceIndex = 0;
                        foreach($occurrences as $occurrence){
                            $topId = intval($occurrence['top'] ?? 0);
                            $chain = array_values(array_map('intval', $occurrence['recordIds'] ?? array()));
                            if(empty($chain) || !isset($topById[$topId])){ continue; }
                            $ownerId = intval(end($chain));
                            foreach($values[$ownerId][$field['fieldId']] ?? array() as $value){
                                $geometry = $this->geometry($value, $simplify);
                                if($geometry === null){ continue; }
                                $occurrenceIndex++;
                                if($mode === 'features'){
                                    $properties = $topById[$topId];
                                    unset($properties['details']);
                                    $properties['_geoRecordID'] = (string)$ownerId;
                                    $properties['_geoRecordTypeID'] = (string)($recordTypes[$ownerId] ?? '');
                                    $properties['_geoFieldID'] = (string)$field['fieldId'];
                                    $properties['_path'] = array(
                                        'id'=>$pathIds[$traversal],
                                        'recordIDs'=>array_map('strval', $chain)
                                    );
                                    $state['returnedFeatures']++;
                                    yield $this->feature(
                                        (string)$topId.':'.$pathIds[$traversal].':'.$ownerId
                                            .':'.$field['fieldId'].':'.$occurrenceIndex.$suffix,
                                        $properties + $roleProperty,
                                        $geometry
                                    );
                                }elseif($network !== null){
                                    $places[$topId][$role][] = $geometry;
                                }else{
                                    $geometries[$topId][] = $geometry;
                                }
                            }
                        }
                    }
                }
            }

            if($network !== null && $mode === 'records'){
                // a record with a network is one feature: all its places, `story` with them by role
                foreach($topIds as $topId){
                    // a story element without places of the network: those of its type
                    $own = $places[$topId] ?? null;
                    $value = ($own ?? ($stories[$topId] ?? array())) + array('begin'=>array(), 'transition'=>array(), 'end'=>array());
                    $value['settings'] = $stories[$topId]['settings'] ?? null;
                    $all = array_merge($value['begin'], $value['transition'], $value['end']);
                    if(empty($all)){ continue; }
                    $properties = $topById[$topId] ?? array('rec_ID'=>(string)$topId);
                    $properties['story'] = $value;
                    $state['returnedFeatures']++;
                    yield $this->feature((string)$topId, $properties, $this->combine($all));
                }
            }

            // a story element (story=1) is one feature in both modes: all its places, `story` with them by role
            foreach($network === null ? $stories : array() as $storyId=>$storyValue){
                if(!isset($topById[$storyId])){ continue; }
                $all = array_merge($geometries[$storyId] ?? array(), $storyValue['begin'], $storyValue['transition'], $storyValue['end']);
                unset($geometries[$storyId]);
                if(empty($all)){ continue; }
                $state['returnedFeatures']++;
                yield $this->feature((string)$storyId, $topById[$storyId], $this->combine($all));
            }

            if($mode === 'records'){
                foreach($topIds as $topId){
                    if(empty($geometries[$topId])){ continue; }
                    $state['returnedFeatures']++;
                    yield $this->feature(
                        (string)$topId,
                        $topById[$topId] ?? array('rec_ID'=>(string)$topId),
                        $this->combine($geometries[$topId])
                    );
                }
            }
            if($onBatch !== null){
                $done += count($topIds);
                call_user_func($onBatch, $done);
            }
        }
    }

    /**
     * The places by role of a network on the map (plan 27q4 §24): `geofields` gives the begin places, `transitionfields`
     * and `endfields` the others. Null without one of these two and without `network=1`.
     *
     * @param array $params Request parameters.
     * @param array $begin MapFieldSelector::parse() result of `geofields`.
     * @return array<string,array>|null Selections by role (begin, transition, end).
     */
    private function networkSelections(array $params, array $begin): ?array
    {
        $roles = array('begin'=>$begin);
        $used = array();
        foreach(array('transition'=>'transitionfields', 'end'=>'endfields') as $role=>$name){
            $value = $params[$name] ?? null;
            $codes = is_array($value) ? $value : explode(',', (string)$value);
            $codes = array_values(array_filter($codes, static function($code){
                return is_array($code) || trim((string)$code) !== '';
            }));
            if(empty($codes)){ continue; }
            $roles[$role] = $this->selector->parse($codes);
            $used = array_merge($used, $roles[$role]['native']);
        }
        if(count($roles) === 1 && !$this->boolean($params['network'] ?? false)){ return null; }
        // "every own geo field" as the begin: not those of the other roles
        $roles['begin']['excluded'] = $used;
        return $roles;
    }

    /**
     * `when` of each record: [[start, end], ...] from all its date / year fields, the same spans the timeline shows
     * without chosen time fields (end = start for a single date). Records without dates get no `when`.
     *
     * @param int[] $topIds
     * @return array<int,array{when:array}>
     */
    private function whenProperties(array $topIds): array
    {
        $envelope = array('records'=>array_map(static function($id){
            return array('rec_ID'=>$id);
        }, $topIds));
        $this->time->attachWhen($envelope);
        $result = array();
        foreach($envelope['records'] as $record){
            $spans = array();
            foreach($record['when'] ?? array() as $span){
                $start = $span[0] ?? null;
                if($start === null || $start === ''){ continue; }
                $end = $span[3] ?? null;
                $spans[] = array((string)$start, (string)($end === null || $end === '' ? $start : $end));
            }
            if(!empty($spans)){ $result[intval($record['rec_ID'])] = array('when'=>$spans); }
        }
        return $result;
    }

    /**
     * Definitions of the story elements for `story=1` (plan 27q4 §12): the record type Story element (1414-100), the
     * traversal to the places of each role (the default places of the story map: Start place 1414-1092, Transition
     * places 1414-1090, End place 2-864 → Place 3-1009), the geo field 2-28 and the field Animation and Styles 2-1090.
     * Null when the database has no Story element type.
     */
    private function storyDefinitions(): ?array
    {
        $lookup = $this->data->definitions();
        $type = $lookup->localId('rty', '1414-100');
        $place = $lookup->localId('rty', '3-1009');
        $geo = $lookup->localId('dty', '2-28');
        if($type < 1 || $place < 1 || $geo < 1){ return null; }
        $roles = array();
        foreach(array('begin'=>'1414-1092', 'transition'=>'1414-1090', 'end'=>'2-864') as $role=>$code){
            $field = $lookup->localId('dty', $code);
            if($field > 0){ $roles[$role] = $type.':lt'.$field.':'.$place; }
        }
        return array('type'=>$type, 'roles'=>$roles, 'geo'=>$geo, 'settings'=>$lookup->localId('dty', '2-1090'));
    }

    /**
     * Places by role and the Animation and Styles text of the story elements of a batch.
     *
     * @param array $topRecords loadRecords() of the batch (rec_RecTypeID).
     * @param array $story storyDefinitions().
     * @return array<int,array{begin:array,transition:array,end:array,settings:?string}> By story element id.
     */
    private function storyProperties(array $topRecords, array $story, bool $simplify): array
    {
        $ids = array();
        foreach($topRecords as $record){
            if(intval($record['rec_RecTypeID'] ?? 0) === $story['type']){ $ids[] = intval($record['rec_ID']); }
        }
        if(empty($ids)){ return array(); }
        $result = array();
        foreach($ids as $id){
            $result[$id] = array('begin'=>array(), 'transition'=>array(), 'end'=>array(), 'settings'=>null);
        }
        foreach($story['roles'] as $role=>$traversal){
            // the expansion engine: only the places the user may see, in the order of the pointer values
            $graph = $this->expansion->expand(new ExpansionRequest($ids, $traversal, array('includeHeaders'=>false)));
            $pathId = null;
            foreach($graph->getPaths() as $key=>$code){
                if($code === $traversal){ $pathId = (string)$key; }
            }
            if($pathId === null){ continue; }
            $occurrences = $graph->getOccurrences($pathId);
            $owners = array();
            foreach($occurrences as $occurrence){
                $chain = $occurrence['recordIds'] ?? array();
                if(!empty($chain)){ $owners[intval(end($chain))] = intval(end($chain)); }
            }
            $values = $this->data->loadFieldValues(array_values($owners), array($story['geo']));
            foreach($occurrences as $occurrence){
                $topId = intval($occurrence['top'] ?? 0);
                $chain = $occurrence['recordIds'] ?? array();
                if(!isset($result[$topId]) || empty($chain)){ continue; }
                foreach($values[intval(end($chain))][$story['geo']] ?? array() as $value){
                    $geometry = $this->geometry($value, $simplify);
                    if($geometry !== null){ $result[$topId][$role][] = $geometry; }
                }
            }
        }
        if($story['settings'] > 0){
            foreach($this->data->loadFieldValues($ids, array($story['settings'])) as $id=>$fields){
                $value = $fields[$story['settings']][0] ?? null;
                if(is_array($value)){ $value = $value['value'] ?? null; }
                if(isset($result[$id]) && $value !== null && trim((string)$value) !== ''){ $result[$id]['settings'] = (string)$value; }
            }
        }
        return $result;
    }

    private function validateGeoFields(array $fields): void
    {
        if(empty($fields)){ return; }
        foreach($this->data->loadFieldMetadata($fields) as $definition){
            if(($definition['dty_Type'] ?? null) !== 'geo'){
                $code = $definition['dty_PathCode'] ?? $definition['dty_ID'] ?? '?';
                throw new QueryValidationException('Requested geographic field is not a geo field: '.$code);
            }
        }
    }

    private function geometry($value, bool $simplify): ?array
    {
        if(!is_array($value) || !isset($value['geo']['wkt'])){ return null; }
        return $this->converter->convert((string)$value['geo']['wkt'], $simplify);
    }

    private function feature(string $id, array $properties, array $geometry): array
    {
        unset($properties['details']);
        return array(
            'type'=>'Feature', 'id'=>$id,
            'properties'=>$properties,
            'geometry'=>$geometry
        );
    }

    private function combine(array $geometries): array
    {
        return count($geometries)===1
            ? $geometries[0]
            : array('type'=>'GeometryCollection', 'geometries'=>array_values($geometries));
    }

    private function outputMode(array $params): string
    {
        $value = strtolower(trim((string)($params['geoOutputMode'] ?? $params['mode'] ?? '')));
        if($value === 'features' || $this->boolean($params['separate'] ?? false)){ return 'features'; }
        return 'records';
    }

    private function boolean($value): bool
    {
        return in_array(strtolower(trim((string)$value)), array('1', 'true', 'yes', 'on'), true);
    }

    /** Add a viewport predicate to the terminal linked-record query. */
    private function expansionRules(string $traversal, ?array $extent)
    {
        if($extent === null || $extent[0]>$extent[2]){ return $traversal; }
        // QueryBuilder's spatial predicate is a single ordinary endpoint
        // condition, so it composes with any existing rule query.
        $rules = (new ExpansionRuleParser())->parse($traversal);
        $level =& $rules;
        while(!empty($level)){
            $index = count($level)-1;
            if(empty($level[$index]['levels'])){
                $level[$index]['query'][] = array('geo'=>$this->extentObject($extent));
                break;
            }
            $level =& $level[$index]['levels'];
        }
        return $rules;
    }

    /** Normalize JSON/object/CSV viewport bounds to west,south,east,north. */
    private function normalizeExtent($value): ?array
    {
        if($value === null || $value === ''){ return null; }
        if(is_string($value)){
            $text = trim($value);
            if($text === ''){ return null; }
            $decoded = json_decode($text, true);
            $value = json_last_error()===JSON_ERROR_NONE ? $decoded : explode(',', $text);
        }
        if(is_array($value) && isset($value['west'],$value['south'],$value['east'],$value['north'])){
            $values = array($value['west'], $value['south'], $value['east'], $value['north']);
        }elseif(is_array($value) && count($value)===4){
            $values = array_values($value);
        }else{
            throw new QueryValidationException('Map extent must contain west, south, east, and north');
        }
        foreach($values as $number){
            if(!is_numeric($number) || !is_finite(floatval($number))){
                throw new QueryValidationException('Map extent contains a non-numeric coordinate');
            }
        }
        $values = array_map('floatval', $values);
        $values[0] = max(-180.0, min(180.0, $values[0]));
        $values[2] = max(-180.0, min(180.0, $values[2]));
        $values[1] = max(-90.0, min(90.0, $values[1]));
        $values[3] = max(-90.0, min(90.0, $values[3]));
        if($values[1]>$values[3]){
            throw new QueryValidationException('Map extent south must not exceed north');
        }
        return $values;
    }

    private function extentObject(array $extent): array
    {
        return array(
            'west'=>$extent[0], 'south'=>$extent[1],
            'east'=>$extent[2], 'north'=>$extent[3]
        );
    }

    private function databaseName(): string
    {
        return $this->runtime->databaseName;
    }
}
