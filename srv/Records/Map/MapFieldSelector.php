<?php
/**
* MapFieldSelector.php - Parser for native and linked geographic fields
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

use Heurist\Records\Expansion\ExpansionRuleParser;
use Heurist\Records\Query\QueryValidationException;

/** Normalizes the geofields parameter without executing traversal or SQL. */
final class MapFieldSelector
{
    public function parse($geoFields): array
    {
        if($geoFields === null || $geoFields === '' || $geoFields === array()){
            return array('allNative'=>true, 'native'=>array(), 'linked'=>array());
        }
        $values = is_array($geoFields) ? $geoFields : explode(',', (string)$geoFields);
        $native = array();
        $linked = array();
        $allNative = false;
        foreach($values as $value){
            if(is_array($value)){
                throw new QueryValidationException('Legacy geofield query objects are not supported by the modern map pipeline');
            }
            $code = trim((string)$value);
            if($code === ''){ continue; }
            if(strtolower($code) === 'all'){
                $allNative = true;
            }elseif(ctype_digit($code) && intval($code)>0){
                $native[intval($code)] = intval($code);
            }else{
                $field = $this->parseCode($code);
                if($field['traversal'] === null){
                    $native[$field['fieldId']] = $field['fieldId'];
                }else{
                    $linked[$code] = $field;
                }
            }
        }
        return array(
            'allNative'=>$allNative,
            'native'=>array_values($native),
            'linked'=>array_values($linked)
        );
    }

    /** @return array{code:string,fieldId:int,traversal:?string,relation:bool} */
    private function parseCode(string $code): array
    {
        $field = ExpansionRuleParser::parseFieldPath($code);
        if($field === null){
            throw new QueryValidationException('Invalid geographic field path: '.$code);
        }
        return $field;
    }
}
