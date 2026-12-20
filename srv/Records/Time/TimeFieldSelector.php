<?php
/**
* TimeFieldSelector.php - Parser for native and linked temporal fields
*
* Normalizes the public `timefields` parameter. It deliberately performs no
* SQL and no record traversal; those responsibilities remain in the shared
* record-data and expansion services.
*
* @project     Heurist academic knowledge management system
* @package     Records\Time
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @since       8.0
*/

declare(strict_types=1);

namespace Heurist\Records\Time;

use Heurist\Records\Expansion\ExpansionRuleParser;
use Heurist\Records\Query\QueryValidationException;

/** Normalizes direct detail IDs and linked detail paths requested by timeline. */
final class TimeFieldSelector
{
    /**
     * @return array{allNative:bool,native:array<int,int>,linked:array<int,array<string,mixed>>}
     */
    public function parse($timeFields): array
    {
        if($timeFields === null || $timeFields === '' || $timeFields === array()){
            return array('allNative'=>true, 'native'=>array(), 'linked'=>array());
        }

        $values = is_array($timeFields) ? $timeFields : explode(',', (string)$timeFields);
        $native = array();
        $linked = array();
        $allNative = false;

        foreach($values as $value){
            if(is_array($value)){
                throw new QueryValidationException('Timeline timefields must be detail IDs or linked field paths');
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
            throw new QueryValidationException('Invalid temporal field path: '.$code);
        }
        return $field;
    }
}
