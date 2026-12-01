<?php
/**
* PageContent.php - Semi-static content of a website page (plan 27e)
*
* Values of the elements with `data-h-field` (`207439.2-1`, `website.2-1`, `page.2-1`, `record.2-1` = the record of
* the URL on a record page, plan 27g) and the HTML of the
* widgets `report`, `cards` and `gallery`. Used by PageRenderer on a dynamic page (per request, the rights of
* the visitor) and on a generated page (at build, guest rights): the same classes, no HTTP.
*
* @project     Heurist academic knowledge management system
* @package     Website
* @link        https://HeuristNetwork.org
* @copyright   (C) 2026 Heurist Network Association. All rights reserved.
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @author      Artem Osmakov   <osmakov@gmail.com>
* @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
* @since       8.0
*/

declare(strict_types=1);

namespace Heurist\Website;

use Heurist\Reports\ReportOutputStore;
use Heurist\Utilities\LanguageCodes;
use Heurist\Utilities\Temporal;

/** Field values and widget HTML of a page. */
final class PageContent
{
    /** Hard limit of the records of a cards widget (plan 27e §9). */
    public const CARD_LIMIT = 50;

    /** Bytes of a generated report shown with `display: cut` (plan 27e §28). */
    public const REPORT_CUT = 102400;

    private WebsiteRepository $repository;
    private LanguageCodes $languages;
    /** @var array{search:callable,render:callable,generated:string,baseUrl:string,database:string} */
    private array $services;
    /** @var array<int,array|null> */
    private array $records = array();

    /**
     * @param WebsiteRepository $repository Records with the rights of the visitor.
     * @param array $services `search` (query, limit) => record ids; `render` (template file, record id, language)
     *        => html or null; `generated` the folder of generated reports; `baseUrl`; `database`.
     */
    public function __construct(WebsiteRepository $repository, LanguageCodes $languages, array $services)
    {
        $this->repository = $repository;
        $this->languages = $languages;
        $this->services = $services;
    }

    /**
     * The value of a `data-h-field` reference as HTML.
     *
     * @param string $reference `<record id|website|page|record>.<field id or concept code>`.
     * @param array $context WebsiteService::context.
     * @return string|null HTML; '' for an empty field and for a record the visitor may not see (the snapshot must not show it,
     *         plan 27e §22); null when the reference or field is not valid: the snapshot stays.
     */
    public function field(string $reference, array $context): ?string
    {
        if(preg_match('/^(website|page|record|\d+)\.(\d+(?:-\d+)?)$/', $reference, $parts) !== 1){ return null; }
        $record = $this->sourceRecord($parts[1], $context);
        if($record === null){ return ''; }
        $definitions = $this->repository->definitions();
        $fieldId = $definitions->localId('dty', $parts[2]);
        if($fieldId < 1){ return null; }
        $values = WebsiteRepository::values($record, $fieldId);
        if(empty($values)){ return ''; }
        $language = (string)($context['language'] ?? 'ENG');
        switch($definitions->fieldType($fieldId)){
            case 'file':
                return $this->image($values);
            case 'enum':
            case 'relationtype':
                return self::text(implode(', ', $this->termLabels($values, $language)));
            case 'date':
                return self::text(implode(', ', array_map(static function($value) use ($language): string {
                    return (string)Temporal::toHumanReadable((string)$value, true, 0, '|', 'both', $language);
                }, $values)));
            case 'blocktext':
                // stored HTML, already purified on save
                return implode('', $this->inLanguage($values, $language));
            default:
                return self::text(implode(', ', $this->inLanguage($values, $language)));
        }
    }

    /**
     * The HTML of a widget for its host.
     *
     * @param array $instance Instance of the configuration.
     * @param array $context WebsiteService::context.
     * @return array{html:string,class:string}|null Null: not a widget of this class, or nothing to show.
     */
    public function widget(array $instance, array $context): ?array
    {
        $settings = is_array($instance['settings'] ?? null) ? $instance['settings'] : array();
        $language = strtolower((string)($context['language'] ?? 'eng'));
        // one visible: slideshow (`slider`), carousel (plan 27e §29) or tabs (plan 27q1 §5)
        $list = !in_array((string)($settings['presentation'] ?? 'list'), array('slider', 'carousel', 'tabs'), true);
        switch((string)($instance['type'] ?? '')){
            case 'report':
                $html = $this->report($settings, $language, $context);
                return $html === null ? null : array('html' => $html, 'class' => 'h-site-report');
            case 'cards':
                return array('html' => $this->cards($settings, $language, $context), 'class' => $list ? 'h-site-cards h-site-widget-list' : 'h-site-cards h-slider-pending');
            case 'badges':
                // the hosting organisation (block Hosted at, plan 27f §9.6), written now from the files of the installation
                if(($settings['source'] ?? '') === 'host'){
                    $html = HostInfo::badgeHtml((string)$this->services['baseUrl'], intval($settings['height'] ?? 48));
                    return array('html' => $html, 'class' => $html === '' ? 'h-site-badges h-site-badges-empty' : 'h-site-badges');
                }
                // logos with links (plan 27f §7): HTML made by the designer per language, as a gallery; height, gap and
                // alignment from the settings on the host (the purifier removes the style of the stored HTML)
                $html = is_array($settings['html'] ?? null) ? ($settings['html'][$language] ?? $settings['html']['def'] ?? null) : null;
                return is_string($html) ? array('html' => $html) + self::badgesLayout($settings) : null;
            case 'email':
                // the email form (plan 27h): messages go to the website (a standalone page: the database owner)
                $owner = $context['site'] ?? $context['page'] ?? null;
                return array('html' => EmailFormHtml::render($settings, intval($owner['rec_ID'] ?? 0), $language), 'class' => 'h-site-email');
            case 'gallery':
                $html = is_array($settings['html'] ?? null) ? ($settings['html'][$language] ?? $settings['html']['def'] ?? null) : null;
                if(is_string($html)){ $html = $this->linkRecords($html, $settings, $context); }
                return is_string($html) ? array('html' => $html, 'class' => $list ? 'h-site-gallery h-site-widget-list' : 'h-site-gallery h-slider-pending') : null;
        }
        return null;
    }

    /**
     * Class and style of the host of badges (review 2026-11-11): `h-site-badges-{start|center|end}`, the variables
     * --h-site-badge-height and --h-site-badge-gap (px); as badgesLayout of siteRuntime.js.
     */
    private static function badgesLayout(array $settings): array
    {
        $align = in_array($settings['align'] ?? '', array('start', 'center', 'end'), true) ? $settings['align'] : 'center';
        $height = intval($settings['height'] ?? 48);
        $gap = intval($settings['gap'] ?? 16);
        return array('class' => 'h-site-badges h-site-badges-'.$align,
            'style' => '--h-site-badge-height:'.($height > 0 ? min($height, 400) : 48).'px;--h-site-badge-gap:'.max(0, min($gap, 200)).'px');
    }

    /** The record of a reference: the website, the page, or a record the visitor may see. */
    private function sourceRecord(string $source, array $context): ?array
    {
        if($source === 'website'){ return $context['site'] ?? $context['page']; }
        if($source === 'page'){ return $context['page']; }
        // the record of the URL of a record page (plan 27g); none: the snapshot of the designer is replaced by ''
        if($source === 'record'){ return $context['record'] ?? null; }
        $id = intval($source);
        if(!array_key_exists($id, $this->records)){ $this->records[$id] = $this->repository->record($id); }
        return $this->records[$id];
    }

    /** The values of the language if there are any, else the values without a language, else all (draft 1 §5b). */
    private function inLanguage(array $values, string $language): array
    {
        $code = $this->languages->code3($language);
        $own = array();
        $plain = array();
        $all = array();
        foreach($values as $value){
            list($valueLanguage, $text) = $this->languages->splitPrefix((string)$value);
            $all[] = (string)$text;
            if($valueLanguage === null){ $plain[] = (string)$text; }
            elseif($valueLanguage === $code){ $own[] = (string)$text; }
        }
        return !empty($own) ? $own : (!empty($plain) ? $plain : $all);
    }

    /** Term labels in a language, the label itself without a translation. */
    private function termLabels(array $termIds, string $language): array
    {
        $definitions = $this->repository->definitions();
        $translated = $definitions->translations('trm_Label', array_map('intval', $termIds), (string)$this->languages->code3($language));
        $labels = array();
        foreach($termIds as $termId){
            $labels[] = $translated[(string)intval($termId)] ?? (string)($definitions->term(intval($termId))['term'] ?? '');
        }
        return array_values(array_filter($labels, 'strlen'));
    }

    /** An image of a file field: the first file. */
    private function image(array $fileIds): string
    {
        $url = $this->fileUrl(intval($fileIds[0] ?? 0));
        return $url === '' ? '' : '<img src="'.self::attribute($url).'" alt="">';
    }

    /**
     * URL of a registered file (the icon of a menu entry, an image field, the banner), or ''. New file endpoints
     * (2026-11-16): `web` = the reduced copy of a large image (images in the page), `asset` = the file itself (a
     * page-wide background); tiled, IIIF and remote files are redirected by the endpoint.
     */
    public function fileUrl(int $fileId, string $kind = 'web'): string
    {
        $key = $fileId > 0 ? $this->repository->fileKey($fileId) : '';
        return $key === '' ? '' : $this->services['baseUrl'].'api/'.rawurlencode($this->services['database'])
            .'/files/'.rawurlencode($key).'/'.($kind === 'asset' ? 'asset' : 'web');
    }

    /**
     * Content of a generated report: only the body of a whole document. The author of the website chose the
     * output, as a report of the cards (WebsiteRepository). `display`: `full` (default), `cut` (the first
     * REPORT_CUT bytes and a link Show more), `link` (only a link to the file). The link needs an output record
     * the visitor may see (plan 27e §28).
     */
    private function report(array $settings, string $language, array $context): ?string
    {
        $outputs = is_array($settings['files'] ?? null) ? $settings['files'] : array();
        $outputId = self::reportOutput($outputs, $language, strtolower((string)($context['languages'][0] ?? '')));
        // the file may hold data the visitor can not see (generated with the rights of its owner): only an output record
        // the visitor may see is shown, the same rule as its link (plan 27e §30)
        if($outputId < 1 || $this->repository->record($outputId) === null){ return null; }
        $file = (new ReportOutputStore((string)$this->services['generated']))->find($outputId);
        if($file === null || $file['format'] !== 'html'){ return null; }
        $display = (string)($settings['display'] ?? 'full');
        $url = self::attribute($this->services['baseUrl'].'api/'.rawurlencode($this->services['database']).'/output/'.$outputId.'/asset');
        if($display === 'link'){
            return '<a class="h-site-report-link" href="'.$url.'" target="_blank" rel="noopener">Open report</a>';
        }
        $html = (string)file_get_contents($file['path']);
        $html = preg_match('/<body\b[^>]*>(.*)<\/body\s*>/is', $html, $body) === 1 ? $body[1] : $html;
        if($display !== 'cut' || strlen($html) <= self::REPORT_CUT){ return $html; }
        return '<div class="h-site-report-part">'.CmsHtml::cut($html, self::REPORT_CUT).'</div>'
            .'<a class="h-site-report-more" href="'.$url.'" target="_blank" rel="noopener">Show more</a>';
    }

    /**
     * The output of a page language: the language, else `def`, else the default language of the website, else
     * the first one. As with texts, a language without its own output shows another one.
     *
     * @param array $outputs `{language: output id}`.
     * @param string $language Language of the page (lower case).
     * @param string $default Default language of the website (lower case), '' when not known.
     */
    public static function reportOutput(array $outputs, string $language, string $default = ''): int
    {
        $outputs = array_filter(array_map('intval', $outputs), static function(int $id): bool { return $id > 0; });
        foreach(array($language, 'def', $default) as $key){
            if($key !== '' && isset($outputs[$key])){ return $outputs[$key]; }
        }
        return empty($outputs) ? 0 : (int)reset($outputs);
    }

    /**
     * Cards of the records of the query, each one rendered with the card template. Mode `url` (record page, plan
     * 27g): the card of the record of the URL; without one (the designer) a note.
     */
    private function cards(array $settings, string $language, array $context = array()): string
    {
        $file = $this->repository->reportTemplate($settings['template'] ?? '');
        if(($settings['mode'] ?? '') === 'url'){
            $record = $context['record'] ?? null;
            if($file === ''){ return '<p class="h-site-note">Choose a template of the record page</p>'; }
            if($record === null){ return !empty($context['design']) ? '<p class="h-site-note">The record of the page URL is shown here</p>' : ''; }
            $ids = array(intval($record['rec_ID']));
        }else{
            // a public query source without parameters (plan 27l §11.4), read on each render: its latest query
            $query = ($settings['mode'] ?? '') === 'source'
                ? (isset($this->services['querySource']) && intval($settings['querySource'] ?? 0) > 0
                    ? call_user_func($this->services['querySource'], intval($settings['querySource'])) : null)
                : ($settings['query'] ?? null);
            if(!is_array($query) || empty($query) || self::hasParameters($query) || $file === ''){ return ''; }
            // at most `limit` cards (plan 27i1 review 1: the featured posts), never more than CARD_LIMIT
            $limit = intval($settings['limit'] ?? 0);
            $limit = $limit > 0 ? min($limit, self::CARD_LIMIT) : self::CARD_LIMIT;
            $ids = array_slice(array_map('intval', (array)call_user_func($this->services['search'], $query, $limit)), 0, $limit);
        }
        // the link of each card (plan 27g §6): rec_URL or the record page, a stretched link over the card
        $links = $this->recordLinks($ids, $settings, $context);
        // tabs (plan 27q1 §5): the title of the record is the label of its tab
        $heads = ($settings['presentation'] ?? '') === 'tabs' ? $this->repository->recordHeads($ids) : array();
        $html = '';
        foreach($ids as $id){
            $card = call_user_func($this->services['render'], $file, $id, $language);
            if(!is_string($card) || $card === ''){ continue; }
            $label = isset($heads[$id]) && $heads[$id]['title'] !== '' ? ' data-h-label="'.self::attribute($heads[$id]['title']).'"' : '';
            $html .= '<div class="h-site-card" data-h-rec="'.$id.'"'.$label.'>'.$card.($links[$id] ?? '').'</div>';
        }
        return $html;
    }

    /**
     * Links of records for an element with an action (plan 27g §6): `url` = rec_URL in a new window, `recordPage` = the
     * record on the record page `settings.recordPage` (URL from `context.recordPageUrl`). A link is a stretched `<a>`
     * over its element (CSS .h-site-rec-link) with the title of the record for screen readers and crawlers; a record the
     * visitor may not see, without rec_URL, or a page that is not a record page any more has none.
     *
     * @param int[] $ids
     * @param array $settings `action`, `recordPage`.
     * @param array $context WebsiteService::context with `recordPageUrl` (page id, record id) => URL or ''.
     * @return array<int,string> Record id => HTML of the link.
     */
    public function recordLinks(array $ids, array $settings, array $context): array
    {
        $action = (string)($settings['action'] ?? 'none');
        // Saved filter (plan 27j): constant values = the same link for every record; values from the record (phase B):
        // the link of each record
        if($action === 'savedFilter'){
            if(!SavedFilterLink::hasReferences($settings['values'] ?? null)){
                $link = $this->filterLink($settings, $context);
                return $link === '' ? array() : array_fill_keys(array_map('intval', $ids), $link);
            }
            $result = array();
            foreach($this->repository->records($ids) as $id => $record){
                $link = $this->filterLink($settings, $context, $record);
                if($link !== ''){ $result[intval($id)] = $link; }
            }
            return $result;
        }
        if($action !== 'url' && $action !== 'recordPage'){ return array(); }
        $pageUrl = $context['recordPageUrl'] ?? null;
        $pageId = intval($settings['recordPage'] ?? 0);
        if($action === 'recordPage' && ($pageId < 1 || !is_callable($pageUrl))){ return array(); }
        $result = array();
        foreach($this->repository->recordHeads($ids) as $id => $head){
            if($action === 'url'){
                $href = preg_match('#^(https?://|mailto:|/)#i', $head['url']) === 1 ? $head['url'] : '';
            }else{
                $href = (string)$pageUrl($pageId, $id);
            }
            if($href === ''){ continue; }
            $result[$id] = '<a class="h-site-rec-link" href="'.self::attribute($href).'"'
                .($action === 'url' ? ' target="_blank" rel="noopener"' : '').'><span class="h-site-visually-hidden">'
                .self::text($head['title'] !== '' ? $head['title'] : '#'.$id).'</span></a>';
        }
        return $result;
    }

    /**
     * Stored HTML with links added to the elements of records (`data-h-rec`, the figures of a gallery): the link at the
     * end of each element.
     */
    public function linkRecords(string $html, array $settings, array $context): string
    {
        if(strpos($html, 'data-h-rec') === false){ return $html; }
        preg_match_all('/<figure\b[^>]*\bdata-h-rec="(\d+)"/', $html, $found);
        $links = $this->recordLinks(array_map('intval', $found[1]), $settings, $context);
        if(empty($links)){ return $html; }
        return (string)preg_replace_callback('#(<figure\b[^>]*\bdata-h-rec="(\d+)"[^>]*>)(.*?)(</figure>)#s', static function(array $match) use ($links): string {
            return $match[1].$match[3].($links[intval($match[2])] ?? '').$match[4];
        }, $html);
    }

    /**
     * Go to a page (2026-11-14): a stretched link over the element to a page of this website (`context.pageLink`), with
     * the name of the page for screen readers; '' for a page that is not in the website (or a record page).
     */
    public function pageLink(int $pageId, array $context): string
    {
        $pageLink = $context['pageLink'] ?? null;
        $found = $pageId > 0 && is_callable($pageLink) ? $pageLink($pageId) : null;
        if(!is_array($found) || $found[0] === ''){ return ''; }
        return '<a class="h-site-rec-link" href="'.self::attribute($found[0]).'"><span class="h-site-visually-hidden">'
            .self::text($found[1] !== '' ? $found[1] : '#'.$pageId).'</span></a>';
    }

    /**
     * Saved filter (plan 27j): a stretched link over the element to the target page of this website (`context.pageLink`)
     * with the query source (or saved filter) and its values (`?source=<id>&v.<NAME>=`, SavedFilterLink); '' for a page that is not in the
     * website, a record page, or values over the limits.
     *
     * Values from the record (phase B) are filled in from $record; when none of them has a value there is no link (it
     * would show every record).
     *
     * @param array $settings `source` or `filter`, `page` (or `target`), `values`.
     * @param array|null $record The record of the element (with its details), for values from the record.
     */
    public function filterLink(array $settings, array $context, ?array $record = null): string
    {
        if(SavedFilterLink::problem($settings) !== null){ return ''; }
        $values = $this->filterValues($settings['values'] ?? null, $record);
        if($values === null){ return ''; }
        $pageId = SavedFilterLink::id($settings['page'] ?? $settings['target'] ?? null);
        $pageLink = $context['pageLink'] ?? null;
        $found = is_callable($pageLink) ? $pageLink($pageId) : null;
        if(!is_array($found) || $found[0] === ''){ return ''; }
        $href = SavedFilterLink::href($found[0], $settings, $values);
        if($href === ''){ return ''; }
        return '<a class="h-site-rec-link" href="'.self::attribute($href).'"><span class="h-site-visually-hidden">'
            .self::text($found[1] !== '' ? $found[1] : '#'.$pageId).'</span></a>';
    }

    /**
     * The values of a Saved filter with the values from the record filled in (plan 27j phase B); null when it has values
     * from the record and none of them has a value.
     *
     * @param mixed $values Stored values.
     * @param array|null $record A record with its details.
     */
    public function filterValues($values, ?array $record): ?array
    {
        if(!SavedFilterLink::hasReferences($values)){ return is_array($values) ? $values : array(); }
        $definitions = $this->repository->definitions();
        $resolved = SavedFilterLink::resolve($values, $record, static function(string $code) use ($definitions): int {
            return $definitions->localId('dty', $code);
        });
        foreach(SavedFilterLink::values($values)[0] as $name => $value){
            if(SavedFilterLink::reference($value) !== null && isset($resolved[$name])){ return $resolved; }
        }
        return null;
    }

    /** filterLink for the record of an element by its id (a media element of a record). */
    public function recordFilterLink(array $settings, array $context, int $recordId): string
    {
        $record = $recordId > 0 && SavedFilterLink::hasReferences($settings['values'] ?? null) ? $this->repository->record($recordId) : null;
        return $this->filterLink($settings, $context, $record);
    }

    /**
     * The link of a Record field element (`data-h-link`: `url` or `page:<id>`, plan 27g §6): only for a reference
     * to a record (not website / page / record of the URL). An external link icon follows the value (cosmetics
     * 2026-11-11), the stretched link covers the element. `goto:<id>` (Go to a page, 2026-11-14): a record or the
     * website, no icon.
     */
    public function fieldLink(string $reference, string $link, array $context, string $linkValues = ''): string
    {
        // Saved filter (plan 27j): `filter:<page>:<source>` (`filter:<page>:f<saved filter>`, plan 27l §7.2), the values in
        // data-h-link-values; any reference; values from the record (phase B) from the record of the reference
        if(preg_match('/^filter:(\d+):(f?)(\d+)$/', $link, $filter) === 1){
            $values = $linkValues !== '' ? json_decode($linkValues, true) : null;
            $record = null;
            if(SavedFilterLink::hasReferences($values) && preg_match('/^(website|page|record|\d+)\./', $reference, $prefix) === 1){
                $record = $this->sourceRecord($prefix[1], $context);
            }
            return $this->filterLink(array('page' => intval($filter[1]), ($filter[2] === 'f' ? 'filter' : 'source') => intval($filter[3]),
                'values' => is_array($values) ? $values : null), $context, $record);
        }
        if(preg_match('/^goto:(\d+|home)$/', $link, $goto) === 1){
            // home: the website (the logo of the header set, written before the website has an id)
            $page = $goto[1] === 'home' ? intval($context['site']['rec_ID'] ?? 0) : intval($goto[1]);
            return preg_match('/^(\d+|website)\./', $reference) === 1 ? $this->pageLink($page, $context) : '';
        }
        if(preg_match('/^(\d+)\./', $reference, $source) !== 1){ return ''; }
        if($link === 'url'){
            $settings = array('action' => 'url');
        }elseif(preg_match('/^page:(\d+)$/', $link, $page) === 1){
            $settings = array('action' => 'recordPage', 'recordPage' => intval($page[1]));
        }else{
            return '';
        }
        $id = intval($source[1]);
        $link = $this->recordLinks(array($id), $settings, $context)[$id] ?? '';
        return $link === '' ? '' : '<i class="h-site-rec-link-icon fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>'.$link;
    }

    /** A query with `$NAME$` parameters can not run without a form. */
    private static function hasParameters(array $query): bool
    {
        return preg_match('/\$[A-Za-z][A-Za-z0-9_]*\$/', (string)json_encode($query)) === 1;
    }

    private static function text(string $value): string
    {
        return htmlspecialchars($value, ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function attribute(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
