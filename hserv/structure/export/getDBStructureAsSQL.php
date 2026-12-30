<?php
/**
* getDBStructureAsSQL.php - Returns database definitions (rectypes, details etc.) as SQL statements ready for INSERT processing
*
* Uses $_REQUEST["includeUgrps"] (default: 1) will output user and group information in addition to definitions
* Uses $_REQUEST["approvedDefsOnly"] (default: 1) will only output Reserved and Approved definitions
*
* @project     Heurist academic knowledge management system
* @package Structure
* @link        https://HeuristNetwork.org
* @copyright   (C) 2005-2023 University of Sydney, (C) 2024 onwards Heurist Network
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @author      Tom Murtagh
* @author      Kim Jackson
* @author      Stephen White
* @author      Artem Osmakov   <osmakov@gmail.com>
* @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
* @since       3.2.0
*/
use hserv\structure\export\DbStructureExport;

require_once __DIR__.'/../../../hclient/framecontent/initPageMin.php';

(new DbStructureExport($system))->outputSQL($_REQUEST);
