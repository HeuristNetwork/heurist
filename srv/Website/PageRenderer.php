<?php
/**
* PageRenderer.php - Writes the HTML document of a v4 website page (plan 27a §5)
*
* The document: title and keywords; the website bundle CSS (heurist-ui.css and
* the site styles); one <style> with the base settings and node styles
* (StyleCompiler), the page styles below its section (plan 27f); the custom CSS (99-946) of the website
* (a standalone page: its own; pages of a website have none, plan 27f §9.3), only with isJavaScriptAllowed;
* header, page content and footer with the texts of the current language;
* the instance configuration in <script type="application/json" id="h-site-config">;
* the site runtime (apps/website in heurist-explorer), which mounts the modules
* directly. External files and custom JavaScript only with the CMS code
* exception (isJavaScriptAllowed). No session data is written into the page.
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

use Heurist\Files\FileUrls;
use Heurist\Utilities\LanguageCodes;

/** HTML of a page context (WebsiteService::context). */
final class PageRenderer
{
    /** Bundle of the site runtime below the Heurist base URL. */
    public const BUNDLE = 'hclient/bundles/heurist-website/';

    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

    /**
     * Presentations of a menu (plan 27k §1, MENU_PRESENTATIONS of cmsMenu.js); `menu` = the website menu; `dropdown` =
     * expand opened by a click (review 2026-11-16); `grow` icons that show their name on hover.
     */
    private const MENU_PRESENTATIONS = array('menu', 'row', 'links', 'buttons', 'icons', 'dropdown', 'expand', 'grow');

    /** Widths of the line of the underline style (review 2026-11-16, MENU_LINE_WIDTHS of cmsMenu.js). */
    private const MENU_LINE_WIDTHS = array('1px', '2px', '3px', '4px', '6px');

    /** A colour of a menu setting (MENU_COLOR of cmsMenu.js). */
    private const MENU_COLOR = '/^(?:#[0-9a-f]{3,8}|[a-z]{3,20}|(?:rgb|hsl)a?\([0-9\s.,%deg\/]+\)|var\(--h-color-[a-z-]{1,30}\))$/i';

    /** Styles of the items of a menu (plan 27k §1, MENU_STYLES of HMenu.js). */
    private const MENU_STYLES = array('plain', 'links', 'underline', 'pills', 'buttons', 'outline');

    /** The button of an expanding action menu without its own icon (plan 27k §2, MENU_EXPAND_ICON of HMenu.js). */
    private const MENU_EXPAND_ICON = 'fa-solid fa-share-nodes';

    private array $codes;
    private LanguageCodes $languages;
    /** @var array{database:string,baseUrl:string,javaScriptAllowed:bool,urls:SiteUrls} */
    private array $environment;
    private ?PageContent $content;
    /** @var array<int,bool> Page id => record page (isRecordPage). */
    private array $recordPages = array();

    /**
     * @param array<string,int> $codes WebsiteRepository::codes().
     * @param array $environment database, baseUrl, javaScriptAllowed, urls (SiteUrls).
     * @param PageContent|null $content Field values and widgets (plan 27e); null: the stored HTML as it is.
     */
    public function __construct(array $codes, LanguageCodes $languages, array $environment, ?PageContent $content = null)
    {
        $this->codes = $codes;
        $this->languages = $languages;
        $this->environment = $environment;
        $this->content = $content;
    }

    /** The same renderer with other URLs (plan 27m: a record page of a built site is one folder deeper). */
    public function withUrls(SiteUrls $urls): self
    {
        $renderer = clone $this;
        $renderer->environment['urls'] = $urls;
        return $renderer;
    }

    /** The URLs of the pages. */
    public function urls(): SiteUrls
    {
        return $this->environment['urls'];
    }

    /** The HTML document of a page. */
    public function render(array $context): string
    {
        $site = $context['site'];
        $page = $context['page'];
        $language = $context['language'];
        $translate = $language !== null && $language !== ($context['languages'][0] ?? null);
        $textKey = strtolower((string)$language);
        $siteTexts = $translate ? ($context['siteTexts'][$textKey] ?? array()) : array();
        $pageTexts = $translate ? ($context['pageTexts'][$textKey] ?? array()) : array();
        $baseUrl = $this->environment['baseUrl'];

        $siteConfig = $context['siteConfig'] ?? array('instances' => array(), 'styles' => array());
        $pageConfig = $context['pageConfig'];
        $pageId = intval($page['rec_ID']);
        // a page of a website: the website styles, and the page styles below its section (plan 27f §2.2);
        // the home page and a standalone page have one set (the website record / the page)
        $withSite = $site !== null && !$context['home'];
        $own = $withSite ? $siteConfig : $pageConfig;
        // the own style of the page (plan 27i §9): its section, from the page record (the website record on the home page)
        $pageStyle = self::part($pageConfig, 'page');
        // the own styles of the header and footer (review 2026-11-16): the website record
        $partStyles = $site !== null ? array('header' => self::part($siteConfig, 'header'), 'footer' => self::part($siteConfig, 'footer')) : array();
        $styles = (new StyleCompiler($baseUrl))->compile(self::part($own, 'base'), array(self::part($own, 'nodes')),
            array(self::part($own, 'kinds')), array(self::part($own, 'presets')), '', $withSite ? array() : $pageStyle, $pageId, $partStyles);
        $pageStyles = $withSite ? (new StyleCompiler($baseUrl))->compile(self::part($pageConfig, 'base'),
            array(self::part($pageConfig, 'nodes')), array(self::part($pageConfig, 'kinds')), array(self::part($pageConfig, 'presets')),
            self::pageScope($pageId), $pageStyle, $pageId) : '';

        $content = CmsHtml::translate(WebsiteRepository::value($page, $this->codes['content']), $pageTexts);
        $header = $site !== null ? CmsHtml::translate(WebsiteRepository::value($site, $this->codes['header']), $siteTexts) : '';
        $footer = $site !== null ? CmsHtml::translate(WebsiteRepository::value($site, $this->codes['footer']), $siteTexts) : '';
        // file URLs (stored ./api/… and legacy ?file=) as absolute file endpoints (plan 34), also in the filled
        // instances (galleries, badges, cards)
        $content = $this->fileUrls($this->fill($content, $context));
        $header = $this->fileUrls($this->fill($header, $context));
        $footer = $this->fileUrls($this->fill($footer, $context));
        // plan 27f §3: no header / footer at all, or classes of their position (the hide flags of a page are
        // classes too: the navigation modes keep one header and footer for all pages)
        $layout = $this->layout($context);
        if(($layout['header']['position'] ?? '') === 'none'){ $header = ''; }
        if(($layout['footer']['position'] ?? '') === 'none'){ $footer = ''; }
        $bodyClass = self::bodyClasses($layout);
        // the banner image of the website and own colours of header / footer (plan 27f §13): a block of its own, the
        // preview of the designer replaces h-site-styles with the draft styles and keeps this one
        $layoutCss = self::layoutCss($layout, $site !== null ? $this->fileUrlOf($site, intval($this->codes['banner'] ?? 0), 'asset') : '');

        $title = $this->text($page, $this->codes['name'], $language);
        $siteTitle = $site !== null ? $this->text($site, $this->codes['name'], $language) : '';
        // a record page (plan 27g): the title of the record, its short summary, the canonical URL with the record
        $record = $context['record'] ?? null;
        if($record !== null){ $title = trim(strip_tags((string)($record['rec_Title'] ?? ''))) ?: $title; }
        $documentTitle = $site !== null && !$context['home'] && $siteTitle !== '' ? $title.' – '.$siteTitle : ($title ?: $siteTitle);
        $keywords = trim(strip_tags(WebsiteRepository::value($page, $this->codes['keywords'])));
        // the short summary of the record, else of the page (the website record on the home page; plan 27m §5)
        $description = $this->description($record ?? $page, $language);

        $html = '<!doctype html><html lang="'.self::attr($this->languages->code2($language ?? '') ?? 'en').'" class="h-site'
            .(!empty($context['design']) ? ' h-site-design' : '').'">'
            .'<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            .'<title>'.self::text2html($documentTitle).'</title>'
            .($keywords !== '' ? '<meta name="keywords" content="'.self::attr($keywords).'">' : '')
            .($description !== '' ? '<meta name="description" content="'.self::attr($description).'">' : '')
            .(self::indexable($context) ? '' : '<meta name="robots" content="noindex">')
            .$this->canonicalLink($context)
            .$this->alternateLinks($context)
            .'<link rel="stylesheet" href="'.self::attr($baseUrl.self::BUNDLE.'heurist-website-main.css').'">'
            .'<style id="h-site-styles">'."\n".$styles.'</style>'
            .($pageStyles !== '' ? '<style id="h-page-styles" data-h-page="'.$pageId.'">'."\n".$pageStyles.'</style>' : '')
            .($layoutCss !== '' ? '<style id="h-site-layout">'."\n".$layoutCss.'</style>' : '')
            .$this->customCss($site ?? $page)
            .$this->externalFiles($site ?? $page)
            .'</head><body class="'.self::attr($bodyClass).'">'
            .($header !== '' ? '<header class="h-site-header">'.$header.'</header>' : '')
            // the record of a record page (plan 27g): the navigator keeps a section per page and record
            .'<main class="h-site-main"><section class="h-site-page" data-h-page="'.$pageId.'"'
                .($record !== null ? ' data-h-record="'.intval($record['rec_ID']).'"' : '').'>'.$content.'</section></main>'
            .($footer !== '' ? '<footer class="h-site-footer">'.$footer.'</footer>' : '')
            .'<script type="application/json" id="h-site-config">'.$this->configJson($context).'</script>'
            .'<script type="module" src="'.self::attr($baseUrl.self::BUNDLE.'heurist-website.js').'"></script>'
            .$this->customScript($site ?? $page)
            .'</body></html>';
        return $html;
    }

    /**
     * The page of one instance in an iframe ("mount": "iframe"): the module bundle with
     * its bootstrap (the page of the former module publications).
     */
    public function frame(array $context, string $instanceId): string
    {
        $instance = $this->instances($context)[$instanceId] ?? null;
        if($instance === null || ($instance['kind'] ?? '') !== 'module' || isset($instance['problem'])){
            throw new WebsiteException(404, 'Instance '.$instanceId.' is not a module of this page');
        }
        $type = (string)$instance['type'];
        // no Help, Options and Publish buttons for a visitor (2026-11-28, as cmsModuleSettings.js)
        $settings = is_array($instance['settings'] ?? null) ? $instance['settings'] : array();
        if($type !== 'explorer'){
            $options = is_array($settings['options'] ?? null) ? $settings['options'] : array();
            $options['ui'] = array_merge(is_array($options['ui'] ?? null) ? $options['ui'] : array(),
                array('showHelp' => false, 'showOptions' => false, 'showPublish' => false));
            $settings['options'] = $options;
        }
        $bootstrap = json_encode(array('runtime' => $this->runtime($context), 'settings' => $settings,
            'state' => $instance['state'] ?? null), self::JSON_FLAGS);
        $module = 'heurist-'.$type;
        $assets = $this->environment['baseUrl'].'hclient/bundles/'.$module.'/';
        // the frame of an instance is a part of its page, not a page of its own (plan 27m §5)
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex">'
            .'<meta name="viewport" content="width=device-width,initial-scale=1">'
            .'<title>'.self::text2html($module).'</title>'
            .'<link rel="stylesheet" href="'.self::attr($assets.$module.'-main.css').'">'
            .'<style>html,body,#'.$module.'{width:100%;height:100%;margin:0;padding:0;overflow:hidden}</style>'
            .'</head><body><div id="'.$module.'"></div>'
            .'<script>window.heuristModuleBootstrap='.$bootstrap.';</script>'
            .'<script type="module" src="'.self::attr($assets.$module.'.js').'"></script></body></html>';
    }

    /** Field values, widgets and the menu of one part of the page, written by the server (plan 27e). */
    private function fill(string $html, array $context): string
    {
        $instances = self::instanceList($context['pageConfig']) + self::instanceList($context['siteConfig'] ?? null);
        // links of records to a record page of this website (plan 27g §6)
        $context['recordPageUrl'] = function(int $pageId, int $recordId) use ($context): string {
            $page = $context['pages'][$pageId] ?? null;
            return $page !== null && $this->isRecordPage($page) ? $this->url($context, $pageId, $context['language'], $recordId) : '';
        };
        // Go to a page (2026-11-14): the home page or a menu page of this website, not a record page; [url, title]
        $context['pageLink'] = function(int $pageId) use ($context): ?array {
            if($context['site'] === null){ return null; }
            $siteId = intval($context['site']['rec_ID']);
            $page = $pageId === $siteId ? $context['site'] : ($context['pages'][$pageId] ?? null);
            if($page === null || ($pageId !== $siteId && $this->isRecordPage($page))){ return null; }
            return array($this->url($context, $pageId, $context['language']), $this->text($page, $this->codes['name'], $context['language']));
        };
        $html = $this->linkMedia($html, $context);
        return CmsHtml::fill($html, function(string $reference, string $link = '', string $linkValues = '') use ($context): ?string {
            if($this->content === null){ return null; }
            $value = $this->content->field($reference, $context);
            return $value !== null && $value !== '' && $link !== '' ? $value.$this->content->fieldLink($reference, $link, $context, $linkValues) : $value;
        }, function(string $id) use ($instances, $context): ?array {
            $instance = is_array($instances[$id] ?? null) ? $instances[$id] : array();
            if(($instance['kind'] ?? '') !== 'widget'){ return null; }
            $settings = is_array($instance['settings'] ?? null) ? $instance['settings'] : array();
            if(($instance['type'] ?? '') === 'menu'){ return array('html' => $this->menuHtml($context, $settings)); }
            if(($instance['type'] ?? '') === 'language'){ return $this->languageHtml($context, $settings); }
            if(($instance['type'] ?? '') === 'actionmenu'){ return array('html' => $this->actionMenuHtml($context, $settings)); }
            if(($instance['type'] ?? '') === 'breadcrumbs'){ return array('html' => $this->breadcrumbsHtml($context, $settings)); }
            return $this->content !== null ? $this->content->widget($instance, $context) : null;
        });
    }

    /**
     * The website menu as links (for crawlers and visitors without JS); HMenu activates it. Settings (plan 27f §4):
     * `orientation` horizontal / vertical / auto (follows the header), `style` of the items (plan 27k §1), `showHome` a Home entry first,
     * `selectableParent` (default true) a page with sub pages opens; else its title only opens the sub menu.
     * The languages are a widget of their own (HLangSwitch).
     */
    private function menuHtml(array $context, array $settings = array()): string
    {
        $full = $this->menu($context, $context['menu']);
        // the section of the current page only (plan 27k §6, scope section)
        $tree = ($settings['scope'] ?? '') === 'section' ? self::sectionTree($full) : self::withoutRecordPages($full);
        if(!empty($settings['showHome']) && $context['site'] !== null){
            array_unshift($tree, $this->homeItem($context));
        }
        $selectable = ($settings['selectableParent'] ?? true) !== false;
        // a div in the <nav> host (review 2026-11-15: one nav; the host is the navigation, data-h-label its name)
        // h-site-menu-main: the website menu, not an action menu (the shrunk header keeps it, plan 27k §4)
        return '<div class="'.self::attr(self::menuClass($settings).' h-site-menu-main').'"'.self::menuStyleAttr($settings).' data-h-label="Site menu">'
            // the collapsed menu: the "3 bars" icon (2026-11-14)
            .'<button type="button" class="h-site-menu-toggle" aria-expanded="false" title="Menu" aria-label="Menu">'
            .'<i class="fa-solid fa-bars" aria-hidden="true"></i></button>'
            .self::menuList($tree, 'h-site-menu-list', $selectable).'</div>';
    }

    /**
     * The path of the current page in a menu tree (plan 27k §6): its parents and the page itself; empty when the page is
     * not in the tree (the home page, a standalone page). menuPath of cmsMenu.js.
     */
    public static function menuPath(array $tree): array
    {
        foreach($tree as $item){
            if(!empty($item['current'])){ return array($item); }
            $path = self::menuPath(is_array($item['children'] ?? null) ? $item['children'] : array());
            if(!empty($path)){
                array_unshift($path, $item);
                return $path;
            }
        }
        return array();
    }

    /**
     * The section menu (plan 27k §6, menu setting `scope: section`; sectionTree of cmsMenu.js): the current page and its
     * sub pages, or, for a page without sub pages, its parent and the sub pages of the parent; the first entry has no
     * sub entries. The home page, a page of the first level without sub pages and a page not in the menu (review
     * 2026-11-16): the pages of the first level without their sub pages. Record pages are left out.
     */
    public static function sectionTree(array $tree): array
    {
        $path = self::menuPath($tree);
        $last = end($path);
        $children = $last !== false && empty($last['record'])
            ? self::withoutRecordPages(is_array($last['children'] ?? null) ? $last['children'] : array()) : array();
        $root = !empty($children) ? $last : ($path[count($path) - 2] ?? null);
        if($root === null){
            return array_map(function(array $item): array {
                $item['children'] = array();
                return $item;
            }, self::withoutRecordPages($tree));
        }
        $items = self::withoutRecordPages(is_array($root['children'] ?? null) ? $root['children'] : array());
        $root['children'] = array();
        return array_merge(array($root), $items);
    }

    /**
     * Breadcrumbs (plan 27k §6): Home, the parents of the page and the page in the menu tree; on a record page the record
     * instead of the record page. `mode` history: the site runtime shows the record pages visited before (the path is the
     * start, and stays without JS).
     */
    private function breadcrumbsHtml(array $context, array $settings): string
    {
        $items = array();
        if($context['site'] !== null){ $items[] = $this->homeItem($context); }
        if(empty($context['home'])){
            $path = self::menuPath($this->menu($context, $context['menu']));
            $record = $context['record'] ?? null;
            if($record !== null && !empty($path)){
                // the record instead of its record page
                array_pop($path);
                $path[] = array('title' => trim(strip_tags((string)($record['rec_Title'] ?? ''))), 'url' => $this->selfUrl($context, $context['language']));
            }
            $items = array_merge($items, $path);
        }
        $html = '';
        $last = count($items) - 1;
        foreach($items as $index => $item){
            $title = self::text2html((string)($item['title'] ?? ''));
            // the home page: class is-home (the site runtime writes Home in the language of the page, review 2026-11-16)
            $home = !empty($item['home']) ? ' class="is-home"' : '';
            $html .= $index === $last ? '<li'.$home.' aria-current="page"><span>'.$title.'</span></li>'
                : '<li'.$home.'><a href="'.self::attr((string)($item['url'] ?? '#')).'">'.$title.'</a></li>';
        }
        $mode = ($settings['mode'] ?? '') === 'history' ? ' data-h-mode="history"' : '';
        return '<ol class="h-site-breadcrumbs"'.$mode.'>'.$html.'</ol>';
    }

    /**
     * The home page as a menu item: its caption is Home (review 2026-11-16; HMenu writes it in the language of the page),
     * the name of the website its rollover.
     */
    private function homeItem(array $context): array
    {
        $siteId = intval($context['site']['rec_ID']);
        return array('id' => $siteId, 'title' => 'Home', 'home' => true,
            'description' => $this->text($context['site'], $this->codes['name'], $context['language']),
            'url' => $this->url($context, $siteId, $context['language']), 'current' => !empty($context['home']),
            'icon' => '', 'format' => 'name', 'children' => array());
    }

    /**
     * The language switch (HLangSwitch, plan 27f §5): links to this page in the languages of the website, the
     * current one marked; HLangSwitch shows a select instead (`appearance` select, or auto when narrow). Empty for
     * a website with one language.
     */
    private function languageHtml(array $context, array $settings): array
    {
        if(count($context['languages']) < 2){ return array('html' => '', 'class' => 'h-site-lang-single'); }
        $appearance = in_array($settings['appearance'] ?? '', array('select', 'list'), true) ? $settings['appearance'] : 'auto';
        $current = strtolower((string)$context['language']);
        $links = '';
        foreach($context['languages'] as $code){
            $lower = strtolower($code);
            $links .= '<li><a href="'.self::attr($this->selfUrl($context, $code)).'" hreflang="'.self::attr($lower).'"'
                .($lower === $current ? ' class="is-current" aria-current="true"' : '').'>'
                .self::text2html(strtoupper($this->languages->code2($code) ?? $lower)).'</a></li>';
        }
        return array('html' => '<div class="h-site-lang h-site-lang-'.$appearance.'"><ul class="h-site-lang-list" aria-label="Language">'
            .$links.'</ul></div>');
    }

    /**
     * An action menu (plan 27f §6): items of its settings as links (a page of this website, an external URL) or
     * actions done in the page (Add record: through the Explorer of the page). `presentation` row, icons, dropdown
     * (`label` on its button) or expand (`icon` and `label` of its button), `style` and `orientation` (menuLook).
     */
    private function actionMenuHtml(array $context, array $settings): string
    {
        $items = array();
        $language = strtolower((string)($context['language'] ?? ''));
        $current = intval($context['page']['rec_ID']);
        foreach(is_array($settings['items'] ?? null) ? $settings['items'] : array() as $item){
            if(!is_array($item)){ continue; }
            $labels = is_array($item['labels'] ?? null) ? $item['labels'] : array();
            $entry = array('title' => (string)($labels[$language] ?? $item['label'] ?? ''), 'url' => '#', 'current' => false,
                'fa' => self::faClass((string)($item['icon'] ?? '')), 'format' => !empty($item['iconOnly']) ? 'icon' : 'name',
                'newTab' => !empty($item['newTab']), 'children' => array());
            $action = (string)($item['action'] ?? 'url');
            $target = $item['target'] ?? '';
            if($action === 'page'){
                $pageId = intval($target);
                $siteId = $context['site'] !== null ? intval($context['site']['rec_ID']) : 0;
                if($pageId < 1 || ($pageId !== $siteId && !isset($context['pages'][$pageId]))){ continue; }
                $entry['url'] = $this->url($context, $pageId, $context['language']);
                $entry['current'] = $pageId === $current || ($pageId === $siteId && !empty($context['home']));
            }elseif($action === 'url'){
                $url = trim((string)$target);
                if(!preg_match('#^(https?://|mailto:|tel:|/|\./|\.\./|\#)#i', $url)){ continue; }
                $entry['url'] = $url;
            }elseif($action === 'recordPage'){
                // a record on a record page of this website (plan 27g): target = the page, `record` = the record
                $pageId = intval($target);
                $recordId = intval($item['record'] ?? 0);
                if($context['site'] === null || $recordId < 1 || !isset($context['pages'][$pageId])
                    || !$this->isRecordPage($context['pages'][$pageId])){ continue; }
                $entry['url'] = $this->url($context, $pageId, $context['language'], $recordId);
                $entry['current'] = $pageId === $current && intval($context['record']['rec_ID'] ?? 0) === $recordId;
            }elseif($action === 'savedFilter' || $action === 'search'){
                // Saved filter (plan 27j): target = the page, `source` = the query source (or `filter` = a saved filter, plan
                // 27l §7.2), `values`; a search box (plan 27k §6): the same link as a form, the typed text is the value `param`
                $pageId = intval($target);
                $siteId = $context['site'] !== null ? intval($context['site']['rec_ID']) : 0;
                $param = (string)($item['param'] ?? '');
                if(SavedFilterLink::problem($item) !== null || ($pageId !== $siteId && (!isset($context['pages'][$pageId])
                    || $this->isRecordPage($context['pages'][$pageId])))){ continue; }
                if($action === 'search' && preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $param) !== 1){ continue; }
                // values from the record (plan 27j phase B): the record of a record page
                $values = $this->content !== null ? $this->content->filterValues($item['values'] ?? null, $context['record'] ?? null)
                    : (SavedFilterLink::hasReferences($item['values'] ?? null) ? null : ($item['values'] ?? null));
                if($values === null){ continue; }
                // the typed text replaces a stored value of the same name
                if($action === 'search' && is_array($values)){ unset($values[$param]); }
                $entry['url'] = SavedFilterLink::href($this->url($context, $pageId, $context['language']), $item, $values);
                if($entry['url'] === ''){ continue; }
                if($action === 'search'){
                    $entry['search'] = array('param' => $param, 'placeholder' => (string)($labels[$language] ?? $item['label'] ?? ''));
                }
            }elseif($action === 'back'){
                // the page before (history back in the runtime); without history and JS: the home page
                $entry['url'] = $context['site'] !== null ? $this->url($context, intval($context['site']['rec_ID']), $context['language']) : '#';
                $entry['action'] = 'back';
            }elseif($action === 'addRecord'){
                $entry['action'] = 'addRecord';
                $entry['target'] = (string)$target;
            }elseif($action === 'toggle'){
                // Show / hide an element of the page, header or footer (plan 27n §10): target = its node id
                if(preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/', (string)$target) !== 1){ continue; }
                $entry['action'] = 'toggle';
                $entry['target'] = (string)$target;
            }else{
                continue;
            }
            $items[] = $entry;
        }
        $label = trim((string)($settings['labels'][$language] ?? $settings['label'] ?? ''));
        $look = self::menuLook($settings);
        $toggle = '';
        if($look['presentation'] === 'expand'){
            // the items behind a button (plan 27k §2, the former drop-down: review 2026-11-16): its icon, its name shown
            // (buttonText) or as the rollover; without both the default icon
            $text = $label !== '' ? $label : ($look['buttonText'] ? 'Menu' : 'Actions');
            $icon = self::faClass((string)($settings['icon'] ?? ''));
            $glyph = $icon !== '' || !$look['buttonText'] ? '<i class="'.self::attr($icon !== '' ? $icon : self::MENU_EXPAND_ICON).'" aria-hidden="true"></i>' : '';
            $toggle = '<button type="button" class="h-site-menu-toggle" aria-expanded="false" title="'.self::attr($text).'" aria-label="'.self::attr($text).'">'
                .$glyph.($look['buttonText'] ? '<span class="h-site-menu-toggle-text">'.self::text2html($text).'</span>' : '').'</button>';
        }
        return '<div class="'.self::attr(self::menuClass($settings)).'"'.self::menuStyleAttr($settings)
            .' data-h-label="'.self::attr($label !== '' ? $label : 'Actions').'">'
            .$toggle.self::menuList($items, 'h-site-menu-list').'</div>';
    }

    /**
     * Font Awesome classes of an icon (letters, digits, dashes and spaces only), or ''; fa-solid when no style is given
     * (review 2026-11-16, faIcon of cmsMenu.js).
     */
    public static function faClass(string $icon): string
    {
        $icon = (string)preg_replace('/\s+/', ' ', trim($icon));
        if(preg_match('/^[a-z0-9 -]{1,80}$/', $icon) !== 1 || strpos($icon, 'fa-') === false){ return ''; }
        $styled = preg_match('/(?:^|\s)(?:fa|fas|far|fab|fal|fat|fad|fa-(?:solid|regular|brands|light|thin|duotone|sharp|sharp-solid|sharp-regular))(?=\s|$)/', $icon) === 1;
        return $styled ? $icon : 'fa-solid '.$icon;
    }

    /**
     * Presentation, style and orientation of a menu (plan 27f §6, 27k §1; menuLook of cmsMenu.js): presentation `menu`
     * (the website menu), row, icons, expand or grow; a stored `links` / `buttons` presentation is a row with that
     * style, a stored `dropdown` expand opened by a click, a column, the name on the button (review 2026-11-16); style
     * plain, links, underline, pills, buttons or outline; orientation horizontal, vertical or auto; `open` hover | click
     * and `buttonText` of expand.
     *
     * @return array{presentation: string, style: string, orientation: string, open: string, buttonText: bool}
     */
    public static function menuLook(array $settings): array
    {
        $presentation = (string)($settings['presentation'] ?? 'menu');
        if(!in_array($presentation, self::MENU_PRESENTATIONS, true)){ $presentation = 'menu'; }
        $style = (string)($settings['style'] ?? '');
        $styled = in_array($style, self::MENU_STYLES, true);
        $orientation = (string)($settings['orientation'] ?? '');
        $orientation = in_array($orientation, array('vertical', 'auto'), true) ? $orientation : 'horizontal';
        $openGiven = in_array($settings['open'] ?? null, array('hover', 'click'), true);
        $open = $openGiven ? $settings['open'] : 'hover';
        $buttonText = ($settings['buttonText'] ?? null) === true;
        if($presentation === 'links' || $presentation === 'buttons'){
            if(!$styled){ $style = $presentation; $styled = true; }
            $presentation = 'row';
        }elseif($presentation === 'dropdown'){
            $presentation = 'expand';
            if(!$openGiven){ $open = 'click'; }
            if(empty($settings['orientation'])){ $orientation = 'vertical'; }
            if(($settings['buttonText'] ?? null) !== false){ $buttonText = true; }
        }
        return array('presentation' => $presentation, 'style' => $styled ? $style : 'plain', 'orientation' => $orientation,
            'open' => $open, 'buttonText' => $buttonText);
    }

    /**
     * The style attribute of a menu (menuStyle of cmsMenu.js, review 2026-11-16): variables of the width and colour of
     * the underline (`lineWidth`, `lineColor`) and of the colours of the full-screen menu (`overlayBg`, `overlayText`);
     * values that are not allowed are left out. '' without any.
     */
    public static function menuStyleAttr(array $settings): string
    {
        $colour = function($value): string {
            return is_string($value) && preg_match(self::MENU_COLOR, trim($value)) === 1 ? trim($value) : '';
        };
        $values = array(
            '--h-site-menu-line-width' => in_array($settings['lineWidth'] ?? null, self::MENU_LINE_WIDTHS, true) ? $settings['lineWidth'] : '',
            '--h-site-menu-line-color' => $colour($settings['lineColor'] ?? null),
            '--h-site-menu-overlay-bg' => $colour($settings['overlayBg'] ?? null),
            '--h-site-menu-overlay-text' => $colour($settings['overlayText'] ?? null)
        );
        $style = '';
        foreach($values as $name => $value){
            if($value !== ''){ $style .= $name.':'.$value.';'; }
        }
        return $style !== '' ? ' style="'.self::attr($style).'"' : '';
    }

    /**
     * Classes of a menu: orientation, presentation, item style (none for a drop-down); the website menu (plan 27k §5):
     * `collapse` fullscreen with its `animation` (right, fade; down = no class) and `alwaysCollapsed`. menuClass of
     * cmsMenu.js.
     */
    public static function menuClass(array $settings): string
    {
        $look = self::menuLook($settings);
        $classes = array('icons' => 'h-site-menu-icons', 'expand' => 'h-site-menu-expanding', 'grow' => 'h-site-menu-grow');
        $site = $look['presentation'] === 'menu';
        $fullscreen = $site && ($settings['collapse'] ?? '') === 'fullscreen';
        $animation = (string)($settings['animation'] ?? '');
        return 'h-site-menu'.($look['orientation'] !== 'horizontal' ? ' h-site-menu-'.$look['orientation'] : '')
            .(isset($classes[$look['presentation']]) ? ' '.$classes[$look['presentation']] : '')
            .($look['style'] !== 'plain' ? ' h-site-menu-style-'.$look['style'] : '')
            .($look['presentation'] === 'expand' && $look['open'] === 'click' ? ' h-site-menu-open-click' : '')
            .($fullscreen ? ' h-site-menu-fullscreen' : '')
            .($fullscreen && in_array($animation, array('right', 'fade'), true) ? ' h-site-menu-anim-'.$animation : '')
            .($site && ($settings['alwaysCollapsed'] ?? false) === true ? ' h-site-menu-always-collapsed' : '')
            // colours of the items (plan 27n §7): inverted | own
            .(in_array($settings['colors'] ?? null, CmsValidator::ITEM_COLORS, true) ? ' h-site-colors-'.$settings['colors'] : '');
    }

    /**
     * A list of menu items with all their sub pages (the HTML of HMenu). An item: title, url, current, children,
     * icon (URL or ''), format name / icon / both, hidden (in the main menu: class is-menu-hidden).
     */
    public static function menuList(array $items, string $class, bool $selectableParent = true): string
    {
        $html = '';
        foreach($items as $item){
            $children = is_array($item['children'] ?? null) ? $item['children'] : array();
            $classes = 'h-site-menu-item'.(!empty($item['current']) ? ' is-current' : '').(!empty($children) ? ' has-children' : '')
                .(!empty($item['hidden']) ? ' is-menu-hidden' : '').(!empty($item['home']) ? ' is-home' : '');
            if(self::hasCurrent($children)){ $classes .= ' is-current-parent'; }
            if(is_array($item['search'] ?? null)){
                // a search box of an action menu (plan 27k §6)
                $html .= '<li class="h-site-menu-item h-site-menu-search">'.self::searchForm($item).'</li>';
                continue;
            }
            $label = self::menuLabel($item);
            $entry = !empty($children) && !$selectableParent
                ? '<span class="h-site-menu-label" tabindex="0">'.$label.'</span>'
                : '<a href="'.self::attr((string)$item['url']).'"'.(!empty($item['current']) ? ' aria-current="page"' : '')
                    .self::menuRollover($item)
                    .(!empty($item['newTab']) ? ' target="_blank" rel="noopener"' : '')
                    .(!empty($item['action']) ? ' data-h-action="'.self::attr((string)$item['action']).'" data-h-target="'
                        .self::attr((string)($item['target'] ?? '')).'"' : '')
                    .'>'.$label.'</a>';
            $html .= '<li class="'.$classes.'">'.$entry
                .(!empty($children) ? self::menuList($children, 'h-site-menu-sub', $selectableParent) : '').'</li>';
        }
        return '<ul class="'.$class.'">'.$html.'</ul>';
    }

    /**
     * The search box of an action menu item (plan 27k §6): a GET form to the URL of the Saved filter link (`url`: the
     * target page with `source` / `filter` and the stored values as hidden inputs) and a text input named `v.<param>`; the same
     * query as the link of a Saved filter (plan 27j), so the target page reads it the same way. Works without JS.
     */
    public static function searchForm(array $item): string
    {
        $url = (string)($item['url'] ?? '');
        $parts = explode('#', $url, 2);
        [$path, $query] = array_pad(explode('?', $parts[0], 2), 2, '');
        $hidden = '';
        foreach($query !== '' ? explode('&', $query) : array() as $pair){
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $hidden .= '<input type="hidden" name="'.self::attr(rawurldecode($name)).'" value="'.self::attr(rawurldecode($value)).'">';
        }
        $placeholder = trim((string)($item['search']['placeholder'] ?? '')) ?: 'Search';
        $fa = (string)($item['fa'] ?? '');
        return '<form class="h-site-search" method="get" action="'.self::attr($path).'" role="search">'.$hidden
            .'<input type="search" class="h-site-search-input" name="'.self::attr('v.'.(string)$item['search']['param']).'"'
            .' placeholder="'.self::attr($placeholder).'" aria-label="'.self::attr($placeholder).'" maxlength="'.SavedFilterLink::LIMITS['length'].'">'
            .'<button type="submit" class="h-site-search-button" title="'.self::attr($placeholder).'" aria-label="'.self::attr($placeholder).'">'
            .'<i class="'.self::attr($fa !== '' ? $fa : 'fa-solid fa-magnifying-glass').'" aria-hidden="true"></i></button></form>';
    }

    /**
     * The rollover of a menu entry (review 2026-11-14): the description of the page in every mode, else the title of
     * an entry that shows its icon only.
     */
    private static function menuRollover(array $item): string
    {
        $text = trim((string)($item['description'] ?? ''));
        if($text === '' && ($item['format'] ?? 'name') === 'icon'){ $text = (string)$item['title']; }
        return $text !== '' ? ' title="'.self::attr($text).'"' : '';
    }

    /** Icon and / or title of a menu entry. */
    private static function menuLabel(array $item): string
    {
        $format = (string)($item['format'] ?? 'name');
        $icon = (string)($item['icon'] ?? '');
        $fa = (string)($item['fa'] ?? '');
        $hasIcon = $fa !== '' || $icon !== '';
        $text = '<span class="h-site-menu-text'.($format === 'icon' && $hasIcon ? ' h-site-visually-hidden' : '').'">'
            .self::text2html((string)$item['title']).'</span>';
        if($fa !== ''){ return '<i class="h-site-menu-fa '.self::attr($fa).'" aria-hidden="true"></i>'.$text; }
        return ($format !== 'name' && $icon !== '' ? '<img class="h-site-menu-icon" src="'.self::attr($icon).'" alt="">' : '').$text;
    }

    private static function hasCurrent(array $items): bool
    {
        foreach($items as $item){
            if(!empty($item['current']) || self::hasCurrent(is_array($item['children'] ?? null) ? $item['children'] : array())){ return true; }
        }
        return false;
    }

    /** The JSON block read by the site runtime. */
    private function configJson(array $context): string
    {
        $site = $context['site'];
        $page = $context['page'];
        return (string)json_encode(array(
            'schema' => CmsValidator::SCHEMA,
            'runtime' => $this->runtime($context),
            'site' => array(
                'id' => $site !== null ? intval($site['rec_ID']) : null,
                'pageId' => intval($page['rec_ID']),
                'home' => $context['home'],
                // a record page and its record (plan 27g)
                'recordPage' => !empty($context['recordPage']),
                'record' => !empty($context['record']) ? intval($context['record']['rec_ID']) : null,
                // the trail of the breadcrumbs in mode history (plan 27k §6)
                'recordTitle' => !empty($context['record']) ? trim(strip_tags((string)($context['record']['rec_Title'] ?? ''))) : null,
                'title' => $site !== null ? $this->text($site, $this->codes['name'], $context['language']) : '',
                'language' => $context['language'] !== null ? strtolower($context['language']) : null,
                'languages' => array_map(function(string $code) use ($context){
                    return array('code' => strtolower($code), 'url' => $this->selfUrl($context, $code));
                }, $context['languages']),
                // the page has the menu as HTML; the designer's draft replaces it and needs the tree
                'menu' => !empty($context['design']) ? self::withoutRecordPages($this->menu($context, $context['menu'])) : array(),
                'homeItem' => $site !== null && !empty($context['design']) ? $this->homeItem($context) : null,
                'layout' => $this->layout($context),
                // pages of the website in menu order, for the navigation modes swap / scroll (plan 27f §2)
                'pages' => $this->pageList($context)
            ),
            'instances' => $this->instances($context)
        ), self::JSON_FLAGS);
    }

    /** Runtime values given to every module (the bootstrap `runtime`). */
    private function runtime(array $context): array
    {
        $baseUrl = $this->environment['baseUrl'];
        $site = $context['site'];
        $requested = $context['requestedLanguage'] ?? null;
        return array(
            'database' => $this->environment['database'],
            'baseUrl' => $baseUrl,
            'apiBaseUrl' => $baseUrl.'api',
            'runtimeMode' => 'published',
            // ?lang= wins over the module's own language setting (plan 29, 2026-10-28)
            'language' => strtolower((string)($requested ?? $context['language'] ?? 'eng')),
            'languageRequested' => $requested !== null,
            // preview of the CMS designer (plan 27c §6): the runtime gives the design hooks
            'design' => !empty($context['design']),
            'site' => $site !== null ? intval($site['rec_ID']) : 0,
            'page' => intval($context['page']['rec_ID']),
            'moduleBaseUrl' => $baseUrl.'hclient/bundles/',
            'frameUrl' => $this->environment['urls']->frame($site !== null ? intval($site['rec_ID']) : intval($context['page']['rec_ID']),
                $site !== null && !$context['home'] ? intval($context['page']['rec_ID']) : 0)
        );
    }

    /**
     * Instances of the page: website instances (header, footer, home) and the page's.
     * An instance that can not be mounted gets `problem` (shown in its host).
     */
    private function instances(array $context): array
    {
        $instances = $context['site'] !== null ? self::instanceList($context['siteConfig']) : array();
        $instances = self::instanceList($context['pageConfig']) + $instances;
        $result = array();
        foreach($instances as $id => $instance){
            $instance = is_array($instance) ? $instance : array();
            $entry = array(
                'kind' => (string)($instance['kind'] ?? ''),
                'type' => (string)($instance['type'] ?? ''),
                'mount' => ($instance['mount'] ?? 'direct') === 'iframe' ? 'iframe' : 'direct',
                'settings' => self::publicSettings($instance, !empty($context['design'])),
                'state' => $instance['state'] ?? null
            );
            // records and selection of a module (plan 27l §12; `sync` of round 1 read by the client), its own records
            if(($instance['kind'] ?? '') === 'module' && CmsValidator::recordsValid($instance)){
                foreach(array('records', 'selection') as $key){
                    if(isset($instance[$key])){ $entry[$key] = $instance[$key]; }
                }
                if(in_array($instance['sync'] ?? null, array('selection', 'none'), true)){ $entry['sync'] = $instance['sync']; }
                $source = CmsValidator::instanceDataSource($instance['dataSource'] ?? null, $entry['type']);
                if($source !== null){ $entry['dataSource'] = $source; }
            }
            $problem = CmsValidator::instanceProblem($instance);
            if($problem !== null){ $entry['problem'] = $problem[1]; }
            $result[(string)$id] = $entry;
        }
        return $result;
    }

    /** Settings given to the page: a widget written by the server needs only the options of its start. */
    private static function publicSettings(array $instance, bool $design): array
    {
        $settings = is_array($instance['settings'] ?? null) ? $instance['settings'] : array();
        if($design || !in_array($instance['type'] ?? '', array('report', 'cards', 'gallery', 'badges', 'actionmenu'), true)){ return $settings; }
        return array_intersect_key($settings, array('presentation' => true, 'action' => true, 'slider' => true, 'tabs' => true));
    }

    /** Layout settings of the website (a standalone page: its own) and the hide flags of the page (plan 27f). */
    private function layout(array $context): array
    {
        $own = $context['site'] !== null ? ($context['siteConfig'] ?? array()) : $context['pageConfig'];
        $layout = is_array($own['layout'] ?? null) ? $own['layout'] : array();
        $layout = array_intersect_key($layout, array('navigation' => true, 'cache' => true, 'header' => true, 'footer' => true,
            'backToTop' => true));
        $page = is_array($context['pageConfig']['layout'] ?? null) ? $context['pageConfig']['layout'] : array();
        foreach(array('hideHeader', 'hideFooter') as $flag){
            if(($page[$flag] ?? false) === true){ $layout[$flag] = true; }
        }
        return $layout;
    }

    /**
     * The home page and the pages of the menu, depth first, as {id, url, title}; empty for the navigation mode
     * reload, the designer and a standalone page.
     */
    private function pageList(array $context): array
    {
        $navigation = $this->layout($context)['navigation'] ?? 'reload';
        if($context['site'] === null || !empty($context['design']) || !in_array($navigation, array('swap', 'scroll'), true)){
            return array();
        }
        $siteId = intval($context['site']['rec_ID']);
        $list = array(array('id' => $siteId, 'url' => $this->url($context, $siteId, $context['language']),
            'title' => $this->text($context['site'], $this->codes['name'], $context['language'])));
        $seen = array($siteId => true);
        $walk = function(array $items) use (&$walk, &$list, &$seen, $context): void {
            foreach($items as $item){
                $id = intval($item['id']);
                if(!isset($seen[$id])){
                    $seen[$id] = true;
                    // hidden in the main menu, record page (plan 27g): the navigator shows them alone in scroll mode
                    $list[] = array('id' => $id, 'url' => $item['url'], 'title' => $item['title'])
                        + (!empty($item['hidden']) ? array('hidden' => true) : array())
                        + (!empty($item['record']) ? array('record' => true) : array());
                }
                $walk($item['children']);
            }
        };
        $walk($this->menu($context, $context['menu']));
        return $list;
    }

    /** Classes of the body: header and footer position and orientation, hide flags of the page (plan 27f §3). */
    public static function bodyClasses(array $layout): string
    {
        $classes = array('h-site-body');
        $header = is_array($layout['header'] ?? null) ? $layout['header'] : array();
        $footer = is_array($layout['footer'] ?? null) ? $layout['footer'] : array();
        // no position = fixed (the default since 2026-11-09); slide = an expand / collapse button (§13)
        $position = (string)($header['position'] ?? CmsValidator::LAYOUT['header']['position'][0]);
        if(in_array($position, array('fixed', 'slide'), true)){ $classes[] = 'h-site-header-'.$position; }
        if(($header['orientation'] ?? '') === 'vertical'){ $classes[] = 'h-site-header-vertical'; }
        // shrink on scroll (plan 27k §4): a fixed horizontal header only; the runtime adds h-site-header-shrunk
        if($position === 'fixed' && ($header['orientation'] ?? '') !== 'vertical' && ($header['onScroll'] ?? '') === 'shrink'){
            $classes[] = 'h-site-header-shrink';
        }
        if((($footer['position'] ?? '') === 'fixed')){ $classes[] = 'h-site-footer-fixed'; }
        foreach(array('header' => $header, 'footer' => $footer) as $part => $settings){
            $theme = (string)($settings['theme'] ?? 'default');
            if($theme !== 'default' && in_array($theme, CmsValidator::LAYOUT[$part]['theme'], true)){ $classes[] = 'h-site-'.$part.'-theme-'.$theme; }
        }
        // the Back to top button (plan 27k §6): the site runtime adds it
        if(($layout['backToTop'] ?? false) === true){ $classes[] = 'h-site-back-to-top'; }
        if(!empty($layout['hideHeader'])){ $classes[] = 'h-site-hide-header'; }
        if(!empty($layout['hideFooter'])){ $classes[] = 'h-site-hide-footer'; }
        return implode(' ', $classes);
    }

    /**
     * CSS of the layout (plan 27f §13): the banner image as the variable --h-site-banner (the background of the header
     * default set) and the own colours of the header and footer (theme `own`).
     */
    public static function layoutCss(array $layout, string $bannerUrl): string
    {
        $css = '';
        if($bannerUrl !== ''){ $css .= 'html.h-site{--h-site-banner:url("'.addcslashes($bannerUrl, '"\\').'");}'."\n"; }
        foreach(array('header', 'footer') as $part){
            $settings = is_array($layout[$part] ?? null) ? $layout[$part] : array();
            if(($settings['theme'] ?? '') !== 'own' || !CmsValidator::isLayoutColors($settings['colors'] ?? null)){ continue; }
            $rules = '';
            if(!empty($settings['colors']['bg'])){ $rules .= '--h-color-bg:'.trim($settings['colors']['bg']).';'; }
            if(!empty($settings['colors']['text'])){
                // links, headings and the menu of the part take the text colour too
                $text = trim($settings['colors']['text']);
                $rules .= '--h-color-text:'.$text.';--h-color-link:'.$text.';--h-site-heading-color:'.$text.';';
            }
            if($rules !== ''){ $css .= '.h-site-'.$part.'{'.$rules."}\n"; }
        }
        // sizes (review 2026-11-10): the width of a vertical header (the column of the body grid on wider screens), the
        // height of a horizontal header (not when collapsed or shrunk, plan 27k §4) and of the footer: a minimum, the
        // content in the middle
        $header = is_array($layout['header'] ?? null) ? $layout['header'] : array();
        $footer = is_array($layout['footer'] ?? null) ? $layout['footer'] : array();
        $middle = 'display:flex;flex-direction:column;justify-content:center;';
        if(($header['orientation'] ?? '') === 'vertical'){
            if(CmsValidator::isLayoutSize($header['width'] ?? null)){ $css .= 'html.h-site{--h-site-header-width:'.trim($header['width']).";}\n"; }
        }elseif(CmsValidator::isLayoutSize($header['height'] ?? null)){
            $css .= 'body:not(.h-site-header-collapsed,.h-site-header-shrunk)>.h-site-header{min-height:'.trim($header['height']).';'.$middle."}\n";
        }
        if(CmsValidator::isLayoutSize($footer['height'] ?? null)){
            $css .= '.h-site-footer{min-height:'.trim($footer['height']).';'.$middle."}\n";
        }
        return $css;
    }

    /** File URLs of HTML (stored `./api/…`, legacy `?file=`) as the absolute file endpoints (plan 34). */
    private function fileUrls(string $html): string
    {
        return FileUrls::resolveHtml($html, (string)($this->environment['database'] ?? ''), (string)$this->environment['baseUrl']);
    }

    /** URL of the file in a file field of a record (`$kind`: web | asset, PageContent::fileUrl), or ''. */
    private function fileUrlOf(array $record, int $fieldId, string $kind = 'web'): string
    {
        $fileId = $fieldId > 0 ? intval(WebsiteRepository::value($record, $fieldId)) : 0;
        return $fileId > 0 && $this->content !== null ? $this->content->fileUrl($fileId, $kind) : '';
    }

    /** Scope of the page styles: its section (plan 27f §2.2). */
    public static function pageScope(int $pageId): string
    {
        return '[data-h-page="'.$pageId.'"]';
    }

    /** The menu tree with titles and URLs in the current language. */
    private function menu(array $context, array $tree): array
    {
        $result = array();
        $current = intval($context['page']['rec_ID']);
        foreach($tree as $item){
            $page = $context['pages'][$item['id']] ?? null;
            if($page === null){ continue; }
            $result[] = array(
                'id' => $item['id'],
                'title' => $this->text($page, $this->codes['name'], $context['language']),
                'url' => $this->url($context, intval($item['id']), $context['language']),
                'current' => intval($item['id']) === $current,
                'icon' => $this->menuIcon($page),
                'format' => $this->menuFormat($page),
                // the rollover of the entry (DT_SHORT_SUMMARY, review 2026-11-14)
                'description' => $this->description($page, $context['language']),
                'hidden' => $this->menuHidden($page),
                'record' => $this->isRecordPage($page),
                'children' => $this->menu($context, $item['children'])
            );
        }
        return $result;
    }

    /** URL of the icon of a page's menu entry (DT_THUMBNAIL), or ''. */
    private function menuIcon(array $page): string
    {
        $fileId = intval(WebsiteRepository::value($page, intval($this->codes['thumbnail'] ?? 0)));
        return $fileId > 0 && $this->content !== null ? $this->content->fileUrl($fileId) : '';
    }

    /**
     * Whether the menu entry of a page is hidden in the main menu (DT_CMS_MENU_FORMAT = TRM_HIDDEN_ITEM, review
     * 2026-11-11): the entry is written (class is-menu-hidden) and hidden by CSS in the menu of the header only; the
     * page stays in other menus and in the page lists of the designer.
     */
    private function menuHidden(array $page): bool
    {
        $hidden = intval($this->codes['menuHidden'] ?? 0);
        return $hidden > 0 && intval(WebsiteRepository::value($page, intval($this->codes['menuFormat'] ?? 0))) === $hidden;
    }

    /** What the menu entry of a page shows (DT_CMS_MENU_FORMAT): name (default), icon or both. */
    private function menuFormat(array $page): string
    {
        $term = intval(WebsiteRepository::value($page, intval($this->codes['menuFormat'] ?? 0)));
        if($term > 0 && $term === intval($this->codes['menuIconOnly'] ?? 0)){ return 'icon'; }
        if($term > 0 && $term === intval($this->codes['menuNameAndIcon'] ?? 0)){ return 'both'; }
        return 'name';
    }

    /** URL of a page of this website (or the standalone page) in a language. */
    private function url(array $context, int $pageId, ?string $language, int $recordId = 0): string
    {
        $default = $context['languages'][0] ?? null;
        $lang = $language !== null && $language !== $default ? strtolower($language) : '';
        if($context['site'] === null){
            return $this->environment['urls']->page($pageId, 0, $lang);
        }
        $siteId = intval($context['site']['rec_ID']);
        // with a Startup page the URL without a page shows it: the home page keeps its id in the URL
        $home = $pageId === $siteId && empty($context['startPage']);
        return $this->environment['urls']->page($siteId, $home ? 0 : $pageId, $lang, $recordId);
    }

    /**
     * Links of media elements of a record (Type Any record, `config.media[id].action` url / recordPage, plan 27g §6),
     * and Go to a page of every Type (`action: page`, `page`, 2026-11-14): a stretched link at the end of the figure.
     */
    private function linkMedia(string $html, array $context): string
    {
        if($this->content === null || strpos($html, 'data-h-media="') === false){ return $html; }
        $media = (is_array($context['pageConfig']['media'] ?? null) ? $context['pageConfig']['media'] : array())
            + (is_array($context['siteConfig']['media'] ?? null) ? $context['siteConfig']['media'] : array());
        return (string)preg_replace_callback('#(<figure\b[^>]*\bdata-h-media="([^"]+)"[^>]*>)(.*?)(</figure>)#s',
            function(array $match) use ($media, $context): string {
                $settings = is_array($media[$match[2]] ?? null) ? $media[$match[2]] : array();
                if(($settings['action'] ?? '') === 'page'){
                    return $match[1].$match[3].$this->content->pageLink(intval($settings['page'] ?? 0), $context).$match[4];
                }
                // Saved filter (plan 27j): the target page with the query source and its values
                if(($settings['action'] ?? '') === 'savedFilter'){
                    // values from the record (plan 27j phase B): the record of the media element
                    $recordId = ($settings['mode'] ?? '') === 'record' ? intval($settings['record'] ?? 0) : 0;
                    return $match[1].$match[3].$this->content->recordFilterLink($settings, $context, $recordId).$match[4];
                }
                $record = intval($settings['record'] ?? 0);
                if(($settings['mode'] ?? '') !== 'record' || $record < 1){ return $match[0]; }
                return $match[1].$match[3].($this->content->recordLinks(array($record), $settings, $context)[$record] ?? '').$match[4];
            }, $html);
    }

    /** URL of this page in a language; a record page keeps its record (plan 27g). */
    private function selfUrl(array $context, ?string $language): string
    {
        $record = $context['record'] ?? null;
        return $this->url($context, intval($context['page']['rec_ID']), $language, $record !== null ? intval($record['rec_ID']) : 0);
    }

    /** Whether a page of the website is a record page: a Record cards widget in mode url (plan 27g §2.2). */
    private function isRecordPage(array $page): bool
    {
        $id = intval($page['rec_ID'] ?? 0);
        if(!array_key_exists($id, $this->recordPages)){
            $config = CmsValidator::parse(WebsiteRepository::value($page, $this->codes['configuration']))['config'];
            $this->recordPages[$id] = CmsValidator::recordCards($config) !== null;
        }
        return $this->recordPages[$id];
    }

    /** A menu tree without record pages (they need a record; plan 27g): their sub pages are left out too. */
    private static function withoutRecordPages(array $tree): array
    {
        $result = array();
        foreach($tree as $item){
            if(!empty($item['record'])){ continue; }
            $item['children'] = self::withoutRecordPages(is_array($item['children'] ?? null) ? $item['children'] : array());
            $result[] = $item;
        }
        return $result;
    }

    /** Plain text of the short summary of a record for meta description (at most 300 characters), or ''. */
    private function description(array $record, ?string $language): string
    {
        $text = trim((string)preg_replace('/\s+/u', ' ', strip_tags($this->text($record, intval($this->codes['shortSummary'] ?? 0), $language))));
        return mb_strlen($text) > 300 ? rtrim(mb_substr($text, 0, 297)).'...' : $text;
    }

    /**
     * <link rel="alternate" hreflang> for every language of the page (itself too) and x-default = the default
     * language (plan 27m §5); in a built site only with its public base URL (§4).
     */
    private function alternateLinks(array $context): string
    {
        $urls = $this->environment['urls'];
        if(count($context['languages']) < 2 || ($urls->isFiles() && !$urls->hasPublicBase())){ return ''; }
        $links = '';
        foreach($this->alternates($context) as $hreflang => $url){
            $links .= '<link rel="alternate" hreflang="'.self::attr($hreflang).'" href="'.self::attr($url).'">';
        }
        return $links;
    }

    /**
     * URLs of this page by hreflang (2 letters where known), and `x-default` = the default language.
     *
     * @return array<string,string>
     */
    private function alternates(array $context): array
    {
        $urls = array();
        foreach($context['languages'] as $code){
            $urls[$this->languages->code2($code) ?? strtolower($code)] = $this->environment['urls']->absolute($this->selfUrl($context, $code));
        }
        $urls['x-default'] = $this->environment['urls']->absolute($this->selfUrl($context, $context['languages'][0] ?? null));
        return $urls;
    }

    /**
     * <link rel="canonical">: the URL of this page in its language without other parameters (a Saved filter, the
     * designer), a record page with its record (plan 27g); in a built site only with its public base URL (plan 27m §4).
     */
    private function canonicalLink(array $context): string
    {
        $url = $this->environment['urls']->absolute($this->selfUrl($context, $context['language']));
        return $url !== '' ? '<link rel="canonical" href="'.self::attr($url).'">' : '';
    }

    /**
     * Whether search engines may index the page (plan 27m §5): not the designer preview and the live output beside a
     * generated site (`design`, `live`), not a website (standalone page) with `layout.searchEngines` false.
     */
    public static function indexable(array $context): bool
    {
        if(!empty($context['design']) || !empty($context['live'])){ return false; }
        $own = $context['site'] !== null ? ($context['siteConfig'] ?? array()) : ($context['pageConfig'] ?? array());
        return ($own['layout']['searchEngines'] ?? true) !== false;
    }

    /**
     * The sitemap of a website or standalone page (plan 27m §5): the home page and the pages of the menu (not record
     * pages, not their sub pages) in every language, with alternates and the date of the last change. Empty when
     * search engines are not allowed. `$context`: the context of the home page (or the standalone page) read as a guest.
     * `$records`: generated record pages (plan 27m §2.1), page id => record id => date of the last change ('' = none).
     */
    public function sitemap(array $context, array $records = array()): string
    {
        $entries = '';
        if(self::indexable($context)){
            $pages = array($context['page']);
            if($context['site'] !== null){
                $pages = array($context['site']);
                $walk = function(array $items) use (&$walk, &$pages): void {
                    foreach($items as $item){
                        $pages[] = $item['page'];
                        $walk($item['children']);
                    }
                };
                $walk($this->sitemapTree($context, $context['menu']));
            }
            $seen = array();
            foreach($pages as $page){
                $id = intval($page['rec_ID']);
                if(isset($seen[$id])){ continue; }
                $seen[$id] = true;
                $entries .= $this->sitemapEntries(array('page' => $page, 'record' => null) + $context, $id, 0,
                    (string)($page['rec_Modified'] ?? ''));
            }
            foreach($records as $pageId => $recordIds){
                $page = $context['pages'][intval($pageId)] ?? null;
                if($page === null){ continue; }
                foreach($recordIds as $recordId => $modified){
                    $entries .= $this->sitemapEntries(array('page' => $page, 'record' => array('rec_ID' => intval($recordId))) + $context,
                        intval($pageId), intval($recordId), (string)$modified);
                }
            }
        }
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n"
            .$entries.'</urlset>'."\n";
    }

    /** The entries of one page (or record of a record page) in every language (sitemap). */
    private function sitemapEntries(array $pageContext, int $pageId, int $recordId, string $modified): string
    {
        $urls = $this->environment['urls'];
        $time = $modified !== '' ? strtotime($modified) : false;
        $alternates = count($pageContext['languages']) > 1 ? $this->alternates($pageContext) : array();
        $entries = '';
        foreach($pageContext['languages'] ?: array(null) as $language){
            $loc = $urls->absolute($this->url($pageContext, $pageId, $language, $recordId));
            if($loc === ''){ continue; }
            $entries .= '<url><loc>'.self::xml($loc).'</loc>'.($time ? '<lastmod>'.gmdate('Y-m-d', $time).'</lastmod>' : '');
            foreach($alternates as $hreflang => $url){
                if($url !== ''){ $entries .= '<xhtml:link rel="alternate" hreflang="'.self::xml($hreflang).'" href="'.self::xml($url).'"/>'; }
            }
            $entries .= '</url>'."\n";
        }
        return $entries;
    }

    /** The menu tree with the page records, without record pages and their sub pages (sitemap). */
    private function sitemapTree(array $context, array $tree): array
    {
        $result = array();
        foreach($tree as $item){
            $page = $context['pages'][$item['id']] ?? null;
            if($page === null || $this->isRecordPage($page)){ continue; }
            $result[] = array('page' => $page, 'children' => $this->sitemapTree($context, $item['children']));
        }
        return $result;
    }

    /**
     * Custom CSS of the website (a standalone page: its own), only with the code exception (isJavaScriptAllowed;
     * plan 27a decision 12). Pages of a website have none (plan 27f §9.3): every page of a website is the same
     * document for the navigation modes.
     */
    private function customCss(array $record): string
    {
        $value = $this->environment['javaScriptAllowed'] ? WebsiteRepository::value($record, $this->codes['css']) : '';
        if(trim($value) === ''){ return ''; }
        return '<style class="h-site-custom-css">'."\n".str_ireplace('</style', '<\/style', $value)."\n".'</style>';
    }

    /** External scripts and stylesheets (2-939) of the website or standalone page, only with the code exception. */
    private function externalFiles(array $record): string
    {
        if(!$this->environment['javaScriptAllowed']){ return ''; }
        $tags = '';
        foreach(WebsiteRepository::values($record, $this->codes['extFiles']) as $url){
            $url = trim(strip_tags((string)$url));
            if(!preg_match('#^(https?:)?//|^[./]#i', $url)){ continue; }
            $tags .= preg_match('/\.css(\?|$)/i', $url)
                ? '<link rel="stylesheet" href="'.self::attr($url).'">'
                : '<script src="'.self::attr($url).'"></script>';
        }
        return $tags;
    }

    /** Custom JavaScript (2-927) of the website or standalone page, only with the code exception. */
    private function customScript(array $record): string
    {
        $value = $this->environment['javaScriptAllowed'] ? trim(WebsiteRepository::value($record, $this->codes['script'])) : '';
        if($value === ''){ return ''; }
        // a value saved with its <script> element is written as it is
        return stripos($value, '<script') !== false ? $value : '<script>'.str_ireplace('</script', '<\/script', $value).'</script>';
    }

    /** A text field in a language, without HTML. */
    private function text(array $record, int $fieldId, ?string $language): string
    {
        $value = $this->languages->valueIn(WebsiteRepository::values($record, $fieldId), $language ?? 'ENG');
        return trim(html_entity_decode(strip_tags(str_ireplace(array('<br>', '<br/>', '<br />'), ' ', (string)$value)),
            ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function part(?array $config, string $name): array
    {
        $value = $config['styles'][$name] ?? array();
        return is_array($value) ? $value : array();
    }

    private static function instanceList(?array $config): array
    {
        $value = $config['instances'] ?? array();
        return is_array($value) ? $value : array();
    }

    private static function attr(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private static function text2html(string $value): string
    {
        return htmlspecialchars($value, ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
    }
}
