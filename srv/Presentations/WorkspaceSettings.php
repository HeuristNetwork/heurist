<?php
/**
* WorkspaceSettings.php - Check of the configuration of a workspace (Presentation set of kind workspace, plan 21b)
*
* `{items: [{kind: "source", id, title}], mode, group, search, active: "source:<id>"}`: the query sources in their order
* and how HFilter shows them. Only the form is checked: a query source that was deleted later is ignored by the client.
*
* @project     Heurist academic knowledge management system
* @package     Presentations
* @link        https://HeuristNetwork.org
* @copyright   (C) 2026 Heurist Network Association. All rights reserved.
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @author      Artem Osmakov   <osmakov@gmail.com>
* @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
* @since       8.0
*/

declare(strict_types=1);

namespace Heurist\Presentations;

/** Form check of the settings of a workspace. */
final class WorkspaceSettings
{
    public const MODES = array('buttons', 'list', 'select', 'tree');

    /**
     * Problems of the settings, empty when they are fine.
     *
     * @param array $settings Decoded JSON object.
     * @return array<int,string>
     */
    public static function problems(array $settings): array
    {
        $problems = self::itemProblems($settings['items'] ?? array(), 'items');
        if(isset($settings['mode']) && !in_array($settings['mode'], self::MODES, true)){
            $problems[] = 'mode must be one of '.implode(', ', self::MODES);
        }
        foreach(array('group', 'search') as $flag){
            if(isset($settings[$flag]) && !is_bool($settings[$flag])){ $problems[] = $flag.' must be true or false'; }
        }
        $active = $settings['active'] ?? null;
        if($active !== null && !(is_string($active) && preg_match('/^source:[1-9]\d*$/', $active) === 1)){
            $problems[] = 'active must be the key of a query source (source:12)';
        }
        return $problems;
    }

    /**
     * Problems of a list of query sources and folders ({folder: name, children: [...]}).
     *
     * @param mixed $items
     * @param string $path Its place, for the message.
     * @return array<int,string>
     */
    private static function itemProblems($items, string $path): array
    {
        if(!is_array($items) || ($items !== array() && array_keys($items) !== range(0, count($items) - 1))){
            return array($path.' must be a list');
        }
        $problems = array();
        foreach($items as $index => $item){
            $place = $path.'['.$index.']';
            if(is_array($item) && array_key_exists('folder', $item)){
                if(!is_string($item['folder']) || trim($item['folder']) === ''){ $problems[] = $place.' must have the name of the folder'; }
                $problems = array_merge($problems, self::itemProblems($item['children'] ?? array(), $place.'.children'));
                continue;
            }
            $id = is_array($item) ? ($item['id'] ?? null) : null;
            if(!is_array($item) || ($item['kind'] ?? '') !== 'source' || !(is_int($id) || (is_string($id) && ctype_digit($id))) || intval($id) < 1){
                $problems[] = $place.' must be a query source with its id';
            }
        }
        return $problems;
    }
}
