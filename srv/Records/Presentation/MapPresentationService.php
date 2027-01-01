<?php
/**
* MapPresentationService.php - Public map response builder
*
* Converts Map Document, Map Layer, and linked data-source records into stable,
* engine-neutral JSON structures for the public Heurist map API.
*
* @project     Heurist academic knowledge management system
* @package     map
* @link        https://HeuristNetwork.org
* @copyright   (C) 2026 Heurist Network Association. All rights reserved.
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @author      Artem Osmakov   <osmakov@gmail.com>
* @author      Ian Johnson     <ian.johnson@heuristnetwork.org>
* @since       8.0
*/
namespace Heurist\Records\Presentation;

use Heurist\Files\FileUrls;
use Heurist\Definitions\DefinitionLookup;
use Heurist\Runtime\RuntimeContext;


/**
 * Builds public MapDocument and MapLayer representations.
 *
 * This service coordinates the record-type adapters, term lookup, bookmark
 * parsing, source detection, and conversion of stored JSON definitions without
 * introducing dependencies on a particular client-side mapping engine.
 */
class MapPresentationService
{

    private RuntimeContext $runtime;
    private PresentationRecordRepository $documents;
    private PresentationRecordRepository $layers;
    private PresentationRecordRepository $terms;
    private DefinitionLookup $definitions;

    /**
     * Initialise the map presentation service.
     *
     * @param PresentationRecordRepository $records Direct read-only record access.
     * @param RuntimeContext $runtime Current database and URL context.
     * @param DefinitionLookup $definitions Definitions (terms by concept code).
     */
    public function __construct(
        PresentationRecordRepository $records,
        RuntimeContext $runtime,
        DefinitionLookup $definitions
    )
    {
        $this->runtime = $runtime;
        $this->documents = $records;
        $this->layers = $records;
        $this->terms = $records;
        $this->definitions = $definitions;
    }

    /**
     * Build the public MapDocument response for a record.
     *
     * Referenced layers retain the order in which DT_MAP_LAYER values are stored.
     * Bookmark text is preserved and parsed when its format is recognised.
     *
     * @param int $recordId RT_MAP_DOCUMENT record ID.
     * @return array|null Public MapDocument response, or null when unavailable.
     */
    public function getDocument(int $recordId): ?array
    {
        $record = $this->documents->getPublicRecord($recordId, 'RT_MAP_DOCUMENT');
        if(!$record){ return null; }

        $bookmarkRaw = $this->scalar($this->documents->value($record, 'DT_MAP_BOOKMARK'));
        $layerIds = array_values(array_filter(array_map('intval',
            $this->documents->values($record, 'DT_MAP_LAYER'))));
        $layers = array();
        foreach($layerIds as $index=>$layerId){
            $layer = $this->layers->getPublicRecord($layerId, 'RT_MAP_LAYER');
            if(!$layer){ continue; }
            $layers[] = array(
                'id' => $layerId,
                'recordId' => $layerId,
                'title' => (string)($layer['rec_Title'] ?? ''),
                'order' => $index + 1,
                'visible' => $this->termBoolean($this->layers->value($layer, 'DT_IS_VISIBLE'), true)
            );
        }

        return array(
            'format' => 'heurist-map-document',
            'version' => 1,
            'id' => intval($record['rec_ID']),
            'title' => (string)($record['rec_Title'] ?? ''),
            'mapBookmark' => $this->parseBookmark($bookmarkRaw),
            'bounds' => $this->normaliseGeo($this->documents->value($record, 'DT_GEO_OBJECT')),
            'symbology' => $this->decodeJson($this->documents->value($record, 'DT_SYMBOLOGY')),
            'minZoom' => $this->numberOrNull($this->documents->value($record, 'DT_MINIMUM_ZOOM_LEVEL')),
            'maxZoom' => $this->numberOrNull($this->documents->value($record, 'DT_MAXIMUM_ZOOM_LEVEL')),
            'minimumZoomKm' => $this->numberOrNull($this->documents->value($record, 'DT_MAXIMUM_ZOOM')),
            'maximumZoomKm' => $this->numberOrNull($this->documents->value($record, 'DT_MINIMUM_ZOOM')),
            'zoomToPointInKM' => $this->numberOrNull($this->documents->value($record, 'DT_ZOOM_KM_POINT')),
            'worldBaseMap' => $this->termDescriptor($this->documents->value($record, 'DT_WORLD_BASEMAP')),
            'crs' => $this->termDescriptor($this->documents->value($record, 'DT_CRS')),
            'layers' => $layers
        );
    }

    /**
     * Build the public MapLayer response for a record.
     *
     * The returned structure separates source configuration, styling, timeline
     * configuration, and display behaviour, and contains no native map-engine
     * objects or runtime layer identifiers.
     *
     * @param int $recordId RT_MAP_LAYER record ID.
     * @return array|null Public MapLayer response, or null when unavailable.
     */
    public function getLayer(int $recordId): ?array
    {
        $layer = $this->layers->getPublicRecord($recordId, 'RT_MAP_LAYER');
        if(!$layer){ return null; }
        $sourceRecord = $this->layers->getDataSource($layer);
        if(!$sourceRecord){ return null; }

        // Native zoom levels may be defined on the MapLayer itself or inherited
        // from its linked source record. For a Query Source the layer is shown
        // in the intersection of both ranges; when they do not overlap, the
        // source range wins (it belongs to the data definition shared by every
        // layer using it). For other sources (notably tiled images, where the
        // source range is the native tile range) explicit MapLayer values take
        // precedence.
        $layerMinZoom = $this->numberOrNull($this->layers->value($layer, 'DT_MINIMUM_ZOOM_LEVEL'));
        $layerMaxZoom = $this->numberOrNull($this->layers->value($layer, 'DT_MAXIMUM_ZOOM_LEVEL'));
        $sourceMinZoom = $this->numberOrNull($this->layers->value($sourceRecord, 'DT_MINIMUM_ZOOM_LEVEL'));
        $sourceMaxZoom = $this->numberOrNull($this->layers->value($sourceRecord, 'DT_MAXIMUM_ZOOM_LEVEL'));
        $dynamicRequests = $this->termBoolean($this->layers->value($sourceRecord, 'DT_IS_LOADED_BY_EXTENT'), false);

        $isQuerySource = $this->layers->codeId('RT_QUERY_SOURCE') === intval($sourceRecord['rec_RecTypeID'] ?? 0);
        if($isQuerySource){
            list($effectiveMinZoom, $effectiveMaxZoom) = $this->intersectZoomRanges(
                $layerMinZoom, $layerMaxZoom, $sourceMinZoom, $sourceMaxZoom
            );
        }else{
            $effectiveMinZoom = $layerMinZoom !== null ? $layerMinZoom : $sourceMinZoom;
            $effectiveMaxZoom = $layerMaxZoom !== null ? $layerMaxZoom : $sourceMaxZoom;
        }

        // Date fields of the timeline: those of the layer, without them those of its source (Query Source)
        $timelineFields = $this->timelineFields($layer) ?: $this->timelineFields($sourceRecord);

        $style = $this->buildStyle($this->layers->value($layer, 'DT_SYMBOLOGY'));
        // Animation and Styles (2-1090) of the layer: connection and styles of its story elements (plan 27q4 §12);
        // the text as stored, the client reads it as the field of a story element
        $storyStyles = $this->scalar($this->layers->value($layer, 'DT_ANIMATION_STYLES'));

        return array(
            'format' => 'heurist-map-layer',
            'version' => 1,
            'id' => intval($layer['rec_ID']),
            'title' => (string)($layer['rec_Title'] ?? ''),
            'description' => '',
            'visible' => $this->termBoolean($this->layers->value($layer, 'DT_IS_VISIBLE'), true),
            'selectable' => true,
            'source' => $this->buildSource($sourceRecord),
            'style' => $style,
            'storyStyles' => $storyStyles !== null && trim($storyStyles) !== '' ? $storyStyles : null,
            'timeline' => array(
                'enabled' => !empty($timelineFields),
                'fields' => array_values($timelineFields)
            ),
            'options' => array(
                //'markerClustering' => false, to be implemented later
                'zoomToExtent' => false,
                'dynamicRequests' => $dynamicRequests,
                'minZoom' => $effectiveMinZoom,
                'maxZoom' => $effectiveMaxZoom,
                'minimumZoomKm' => $this->numberOrNull($this->layers->value($layer, 'DT_MAXIMUM_ZOOM')),
                'maximumZoomKm' => $this->numberOrNull($this->layers->value($layer, 'DT_MINIMUM_ZOOM')),
                'popupTemplate' => $this->scalar($this->layers->value($layer, 'DT_SMARTY_TEMPLATE')),
                'legendVisibility' => $this->legendVisibility($this->layers->value($layer, 'DT_LEGEND_OUT_ZOOM'))
            )
        );
    }

    /**
     * Date field codes stored in DT_TIMELINE_FIELDS of a record.
     *
     * @param array $record Map layer or its source record.
     * @return array<int,string>
     */
    private function timelineFields(array $record): array
    {
        return array_values(array_filter(
            array_map(static function($value){ return trim((string)$value); },
                $this->layers->values($record, 'DT_TIMELINE_FIELDS')),
            static function($value){ return $value !== ''; }
        ));
    }

    /**
     * Visibility of a layer in the legend (DT_LEGEND_OUT_ZOOM).
     *
     * @param mixed $value Term id.
     * @return string|null `disabled` or `hidden` while the layer is out of its zoom range, `never`: always hidden;
     *                     null: always shown.
     */
    private function legendVisibility($value): ?string
    {
        $termId = intval($value);
        if($termId < 1){ return null; }
        foreach(array(
            'TRM_LEGEND_OUT_ZOOM_DISABLED' => 'disabled',
            'TRM_LEGEND_OUT_ZOOM_HIDDEN' => 'hidden',
            'TRM_LEGEND_ALWAYS_HIDDEN' => 'never'
        ) as $constant => $visibility){
            if($this->layers->codeId($constant) === $termId){ return $visibility; }
        }
        return null;
    }

    /**
     * Intersect a MapLayer zoom range with its source zoom range.
     *
     * A missing bound (null) means "no limit". When the two ranges do not
     * overlap, the source range is returned unchanged.
     *
     * @param int|float|null $layerMin MapLayer minimum native zoom.
     * @param int|float|null $layerMax MapLayer maximum native zoom.
     * @param int|float|null $sourceMin Source minimum native zoom.
     * @param int|float|null $sourceMax Source maximum native zoom.
     * @return array{0: int|float|null, 1: int|float|null} Effective [min, max].
     */
    private function intersectZoomRanges($layerMin, $layerMax, $sourceMin, $sourceMax): array
    {
        $min = $layerMin === null ? $sourceMin
            : ($sourceMin === null ? $layerMin : max($layerMin, $sourceMin));
        $max = $layerMax === null ? $sourceMax
            : ($sourceMax === null ? $layerMax : min($layerMax, $sourceMax));

        if($min !== null && $max !== null && $min > $max){
            return array($sourceMin, $sourceMax);
        }
        return array($min, $max);
    }

    private function buildSource(array $record): array
    {
        $rty = intval($record['rec_RecTypeID'] ?? 0);
        $type = 'record';
        $sourceCode = null;
        $map = array(
            'RT_QUERY_SOURCE' => 'heurist-query',
            'RT_MAP_LAYER' => 'heurist-query',
            'RT_TLCMAP_DATASET' => 'heurist-query',
            'RT_TILED_IMAGE_SOURCE' => 'tile',
            //'RT_GEOTIFF_SOURCE' => 'geotiff',
            'RT_IMAGE_SOURCE' => 'image',
            'RT_KML_SOURCE' => 'remote-geojson',
            'RT_FILE_SOURCE' => 'remote-geojson', //csv, kml, geojson
            'RT_SHP_SOURCE' => 'remote-geojson'
        );
        foreach($map as $constant=>$candidate){

            if($this->layers->codeId($constant) === $rty){
                $type = $candidate;
                $sourceCode = $constant;
                break;
            }
        }

        $source = array(
            'type' => $type,
            'recordId' => intval($record['rec_ID'] ?? 0),
            'title' => (string)($record['rec_Title'] ?? '')
        );
        if($sourceCode === 'RT_QUERY_SOURCE'){
            $source['dataSourceReference'] = array(
                'type' => 'source',
                'id' => intval($record['rec_ID'] ?? 0)
            );
        }

        $file = $this->layers->value($record, 'DT_FILE_RESOURCE');        

        if($type=='remote-geojson'){
            // All file-backed map sources are served through the common map-data API.
            // MapDataSourceService detects KML/KMZ/CSV/TSV/GeoJSON/SHP internally.
            $source['url'] = $this->runtime->baseUrl.'api/'
                .rawurlencode($this->runtime->databaseName).'/map/data/'
                .intval($record['rec_ID']); //.'?format=geojson'; geojson is default output
        }elseif($type=='tile'){

            $fileId = $this->layers->value($record, 'DT_SERVICE_URL');
            $fileinfo = $this->layers->getUploadedFile($fileId);
            $mbtiles = false;
            if(!empty($fileinfo)){
                $url = $fileinfo['ulf_ExternalFileReference'];
                // Registered MBTiles stacks store a relative filename, not a tile directory.
                // The container's extension is unrelated to the images served by mbtiles.php.
                $mbtiles = !preg_match('~^(?:[a-z][a-z0-9+.-]*:|//)~i', $url)
                    && strtolower(pathinfo($url, PATHINFO_EXTENSION)) === 'mbtiles';
                if($mbtiles){
                    $trmId = intval($this->layers->value($record, 'DT_FILE_EXT'));
                    $extension = $trmId > 0 ? $this->terms->getTermCode($trmId) : null;
                    $extension = $extension ?: 'png';
                    $tileset = substr($url, 0, -strlen('.mbtiles'));
                    $tileset = implode('/', array_map('rawurlencode', explode('/', ltrim($tileset, '/'))));
                    $url = $this->runtime->baseUrl.'mbtiles.php?'
                        .rawurlencode($this->runtime->databaseName).'/'.$tileset.'/{z}/{x}/{y}.'.$extension;
                }

                if(!(strpos($url,'{q}')>0 || strpos($url,'{z}/{x}/{y}')>0)){
                    $url = rtrim($url,'/') . '/{z}/{x}/{y}.'.$fileinfo['ulf_MimeExt'];
                    /*
                    $mimeType = intval($this->layers->value($record, 'DT_FILE_EXT'));
                    if($mimeType>0){
                        $mimeType = $this->definitions->term($mimeType)['conceptid'] ?? null;
                        $extension = ($mimeType == '2-540')? 'png' :($mimeType == '2-537'?'jpg':'gif');
                        $url = $url.'.'.$extension;
                    }
                    */
                }

                $source['url'] = $url;
            }

            $source['bounds'] = $this->normaliseGeo($this->layers->value($record, 'DT_GEO_OBJECT'));
            // 
            $minZoom = $this->layers->value($record, 'DT_MINIMUM_ZOOM_LEVEL');
            $maxZoom = $this->layers->value($record, 'DT_MAXIMUM_ZOOM_LEVEL');

            if($minZoom>0) { $source['minZoom'] = $minZoom; }
            $source['maxZoom'] = ($maxZoom>0)?$maxZoom :19; //mandatory

            $schema = $this->layers->value($record, 'DT_MAP_IMAGE_LAYER_SCHEMA');
            //if($schema !== null){ $source['tileSchema'] = $schema; }
            //TMS naming schema
            $tmsSchema = $this->definitions->localId('trm', '2-548');
            // mbtiles.php already converts XYZ coordinates to the stored TMS tile rows.
            if(!$mbtiles && intval($schema) == $tmsSchema){
                $source['tms'] = true;    
            }

        }elseif($type=='image'){

            $fileinfo = $this->layers->getUploadedFile($file);
            if(!empty($fileinfo)){
                $url = @$fileinfo['ulf_ExternalFileReference'];    
                if(!$url){
                    $fileIdObfuscated = @$fileinfo['ulf_ObfuscatedFileID'];
                    // the file itself (plan 34; tiled images are redirected to legacy by the endpoint)
                    $url = FileUrls::url((string)$fileIdObfuscated, 'asset', $this->runtime->databaseName, $this->runtime->baseUrl);
                }
            }
            $source['bounds'] = $this->normaliseGeo($this->layers->value($record, 'DT_GEO_OBJECT'));
            $source['url'] = $url;

        }else{ //heurist-query
            $query = $this->layers->value($record, 'DT_QUERY_STRING');
            if($query !== null){ $source['query'] = $this->parseQuery($query); }

            $geoFields = array_values(array_filter(
                $this->layers->values($record, 'DT_GEO_FIELDS'),
                static function($value){
                    return $value !== null && trim((string)$value) !== '';
                }
            ));
            if(!empty($geoFields)){ $source['geoFields'] = $geoFields; }

            $featureMode = $this->termBoolean(
                $this->layers->value($record, 'DT_GEO_OUTPUTMODE'),
                false
            );
            $source['geoOutputMode'] = $featureMode ? 'features' : 'records';

            // network on the map: only a Query Source has it (2-1090 of a layer styles its story elements)
            if($this->layers->codeId('RT_QUERY_SOURCE') === intval($record['rec_RecTypeID'] ?? 0)){
                $network = QuerySourcePresentationService::parseNetwork($this->layers->value($record, 'DT_ANIMATION_STYLES'));
                if($network !== null){ $source['network'] = $network; }
            }

            $url = $this->layers->value($record, 'DT_SERVICE_URL');
            if($url !== null){
                $source['url'] = $this->scalar($url);
                if(stripos((string)$source['url'], '/info.json') !== false){ $source['type'] = 'iiif'; }
            }
        }
        if($file !== null){ $source['fileId'] = intval($file); }

        //$world = $this->layers->value($record, 'DT_MAP_IMAGE_WORLDFILE');
        //if($world !== null){ $source['worldFile'] = $this->scalar($world); }
        $crs = $this->layers->value($record, 'DT_CRS');
        if($crs !== null){ $source['crs'] = $this->termDescriptor($crs); }
        return $source;
    }


    /**
     * Normalize persisted DT_SYMBOLOGY to the canonical public style format.
     *
     * Canonical values are:
     *  - a plain symbol object when no thematic renderers exist;
     *  - {symbol:{...}, thematic:[...]} when thematic renderers exist.
     *
     * Legacy array values remain readable.
     *
     * @param mixed $value Raw DT_SYMBOLOGY detail value.
     * @return array Canonical style value.
     */
    private function buildStyle($value): array
    {
        $decoded = $this->decodeJson($value);
        if(!is_array($decoded)){ return array(); }

        $keys = array_keys($decoded);
        $isList = empty($decoded) || $keys === range(0, count($decoded) - 1);

        $symbol = array();
        $thematic = array();

        if(!$isList && (array_key_exists('symbol', $decoded) || array_key_exists('thematic', $decoded))){
            $symbol = isset($decoded['symbol']) && is_array($decoded['symbol'])
                ? $decoded['symbol']
                : array();
            $thematic = isset($decoded['thematic']) && is_array($decoded['thematic'])
                ? array_values($decoded['thematic'])
                : array();
        }elseif($isList){
            // Legacy format: [baseSymbol, thematicRenderer, ...].
            foreach($decoded as $item){
                if(!is_array($item)){ continue; }
                if(isset($item['fields']) && is_array($item['fields'])){
                    $thematic[] = $item;
                }else{
                    $symbol = isset($item['symbol']) && is_array($item['symbol'])
                        ? $item['symbol']
                        : $item;
                }
            }
        }else{
            // Simple non-thematic symbology.
            $symbol = $decoded;
        }

        return count($thematic)>0
            ? array('symbol'=>$symbol, 'thematic'=>$thematic)
            : $symbol;
    }

    private function parseBookmark(?string $raw): ?array
    {
        if($raw === null || trim($raw) === ''){ return null; }
        $parts = array_map('trim', explode(',', $raw));
        $result = array('raw'=>$raw, 'type'=>strtolower((string)$parts[0]));
        if(strcasecmp((string)$parts[0], 'Extent') === 0 && count($parts) >= 5){
            $result['bounds'] = array(
                'west'=>(float)$parts[2], 'south'=>(float)$parts[1],
                'east'=>(float)$parts[4], 'north'=>(float)$parts[3]
            );
            if(isset($parts[5])){ $result['minimumZoom'] = $this->numberOrNull($parts[5]); }
            if(isset($parts[6])){ $result['maximumZoom'] = $this->numberOrNull($parts[6]); }
        }elseif(strcasecmp((string)$parts[0], 'Point') === 0 && count($parts) >= 3){
            $result['point'] = array('latitude'=>(float)$parts[1], 'longitude'=>(float)$parts[2]);
            if(isset($parts[3])){ $result['zoom'] = $this->numberOrNull($parts[3]); }
        }
        return $result;
    }

    private function termDescriptor($value): ?array
    {
        $id = intval($value);
        if($id < 1){ return null; }
        return array('id'=>$id, 'code'=>$this->terms->getTermCode($id), 'label'=>$this->terms->getTermLabel($id));
    }

    private function termBoolean($value, bool $default): bool
    {
        if($value === null || $value === ''){ return $default; }
        if($value === false || $value === 0 || $value === '0'){ return false; }
        if($value === true || $value === 1 || $value === '1'){ return true; }
        $code = strtolower((string)$this->terms->getTermCode(intval($value)));
        $label = strtolower((string)$this->terms->getTermLabel(intval($value)));
        return !in_array($code, array('no', 'false', '0'), true) && !in_array($label, array('no', 'false'), true);
    }

    private function parseQuery($value)
    {
        if(is_array($value)){ return $value; }
        $text = trim((string)$value);
        $json = json_decode($text, true);
        if(is_array($json)){ return $json; }
        return ltrim($text, '?');
        //parse_str(ltrim($text, '?'), $parsed);
        //return !empty($parsed) ? $parsed : array('q'=>$text);
    }

    private function decodeJson($value)
    {
        if($value === null || $value === ''){ return null; }
        if(is_array($value)){ return $value; }
        $decoded = json_decode((string)$value, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : array('raw'=>(string)$value);
    }

    private function normaliseGeo($value)
    {
        if($value === null || $value === ''){ return null; }

        $bbox = null;
        $geom = \geoPHP::load($value, 'wkt');
        if($geom!==null && !$geom->isEmpty()){
            $bbox = $geom->getBBox();
        }
        return $bbox;

        //return array('raw'=>(string)$value);
    }

    private function scalar($value): ?string
    {
        if($value === null){ return null; }
        return is_scalar($value) ? (string)$value : json_encode($value);
    }

    private function numberOrNull($value)
    {
        return is_numeric($value) ? 0 + $value : null;
    }
}
