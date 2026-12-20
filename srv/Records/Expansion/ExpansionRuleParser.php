<?php
/**
* ExpansionRuleParser.php - Ruleset validation and compact-path conversion
*
* @project     Heurist academic knowledge management system
* @package     Records\Search
* @link        https://HeuristNetwork.org
* @copyright   (C) 2026 Heurist Network Association. All rights reserved.
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @author      Artem Osmakov   <osmakov@gmail.com>
* @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
* @since       8.0
*/

namespace Heurist\Records\Expansion;


use Heurist\Records\Query\Parser\RecordQueryParser;
use Heurist\Records\Query\QueryValidationException;

/** Parses canonical JSON rules and the established compact path notation. */
final class ExpansionRuleParser
{
    /**
     * A link of a field path: the operator, its field and, for relationships only, the
     * relation types with dots (commas separate field codes in requests): r155.3001.3002
     */
    private const FIELD_LINK = '/^(?:(?:lt|lf)[0-9]*|(?:rt|rf|r)[0-9]*(?:\.[0-9]+)*)$/i';

    /** @var RecordQueryParser */
    private $queryParser;

    public function __construct(?RecordQueryParser $queryParser = null)
    {
        $this->queryParser = $queryParser ?? new RecordQueryParser();
    }

    /** Is it a link step of a field path (lt12, lf, r155.3001)? */
    public static function isFieldLink(string $token): bool
    {
        return preg_match(self::FIELD_LINK, $token) === 1;
    }

    /**
     * Links of a field path without its last part: 10:lt134:12, 10:r155.3001:14.
     *
     * @param string[] $tokens Path parts.
     * @param bool $relation The field belongs to the relationship record, so the last
     *        link must be a relationship.
     */
    public static function isTraversalPath(array $tokens, bool $relation = false): bool
    {
        $count = count($tokens);
        if($count < 3 || $count%2 === 0 || !ctype_digit($tokens[0])){ return false; }
        for($index=1; $index<$count; $index+=2){
            if(!self::isFieldLink($tokens[$index]) || !ctype_digit($tokens[$index+1])){ return false; }
        }
        return !$relation || strtolower($tokens[$count-2][0]) === 'r';
    }

    /**
     * Read the code of a geographic or time field: rty:dty, a linked path (10:lt134:12:28,
     * 10:r155.3001:14:28) or a field of the relationship record (10:r155.3001:14:rel11).
     *
     * @return array{code:string,fieldId:int,traversal:?string,relation:bool}|null Null when
     *         it is not a field path.
     */
    public static function parseFieldPath(string $code): ?array
    {
        $tokens = array_map('trim', explode(':', $code));
        if(preg_match('/^(rel)?([0-9]+)$/i', (string)array_pop($tokens), $match) !== 1 || intval($match[2]) < 1){
            return null;
        }
        $relation = $match[1] !== '';
        $direct = !$relation && count($tokens) === 1 && ctype_digit($tokens[0]);
        if(!$direct && !self::isTraversalPath($tokens, $relation)){ return null; }
        return array(
            'code'=>$code,
            'fieldId'=>intval($match[2]),
            'traversal'=>$direct ? null : implode(':', $tokens),
            'relation'=>$relation
        );
    }

    /** Return a normalized rule tree without removing sibling branches. */
    public function parse($rules): array
    {
        if(is_string($rules)){
            $text = trim($rules);
            if($text === ''){ return array(); }
            $decoded = json_decode($text, true);
            if(json_last_error() === JSON_ERROR_NONE){
                $rules = $decoded;
            }else{
                return $this->pathToRules($text);
            }
        }
        if(!is_array($rules)){
            throw new QueryValidationException('Expansion rules must be a JSON ruleset or compact path');
        }
        if(isset($rules['query'])){ $rules = array($rules); }
        return $this->normalizeLevel($rules, 0);
    }

    /** Convert type:link:type compact notation to the canonical nested ruleset. */
    public function pathToRules(string $path): array
    {
        $tokens = array_values(array_filter(array_map('trim', explode(':', $path)), 'strlen'));
        // '*' is any record type: an empty linked query, i.e. the parent result
        $isType = static function(string $token): bool { return $token === '*' || ctype_digit($token); };
        if(count($tokens) < 3 || !$isType($tokens[0]) || count($tokens)%2 === 0){
            throw new QueryValidationException('Invalid compact expansion path: '.$path);
        }
        $parentType = $tokens[0] === '*' ? 0 : intval($tokens[0]);
        $root = array();
        $level =& $root;
        for($index=1; $index<count($tokens); $index+=2){
            if(!preg_match('/^(lt|lf|rt|rf|links|related|connected|r)([0-9]*)((?:\.[0-9]+)*)$/i', $tokens[$index], $match)
                || !$isType($tokens[$index+1])){
                throw new QueryValidationException('Invalid compact expansion path step: '.$tokens[$index]);
            }
            $operator = strtolower($match[1]);
            $field = $match[2];
            if($operator === 'connected' && $field !== ''){
                throw new QueryValidationException('connected does not accept a field: '.$tokens[$index]);
            }
            // relation types: r155.3001.3002, given to the engine as "r" of the parent query
            $relationTypes = array_values(array_filter(array_map('intval', explode('.', $match[3]))));
            if(!empty($relationTypes) && !in_array($operator, array('rt', 'rf', 'related', 'r'), true)){
                throw new QueryValidationException('Relation types need a relationship step: '.$tokens[$index]);
            }
            $childType = $tokens[$index+1] === '*' ? 0 : intval($tokens[$index+1]);
            if($tokens[$index+1] !== '*' && $childType < 1){
                throw new QueryValidationException('Record type IDs in paths must be positive');
            }
            $inverse = array('lt'=>'lf', 'lf'=>'lt', 'rt'=>'rf', 'rf'=>'rt',
                'links'=>'links', 'related'=>'related', 'r'=>'related', 'connected'=>'connected')[$operator];
            $key = $inverse.($field === '' ? '' : ':'.$field);
            $query = $childType > 0 ? array(array('t'=>$childType)) : array();
            $parentQuery = $parentType > 0 ? array(array('t'=>$parentType)) : array();
            if(!empty($relationTypes)){ $parentQuery[] = array('r'=>$relationTypes); }
            $query[] = array($key=>$parentQuery);
            $rule = array('query'=>$query);
            $level[] = $rule;
            $last = count($level)-1;
            $level[$last]['levels'] = array();
            $level =& $level[$last]['levels'];
            $parentType = $childType;
        }
        return $this->normalizeLevel($root, 0);
    }

    private function normalizeLevel(array $level, int $depth): array
    {
        if($depth > 20){ throw new QueryValidationException('Expansion rules are nested too deeply'); }
        if($this->isAssociative($level)){ $level = array($level); }
        $normalized = array();
        foreach($level as $rule){
            if(!is_array($rule) || !array_key_exists('query', $rule)){
                throw new QueryValidationException('Every expansion rule requires a query');
            }
            $query = $this->queryParser->normalize($rule['query']);
            $normalized[] = array(
                'query'=>$query,
                'ignore'=>!empty($rule['ignore']),
                'levels'=>$this->normalizeLevel($rule['levels'] ?? array(), $depth+1)
            );
        }
        return $normalized;
    }

    private function isAssociative(array $value): bool
    {
        return !empty($value) && array_keys($value) !== range(0, count($value)-1);
    }
}
