<?php
/**
* SearchRequest.php - Normalized record search request
*
* Carries query, pagination and output options from the controller to the
* modern record search workflow.
*
* @project     Heurist academic knowledge management system
* @package     Records\Query
* @link        https://HeuristNetwork.org
* @copyright   (C) 2026 Heurist Network Association. All rights reserved.
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @author      Artem Osmakov   <osmakov@gmail.com>
* @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
* @since       8.0
*/

declare(strict_types=1);
namespace Heurist\Records\Query;

/** Immutable normalized top-level record search request. */
final class SearchRequest
{
    /**
     * Operations of /{domain}/aggregate (plan 20 Phase 3). Internally they are still
     * detail values; the public search refuses them as detail.
     */
    public const AGGREGATE_OPS = array('count', 'rectypes', 'values', 'minmax', 'ranges', 'crosstab');

    public array $query;
    public int $limit;
    public int $offset;
    public $fields;
    public string $detail;
    public bool $resolveDetails;
    /** defs=1: meta.recordTypes and meta.terms of the definitions used by the page. */
    public bool $defs;
    /** Request sort overriding a top-level query sort. */
    public $sort;
    /** Whether sort was explicitly supplied, including an empty sort. */
    public bool $sortProvided;
    /** Additional query predicate/group ANDed with the base query. */
    public $filter;
    /** op=values: the field, a substring filter and the order (count|value). */
    public $valueField;
    public string $valueText;
    public string $valueSort;
    /** op=ranges: groupby (dates), ranges (numbers), match (overlap|within). */
    public array $valueRanges = array();
    /** op=values: link predicates from the main records to the records carrying the field. */
    public array $valueVia = array();
    /** op=crosstab: the dimensions and the measure (CrossTabulator::describe, plan 27q2). */
    public $crosstab = null;
    /** False: a full page does not run the count query; `total` is then -1 (unknown). */
    public bool $countTotal = true;

    /** Initialise and constrain all externally supplied request options. */
    public function __construct(array $query, array $options = array())
    {
        $this->query = $query;
        $this->limit = min(100000, max(1, intval($options['limit'] ?? 1000)));
        $this->offset = max(0, intval($options['offset'] ?? 0));
        if(array_key_exists('total', $options) && $options['total'] !== null && $options['total'] !== ''){
            $this->countTotal = filter_var($options['total'], FILTER_VALIDATE_BOOLEAN);
        }
        $this->fields = $options['fields'] ?? null;
        $detail = strtolower(trim((string)($options['detail'] ?? 'records')));
        $this->detail = $detail === '' ? 'records' : $detail;
        $this->resolveDetails = filter_var($options['resolveDetails'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $this->defs = filter_var($options['defs'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $this->sortProvided = array_key_exists('sort', $options);
        $this->sort = $this->sortProvided ? $options['sort'] : null;
        $this->filter = $options['filter'] ?? null;
        $this->valueField = $options['field'] ?? null;
        $this->valueText = trim((string)($options['text'] ?? ''));
        $this->valueSort = strtolower(trim((string)($options['valueSort'] ?? 'count'))) === 'value' ? 'value' : 'count';
        if(isset($options['via']) && is_array($options['via'])){ $this->valueVia = array_values($options['via']); }
        foreach(array('groupby', 'ranges', 'match') as $key){
            if(isset($options[$key]) && is_scalar($options[$key])){ $this->valueRanges[$key] = (string)$options[$key]; }
        }
        $this->crosstab = $options['crosstab'] ?? null;
        if($this->detail === 'values'){
            $this->limit = min(FieldValueCounter::MAX_LIMIT, $this->limit);
        }
    }
}
