<?php
/**
* ServiceFactory.php - Modern workflow composition
*
* Builds controllers and their shared PDO-backed services at the temporary
* boundary with an initialized legacy System object.
*
* @project     Heurist academic knowledge management system
* @package     Runtime
* @link        https://HeuristNetwork.org
* @copyright   (C) 2026 Heurist Network Association. All rights reserved.
* @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
* @author      Artem Osmakov   <osmakov@gmail.com>
* @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
* @since       8.0
*/

declare(strict_types=1);
namespace Heurist\Runtime;

use Heurist\Controller\DefinitionController;
use Heurist\Controller\FileController;
use Heurist\Controller\GraphController;
use Heurist\Controller\JobController;
use Heurist\Controller\MapDataController;
use Heurist\Controller\QueryCancelController;
use Heurist\Controller\RecordEditController;
use Heurist\Controller\RecordPresentationController;
use Heurist\Controller\RecordQueryController;
use Heurist\Controller\SystemQueryController;
use Heurist\Controller\TimeDataController;
use Heurist\Database\DatabaseFactory;
use Heurist\Database\DatabaseInterface;
use Heurist\Database\MysqlDatabase;
use Heurist\Database\QueryTrace;
use Heurist\Database\WritableDatabaseInterface;
use Heurist\Jobs\JobHandlerInterface;
use Heurist\Jobs\JobRunner;
use Heurist\Jobs\JobStore;
use Heurist\Records\Map\MapFeatureService;
use Heurist\Records\Actions\DeleteGuard;
use Heurist\Records\Actions\RecordActionJob;
use Heurist\Records\Export\ExportJob;
use Heurist\Records\Export\ExportPlanner;
use Heurist\Records\Export\ExportService;
use Heurist\Records\Export\ExportSettings;
use Heurist\Records\Presentation\QuerySourcePresentationService;
use Heurist\Records\Presentation\MapPresentationService;
use Heurist\Records\Presentation\PresentationRecordRepository;
use Heurist\Definitions\DefinitionLookup;
use Heurist\Definitions\DefinitionSnapshotService;
use Heurist\Records\Edit\RecordDeleteService;
use Heurist\Records\Edit\RecordDuplicateService;
use Heurist\Records\Edit\RecordPermissionService;
use Heurist\Records\Edit\RecordSaveService;
use Heurist\Records\Entity\RecordEntityRegistry;
use Heurist\Presentations\PresentationEntityHandler;
use Heurist\Records\Store\RecordAccess;
use Heurist\Records\Store\RecordRepository;
use Heurist\Records\Store\RecordSchema;
use Heurist\Records\Store\RecordStore;
use Heurist\Files\FileContent;
use Heurist\Files\FilePaths;
use Heurist\Files\FileRecordMapping;
use Heurist\Files\FileStorage;
use Heurist\Files\FileUrlInspector;
use Heurist\Files\FileWriteService;
use Heurist\Files\LegacyFileRows;
use Heurist\Files\LegacyFileStore;
use Heurist\Files\RecordFileRows;
use Heurist\Files\RecordFileStore;
use Heurist\Files\Upload\ChunkedUpload;
use Heurist\Records\Edit\RecordTitle;
use Heurist\Records\Edit\TitleMask;
use Heurist\Records\Edit\CalculatedFields;
use Heurist\Records\Edit\FieldDependencies;
use Heurist\Records\Files\FileRepository;
use Heurist\Records\Edit\RecordValidator;
use Heurist\Records\Data\RecordDataService;
use Heurist\Records\Query\Compiler\QueryBuilder;
use Heurist\Records\Query\RecordScope;
use Heurist\Records\Query\RecordSearchService;
use Heurist\Records\Query\SearchRequest;
use Heurist\Reports\Jobs\ReportGenerateJob;
use Heurist\Reports\Jobs\ReportPreviewJob;
use Heurist\Reports\ReportJobPlanner;
use Heurist\Reports\Smarty\ReportEnvironment;
use Heurist\Reports\Smarty\SmartyTemplateRunner;
use Heurist\Reports\Smarty\SrvSmartyRenderer;
use Heurist\Reports\ReportPolicy;
use Heurist\Reports\ReportEntityHandler;
use Heurist\Reports\ReportOutputStore;
use Heurist\Reports\ReportRecordWriterInterface;
use Heurist\Reports\ReportRendererInterface;
use Heurist\Reports\ReportRepository;
use Heurist\Reports\ReportService;
use Heurist\Reports\ReportTemplateStore;
use Heurist\Records\Time\TimeDataService;
use Heurist\System\Query\SystemQueryService;
use Heurist\Utilities\LanguageCodes;
use Heurist\Controller\SystemEditController;
use Heurist\System\Bookmarks\BookmarkRecordMapping;
use Heurist\System\Bookmarks\BookmarkWriteService;
use Heurist\System\Reminders\ReminderRecordMapping;
use Heurist\System\Reminders\ReminderWriteService;
use Heurist\System\Users\UserRecordMapping;
use Heurist\System\Users\UserWriteService;
use Heurist\System\Groups\GroupRecordMapping;
use Heurist\System\Groups\GroupWriteService;
use Heurist\System\Entity\EntityImageService;
use Heurist\Files\EntityImageStorage;
use Heurist\System\Tags\TagRecordMapping;
use Heurist\System\Tags\TagWriteService;
use Heurist\Controller\WebsiteController;
use Heurist\Website\CmsRecordCheck;
use Heurist\Website\PageContent;
use Heurist\Website\Build\GeneratedPages;
use Heurist\Website\Build\GeneratedSites;
use Heurist\Website\PageRenderer;
use Heurist\Website\SiteUrls;
use Heurist\Website\Build\WebsiteBuilder;
use Heurist\Website\Build\WebsiteBuildJob;
use Heurist\Website\WebsiteDefinitionsInterface;
use Heurist\Website\WebsiteEditService;
use Heurist\Website\WebsiteEntityHandler;
use Heurist\Website\WebsiteRepository;
use Heurist\Website\WebsiteService;
use Heurist\Website\WebsiteSetup;

/** Creates one consistent service graph for an initialized request. */
final class ServiceFactory
{
    private DatabaseInterface $database;
    private RuntimeContext $runtime;
    private PresentationRecordRepository $presentations;
    private SystemCode $codes;
    private string $entityDirectory;
    /** @var array{templates?:string,generated?:string,jobs?:string,settings?:array} */
    private array $reportEnvironment;
    /** @var callable|null `() => array(renderer, writer)` of the entity report. */
    private $reportEngine = null;
    /** @var (\Closure():array)|null Database setting "Languages" (translations), read when needed. */
    private ?\Closure $translationLanguages = null;
    /** Whether the installation has a DeepL or Google translation key. */
    private bool $translatorAvailable = false;
    private string $associationMembershipStatus = '';
    private string $googleTranslationKey = '';
    /** $passwordForServerFunctions of heuristConfigIni.php: large deletes of the Actions tool (plan 33). */
    private string $serverFunctionsPassword = '';
    /** @var array{root?:string,quota?:\Closure} File store root and disk quota (plan 20, /files writes). */
    private array $fileEnvironment = array();
    /** @var (\Closure(array):void)|null Sends a reminder now with the legacy mailer (plan 20, §10.9). */
    private ?\Closure $reminderSender = null;
    /** @var array<string,mixed> `$mailSmtp` of heuristConfigIni.php: the SMTP relay (plan 27h); empty = legacy mailer. */
    private array $mailSmtp = array();
    /** @var (\Closure(\Heurist\ExternalService\Mail\MailMessage):void)|null The legacy mailer (sendPHPMailer). */
    private ?\Closure $legacyMailer = null;
    /** The visitor's session of the email form (plan 27h); null without the legacy System. */
    private ?\Heurist\ExternalService\EmailForm\EmailFormSession $emailFormSession = null;

    /** @var array<string,\Closure> Legacy code of the user and group writes (plan 20, 4d): hash, delete, notify. */
    private array $userGroupLegacy = array();

    /** Build the PDO and runtime boundary from the current legacy initialization. */
    public static function fromLegacySystem($system): self
    {
        QueryTrace::markBoot();
        ServerTiming::mark('boot');
        $runtime = RuntimeContext::fromLegacySystem($system);
        // Resolve membership before releasing the session; services receive values only.
        $associationMembershipStatus = $runtime->userId > 0
            ? \hserv\utilities\USystem::checkAssociationMembership($system) : '';
        $database = DatabaseFactory::fromHeuristConfiguration($runtime->databaseNameFull);
        // RT_* / DT_* / TRM_* ids from Definitions/SystemConstants, cached beside the
        // definitions snapshot (no legacy constants, 2026-10-27)
        $definitions = DefinitionLookup::shared($database)->useConstantCache((string)$system->getSysDir('entity'));
        // srv/ services never write the PHP session. Releasing its lock lets parallel
        // module requests and a cancel request run while a long query is executing.
        if(session_status() === PHP_SESSION_ACTIVE){ session_write_close(); }
        RequestRegistry::register($database, $runtime);
        if(QueryTrace::enabled()){
            // SQL text and EXPLAIN only for logged-in users
            QueryTrace::allowSql($runtime->userId > 0);
            QueryTrace::setExplainer(static function(string $sql, array $values) use ($database): array {
                return $database->fetchAll($sql, $values);
            });
        }
        $reportSettings = $system->settings->getDatabaseSetting('Reports');
        $exportSettings = $system->settings->getDatabaseSetting('Export');
        $factory = new self(
            $database,
            $runtime,
            new SystemCode($definitions),
            (string)$system->getSysDir('entity'),
            array(
                'templates' => (string)$system->getSysDir('smarty-templates'),
                'generated' => (string)$system->getSysDir('generated-reports'),
                // generated websites (plan 27m §2)
                'sites' => (string)$system->getSysDir('generated-sites'),
                'jobs' => (string)$system->getSysDir('scratch').'jobs/',
                'settings' => is_array($reportSettings) ? $reportSettings : array(),
                'exportSettings' => is_array($exportSettings) ? $exportSettings : array(),
                'javaScriptAllowed' => static function() use ($system): bool {
                    return (bool)$system->settings->isJavaScriptAllowed();
                },
                // values of the srv Smarty engine, read only when a report runs
                'engine' => static function() use ($system): array {
                    return self::legacyEngineEnvironment($system);
                }
            )
        );
        // languages offered for translations (record editor): the database setting (db_languages.json)
        $factory->translationLanguages = static function() use ($system): array {
            $languages = $system->settings->getDatabaseSetting('Languages');
            return is_array($languages) ? $languages : array();
        };
        $factory->associationMembershipStatus = $associationMembershipStatus;
        $factory->googleTranslationKey = (string)($GLOBALS['accessToken_GoogleTranslateAPI'] ?? '');
        $factory->serverFunctionsPassword = (string)($GLOBALS['passwordForServerFunctions'] ?? '');
        // Provider configuration availability, independent of the user's eligibility.
        $factory->translatorAvailable = !empty($GLOBALS['accessToken_DeepLAPI'] ?? null)
            || !empty($GLOBALS['accessToken_GoogleTranslateAPI'] ?? null);
        // file store of the database and its disk quota (legacy fileUpload.php: 10 GB when not set)
        $factory->fileEnvironment = array(
            'root' => (string)$system->getSysDir(),
            // the web server may send uploaded files itself (legacy $allowWebAccessUploadedFiles, plan 34)
            'staticUrl' => !empty($GLOBALS['allowWebAccessUploadedFiles'] ?? null) ? (string)$system->getSysUrl() : null,
            'quota' => static function() use ($system): int {
                $quota = intval($system->settings->getDiskQuota());
                return $quota > 0 ? $quota : 10737418240;
            }
        );
        // "Send now" of a reminder: the legacy mailer (DbUsrReminders, as "Send immediately"; not saved)
        $factory->reminderSender = static function(array $columns) use ($system): void {
            $reminders = new \hserv\entity\DbUsrReminders($system, array('fields' => $columns + array('rem_ID' => 0)));
            if($reminders->batch_action() === false){
                $error = $system->getError();
                throw new \RuntimeException(is_array($error) ? (string)($error['message'] ?? '') : '');
            }
        };
        // e-mails (plan 27h): the SMTP relay of heuristConfigIni.php, else the legacy mailer (PHP mail())
        $factory->mailSmtp = is_array($GLOBALS['mailSmtp'] ?? null) ? $GLOBALS['mailSmtp'] : array();
        $factory->legacyMailer = static function(\Heurist\ExternalService\Mail\MailMessage $message) use ($system): void {
            $sent = \sendPHPMailer(null, null, array('to' => $message->to), $message->subject, $message->html, null, true,
                $message->replyTo, $message->replyToName);
            if(!$sent){
                $error = $system->getError();
                throw new \RuntimeException(is_array($error) ? (string)($error['message'] ?? '') : '');
            }
        };
        // the captcha answer (session key captcha_code, as the legacy captcha.php) and the times of sent messages
        $factory->emailFormSession = new class($system->session()) implements \Heurist\ExternalService\EmailForm\EmailFormSession {
            private \hserv\session\SessionStore $session;

            public function __construct(\hserv\session\SessionStore $session)
            {
                $this->session = $session;
            }

            public function storeAnswer(string $answer): void
            {
                $this->session->set('captcha_code', $answer);
            }

            public function takeAnswer(): ?string
            {
                $value = $this->session->consume('captcha_code');
                return $value === null ? null : (string)$value;
            }

            public function sentTimes(): array
            {
                $times = $this->session->get('email_form_sent', array());
                return is_array($times) ? $times : array();
            }

            public function setSentTimes(array $times): void
            {
                $this->session->set('email_form_sent', array_values($times));
            }
        };
        // users and groups (plan 20, 4d): the legacy password hash, delete (with its checks and
        // clean-up) and e-mails of DbSysUsers / DbSysGroups and dbsUsersGroups.php
        $legacyError = static function() use ($system): string {
            $error = $system->getError();
            return is_array($error) ? (string)($error['message'] ?? '') : '';
        };

        //TO BE REMOVED?
        $factory->userGroupLegacy = array(
            'hash' => static function(string $password): string {
                class_exists('\hserv\entity\DbSysUsers'); // loads dbsUsersGroups.php (hash_it)
                return (string)\hash_it($password);
            },
            'delete' => static function(string $type, int $id) use ($system, $legacyError): void {
                // the legacy delete removes the entity image (as LookupController, DeepL)
                if(!defined('HEURIST_FILESTORE_ROOT')){ define('HEURIST_FILESTORE_ROOT', $system->getFileStoreRootFolder()); }
                $entity = $type === 'group'
                    ? new \hserv\entity\DbSysGroups($system, array('ugr_ID' => $id))
                    : new \hserv\entity\DbSysUsers($system, array('ugr_ID' => $id));
                if($entity->delete() === false){ throw new \RuntimeException($legacyError()); }
            },
            'notify' => static function(int $userId, ?string $password, bool $approval) use ($system, $legacyError): void {
                class_exists('\hserv\entity\DbSysUsers');
                if(!\user_EmailApproval($system, $userId, (string)$password, $approval)){ throw new \RuntimeException($legacyError()); }
                \user_SyncCommonCredentials($system, $userId, $approval);
            }
        );
        return $factory;
    }

    /**
     * Installation values of the srv Smarty engine from the legacy System
     * (see Reports\Smarty\ReportEnvironment).
     *
     * @param object $system Initialized legacy System instance.
     * @return array
     */
    private static function legacyEngineEnvironment($system): array
    {
        $settings = $system->settings;
        $user = $system->getCurrentUser();
        if(is_array($user)){ unset($user['ugr_Preferences'], $user['ugr_Password']); }
        // TinyMCE formats of the database as CSS rules (ReportExecute::getFontStyles)
        $tinyMce = '';
        $formats = $settings->getDatabaseSetting('TinyMCE formats');
        if(is_array($formats) && is_array($formats['formats'] ?? null)){
            foreach($formats['formats'] as $format){
                $styles = $format['styles'] ?? null;
                $classes = $format['classes'] ?? null;
                if(empty($styles) || empty($classes) || !is_array($styles)){ continue; }
                $tinyMce .= '.'.implode(', .', explode(' ', (string)$classes)).' { ';
                foreach($styles as $property => $value){
                    $tinyMce .= $property.': '.$value.'; ';
                }
                $tinyMce .= '} ';
            }
        }
        $fonts = $settings->getWebFontsLinks('ui-sans-serif');
        return array(
            'databaseName' => (string)$system->dbname(),
            'baseUrl' => defined('HEURIST_BASE_URL') ? HEURIST_BASE_URL : '',
            'baseUrlPro' => defined('HEURIST_BASE_URL_PRO') ? HEURIST_BASE_URL_PRO : '',
            'templateDir' => (string)$system->getSysDir('smarty-templates'),
            'scratchDir' => (string)$system->getSysDir('scratch'),
            'javaScriptAllowed' => (bool)$settings->isJavaScriptAllowed(),
            'fontStyles' => is_string($fonts) ? $fonts : '',
            'tinyMceStyles' => $tinyMce,
            'registeredDbId' => (string)($settings->get('sys_dbRegisteredID') ?: ''),
            'language' => (string)$system->userGetPreference('layout_language', ''),
            'currentUser' => is_array($user) ? $user : array(),
            'languageCodesFile' => self::languageCodesFile(),
            'recordLink' => static function(string $reference) use ($system): string {
                return (string)$system->recordLink($reference);
            }
        );
    }

    /** Initialise shared services from explicit modern dependencies. */
    public function __construct(
        DatabaseInterface $database,
        RuntimeContext $runtime,
        SystemCode $codes,
        string $entityDirectory = '',
        array $reportEnvironment = array()
    )
    {
        $this->database = $database;
        $this->runtime = $runtime;
        $this->codes = $codes;
        $this->presentations = new PresentationRecordRepository($database, $runtime, $codes);
        $this->entityDirectory = $entityDirectory;
        $this->reportEnvironment = $reportEnvironment;
    }

    /** Build translation with credentials and eligibility resolved at the legacy boundary. */
    public function translationService(): \Heurist\ExternalService\TranslationService
    {
        $codes = [];
        $file = dirname(__DIR__, 2).'/hclient/assets/language-codes-active-list.json';
        $languages = is_file($file) ? json_decode((string)file_get_contents($file), true) : [];
        foreach (is_array($languages) ? $languages : [] as $language) {
            if (!empty($language['a3']) && !empty($language['a2'])) {
                $codes[$language['a3']] = $language['a2'];
            }
        }
        return new \Heurist\ExternalService\TranslationService(
            $this->runtime->userId, $this->associationMembershipStatus,
            $this->googleTranslationKey === '' ? null
                : new \Heurist\ExternalService\TranslationProvider\GoogleTranslation($this->googleTranslationKey),
            $codes
        );
    }

    public function lookupService(): \Heurist\ExternalService\LookupService
    {
        return new \Heurist\ExternalService\LookupService();
    }

    /** Create the controller of the external services (POST /external/translate, GET / POST /external/email). */
    public function externalServiceController(): \Heurist\Controller\ExternalServiceController
    {
        return new \Heurist\Controller\ExternalServiceController($this->runtime, function(): \Heurist\ExternalService\TranslationService {
            return $this->translationService();
        }, null, $this->emailFormSession === null ? null : function(): \Heurist\ExternalService\EmailForm\EmailFormService {
            return $this->emailFormService();
        });
    }

    /** The email form of websites (plan 27h): session of the visitor, recipient of the website, mail transport. */
    public function emailFormService(): \Heurist\ExternalService\EmailForm\EmailFormService
    {
        if($this->emailFormSession === null){ throw new \RuntimeException('The email form needs the session of the visitor'); }
        return new \Heurist\ExternalService\EmailForm\EmailFormService(
            $this->emailFormSession,
            new \Heurist\Website\WebsiteContact($this->database),
            function(): \Heurist\ExternalService\Mail\MailTransport {
                return \Heurist\ExternalService\Mail\MailService::transport($this->mailSmtp, $this->legacyMailer);
            }
        );
    }

    /** Create the records query/retrieval controller. */
    public function recordQueryController(): RecordQueryController
    {
        return new RecordQueryController($this->database, $this->runtime);
    }

    /**
     * Create the /files controller (plan 20). Files are read from fileRecords/fileRecDetails
     * when the database has these tables (after the switch), else from recUploadedFiles.
     */
    /**
     * File content for a guest without the legacy system (plan 34): GET /files/{key}/asset|web|thumbnail of public
     * files are asked for by every page; one connection, no session, no settings, no write services.
     *
     * @param string $storeRoot File store folder of the database (ends with /).
     * @param string|null $staticRootUrl URL of that folder when the web server may send uploaded files itself.
     */
    public static function guestFileContent(string $databaseName, string $databaseNameFull, string $storeRoot,
        ?string $staticRootUrl): FileContent
    {
        $database = DatabaseFactory::fromHeuristConfiguration($databaseNameFull);
        $runtime = new RuntimeContext($databaseName, $databaseNameFull, 0, defined('HEURIST_BASE_URL') ? HEURIST_BASE_URL : '');
        $recordStore = (new RecordRepository($database, new RecordSchema(RecordSchema::FILE_TABLES)))->tablesExist();
        $rows = $recordStore
            ? new RecordFileRows($database, new FileRecordMapping(DefinitionLookup::shared($database), FileRepository::shared($database)))
            : new LegacyFileRows($database);
        return new FileContent($rows, new FileStorage(new FilePaths($storeRoot)), $runtime, $staticRootUrl);
    }

    public function fileController(?FilePaths $paths = null, ?callable $fetch = null): FileController
    {
        $fileRecords = new RecordRepository($this->database, new RecordSchema(RecordSchema::FILE_TABLES));
        $recordStore = $fileRecords->tablesExist();
        $store = $recordStore
            ? new RecordFileStore($this->database, $this->runtime)
            : new LegacyFileStore($this->database, $this->runtime);
        // the web server sends public files of the database's own store (not of a file store given by a test);
        // read before $paths gets its default below
        $staticUrl = $paths === null ? ($this->fileEnvironment['staticUrl'] ?? null) : null;
        $root = $paths !== null ? $paths->root : (string)($this->fileEnvironment['root'] ?? '');
        if($root === '' || !($this->database instanceof WritableDatabaseInterface)){
            return new FileController($store, $this->runtime); // read only
        }
        $paths = $paths ?? new FilePaths($root);
        $definitions = DefinitionLookup::shared($this->database);
        $files = FileRepository::shared($this->database);
        $mapping = new FileRecordMapping($definitions, $files);
        $rows = $recordStore ? new RecordFileRows($this->database, $mapping) : new LegacyFileRows($this->database);
        $storage = new FileStorage($paths);
        $quota = $this->fileEnvironment['quota'] ?? null;
        // uploads and registrations: extensions of the file type vocabulary only (2026-10-27)
        $allowed = $files->allowedTypes($definitions);
        $uploads = new ChunkedUpload($paths->uploadSessions(), $this->runtime->userId, $allowed,
            $quota === null ? null : static function() use ($quota, $storage): array {
                return array($quota(), $storage->usage());
            }, self::iniBytes((string)ini_get('post_max_size')));
        $writer = new FileWriteService($rows, $mapping, $storage, $uploads, new FileUrlInspector($allowed, $fetch),
            RecordRepository::shared($this->database), $definitions, $this->runtime, $allowed);
        return new FileController($store, $this->runtime, $writer, new FileContent($rows, $storage, $this->runtime, $staticUrl));
    }

    /** Bytes of a php.ini size ("40M", "2G"); 0 when not set. */
    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        if($value === ''){ return 0; }
        $number = intval($value);
        switch(strtolower(substr($value, -1))){
            case 'g': return $number * 1073741824;
            case 'm': return $number * 1048576;
            case 'k': return $number * 1024;
            default: return $number;
        }
    }

    /**
     * Create the record write controller (plan 14): POST/PUT/PATCH/DELETE /records/{id}, and the
     * record-based entities /{entity}/{id}/{action} with their hooks (plan 27d).
     *
     * @param WebsiteDefinitionsInterface|null $websiteDefinitions Definition writer (hserv) for /website/setup.
     */
    public function recordEditController(?WebsiteDefinitionsInterface $websiteDefinitions = null): RecordEditController
    {
        return $this->buildRecordEditController($websiteDefinitions);
    }

    /**
     * The report engine of the entity report: `() => array(renderer, record writer)`, the legacy
     * classes of hserv (api.php).
     */
    public function useReportEngine(callable $engine): void
    {
        $this->reportEngine = $engine;
    }

    /** The record edit controller with its entities. */
    private function buildRecordEditController(?WebsiteDefinitionsInterface $websiteDefinitions): RecordEditController
    {
        $parts = $this->recordWriteParts();
        return new RecordEditController(
            $parts['save'],
            $parts['delete'],
            new RecordDuplicateService($parts['store'], $parts['permissions'], $parts['definitions'], $this->runtime,
                $parts['title'], $parts['languages'], array(
                    'name' => $this->codes->id('DT_NAME'),
                    'cmsPage' => $this->codes->id('RT_CMS_PAGE'),
                    'cmsTranslations' => $this->codes->id('DT_CMS_PAGE_TRANSLATIONS')
                ), $parts['titleMask'], $parts['validator']),
            $this->recordQueryController(),
            $this->runtime,
            $this->recordEntities($parts, $websiteDefinitions),
            $parts['store']->records(),
            $parts['permissions']
        );
    }

    /**
     * The record-based entities of the API (plan 28 §6, plan 27d) with their handlers.
     *
     * @param array $parts recordWriteParts().
     */
    private function recordEntities(array $parts, ?WebsiteDefinitionsInterface $websiteDefinitions): RecordEntityRegistry
    {
        $rectypes = array();
        foreach(RecordEntityRegistry::ENTITIES as $name => $entity){
            $rectypes[$name] = $this->codes->id($entity['rectype']);
        }
        $website = function(string $kind) use ($parts, $websiteDefinitions): WebsiteEntityHandler {
            $repository = new WebsiteRepository($this->database, $this->runtime);
            return new WebsiteEntityHandler(
                $kind,
                $this->websiteEditService(),
                new WebsiteService($repository, $parts['languages'], $this->runtime->baseUrl),
                $websiteDefinitions !== null ? new WebsiteSetup($websiteDefinitions, $this->runtime) : null,
                $this->generatedSites()
            );
        };
        $report = function(string $kind): ReportEntityHandler { return $this->reportHandler($kind); };
        return new RecordEntityRegistry($rectypes, array(
            'website' => static function() use ($website) { return $website('website'); },
            'page' => static function() use ($website) { return $website('page'); },
            'output' => static function() use ($report) { return $report('output'); },
            // a report is a Presentation set of kind Card / List Report (plan 27q3)
            'presentation' => function() use ($report): PresentationEntityHandler {
                return new PresentationEntityHandler($this->codes, function(int $id, array $fields): array {
                    return RecordRepository::shared($this->database)->values(array($id), $fields)[$id] ?? array();
                }, function(int $id): int { return $this->pagesUsingPresentation($id); },
                static function() use ($report) { return $report('report'); });
            }
        ));
    }

    /**
     * The services of the record writes (plan 14), shared by the record edit controller and
     * the website manager (plan 27b).
     *
     * @return array{store:RecordStore,validator:RecordValidator,permissions:RecordPermissionService,
     *         definitions:DefinitionLookup,languages:LanguageCodes,title:RecordTitle,titleMask:TitleMask,
     *         save:RecordSaveService,delete:RecordDeleteService}
     */
    private function recordWriteParts(): array
    {
        if(!($this->database instanceof WritableDatabaseInterface)){
            throw new \LogicException('The database adapter does not support writes');
        }
        $definitions = DefinitionLookup::shared($this->database);
        $languages = new LanguageCodes(self::languageCodesFile());
        $store = new RecordStore($this->database);
        $permissions = new RecordPermissionService($this->database, $this->runtime);
        $title = new RecordTitle($languages, $this->codes->id('DT_NAME'));
        $titleMask = new TitleMask($definitions, $store->records(), FileRepository::shared($this->database), $languages,
            $this->codes->id('DT_PARENT_ENTITY'));
        $validator = new RecordValidator($this->database, $definitions, $languages, array(
            'name' => $this->codes->id('DT_NAME'),
            'shortSummary' => $this->codes->id('DT_SHORT_SUMMARY'),
            'extendedDescription' => $this->codes->id('DT_EXTENDED_DESCRIPTION'),
            'cmsPage' => $this->codes->id('RT_CMS_PAGE'),
            'cmsHome' => $this->codes->id('RT_CMS_HOME'),
            'cmsScript' => $this->codes->id('DT_CMS_SCRIPT'),
            'cmsCss' => $this->codes->id('DT_CMS_CSS'),
            'cmsHeader' => $this->codes->id('DT_CMS_HEADER'),
            'cmsFooter' => $this->codes->id('DT_CMS_FOOTER'),
            'cmsTranslations' => $this->codes->id('DT_CMS_PAGE_TRANSLATIONS')
        ), null, $this->javaScriptAllowed());
        // website format v4 (plan 27a): configuration and hosts of website and page records
        $cmsCodes = (new WebsiteRepository($this->database, $this->runtime))->codes();
        $validator->addRecordCheck(new CmsRecordCheck($cmsCodes, $this->runtime->baseUrl),
            array($cmsCodes['home'] ?? 0, $cmsCodes['page'] ?? 0));
        $calculated = new CalculatedFields($definitions, $store, function(string $formula, int $recordId): array {
            return $this->smartyRunner()->run(array('body' => $formula), array($recordId),
                array('mode' => 'txt', 'purpose' => 'render', 'record' => true));
        }, $validator);
        return array(
            'store' => $store,
            'validator' => $validator,
            'permissions' => $permissions,
            'definitions' => $definitions,
            'languages' => $languages,
            'title' => $title,
            'titleMask' => $titleMask,
            'save' => new RecordSaveService($store, $validator, $permissions, $definitions, $this->runtime, $title, array(
                'cmsPage' => $this->codes->id('RT_CMS_PAGE'),
                'content' => $this->codes->id('DT_EXTENDED_DESCRIPTION'),
                'cmsTranslations' => $this->codes->id('DT_CMS_PAGE_TRANSLATIONS'),
                'workflowStage' => $this->codes->id('DT_WORKFLOW_STAGE')
            ), $titleMask, $calculated, new FieldDependencies($definitions, $titleMask, $this->entityDirectory)),
            'delete' => new RecordDeleteService($store, $permissions, $definitions, $this->runtime)
        );
    }

    /** Language codes list of value prefixes ("fre:") of this installation. */
    public static function languageCodesFile(): string
    {
        // from this folder: HEURIST_DIR is not the Heurist folder in CLI scripts (cron)
        return dirname(__DIR__, 2).'/hclient/assets/language-codes-active-list.json';
    }

    /** Create the controller that cancels a running query (POST /records/cancel). */
    public function queryCancelController(): QueryCancelController
    {
        return new QueryCancelController($this->database, $this->runtime);
    }

    /** Create the graph-document controller for the heurist-graph client. */
    public function graphController(): GraphController
    {
        return new GraphController($this->database, $this->runtime);
    }

    /** Authorization is obtained from the server environment, never the request body. */
    private function javaScriptAllowed(): bool
    {
        $allowed = $this->reportEnvironment['javaScriptAllowed'] ?? false;
        return is_callable($allowed) ? (bool)$allowed() : $allowed === true;
    }

    /** Create the database-definitions snapshot controller (/api/{db}/def). */
    public function definitionController(): DefinitionController
    {
        return new DefinitionController(
            new DefinitionSnapshotService($this->database, $this->runtime, $this->entityDirectory,
                $this->translationLanguages ? ($this->translationLanguages)() : array(), $this->javaScriptAllowed(),
                $this->translatorAvailable),
            $this->runtime
        );
    }

    /** Create the mapped filter/user query and retrieval controller. */
    public function systemQueryController(): SystemQueryController
    {
        return new SystemQueryController($this->systemQueryService(), $this->runtime);
    }

    /** Search of /sys: the entities in legacy tables, and the record-based ones through the /records search. */
    private function systemQueryService(): SystemQueryService
    {
        $rectypes = array();
        foreach(RecordEntityRegistry::ENTITIES as $name => $entity){
            $rectypes[$name] = $this->codes->id($entity['rectype']);
        }
        $records = $this->recordQueryController();
        return new SystemQueryService($this->database, $this->runtime, null, $this->entityImageStorage(),
            array_filter($rectypes), array($records, 'execute'), function(string $entity, array $ids): array {
                // reports are Presentation sets (plan 27q3): their items, other kinds have none
                if($entity === 'presentation'){ return $this->reportHandler('report')->describeMany($ids); }
                return $entity === 'output' ? $this->reportHandler('output')->describeMany($ids) : array();
            });
    }

    /** Handler of the reports (inside the entity presentation, plan 27q3) and of the entity output. */
    private function reportHandler(string $kind): ReportEntityHandler
    {
        return new ReportEntityHandler($kind, $this->reportRepository(),
            new ReportTemplateStore((string)($this->reportEnvironment['templates'] ?? '')), $this->codes,
            new ReportOutputStore((string)($this->reportEnvironment['generated'] ?? '')),
            function(): ?ReportService {
                if($this->reportEngine === null){ return null; }
                list($renderer, $writer) = ($this->reportEngine)();
                return $this->reportService($renderer, $writer);
            },
            function(): RecordSaveService { return $this->recordWriteParts()['save']; },
            function($query): int {
                $found = $this->recordQueryController()->execute(array('query' => $query, 'detail' => 'ids', 'limit' => 1));
                return intval($found['ids'][0] ?? $found['records'][0] ?? 0);
            });
    }

    /**
     * Website pages (and websites) whose configuration has a story map of a Presentation set (plan 27q1 §3): the
     * candidates by a text search in the configuration, then the JSON of each one.
     */
    private function pagesUsingPresentation(int $id): int
    {
        $field = $this->codes->id('DT_CONFIGURATION');
        $types = array_filter(array($this->codes->id('RT_CMS_HOME'), $this->codes->id('RT_CMS_PAGE')));
        if($id < 1 || $field < 1 || empty($types)){ return 0; }
        $found = $this->recordQueryController()->execute(array(
            'query' => array(array('t' => implode(',', $types)), array('f:'.$field => '"preset":'.$id)),
            'detail' => 'ids', 'limit' => 1000
        ));
        $ids = array_map('intval', (array)($found['ids'] ?? array()));
        if(empty($ids)){ return 0; }
        $count = 0;
        foreach(RecordRepository::shared($this->database)->values($ids, array($field)) as $values){
            foreach($values[$field] ?? array() as $configuration){
                if(PresentationEntityHandler::configurationUses((string)$configuration, $id)){
                    $count++;
                    break;
                }
            }
        }
        return $count;
    }

    /** Registration id of this database (concept codes of its records). */
    public function registeredDatabaseId(): int
    {
        return \Heurist\Runtime\DatabaseSettings::shared($this->database)->registeredId();
    }

    /**
     * Create the writes of /sys (plan 20, §10.4): tags (4a), bookmarks and reminders (4b). Without
     * a writable database the controller refuses writes (405).
     */
    public function systemEditController(): SystemEditController
    {
        $query = $this->systemQueryService();
        if(!($this->database instanceof WritableDatabaseInterface)){
            return new SystemEditController($query, $this->runtime);
        }
        $definitions = DefinitionLookup::shared($this->database);
        $users = new UserWriteService($this->database, $this->runtime, new UserRecordMapping($definitions), $this->userGroupLegacy);
        $groups = new GroupWriteService($this->database, $this->runtime, new GroupRecordMapping($definitions),
            $this->userGroupLegacy['delete'] ?? null);
        return new SystemEditController($query, $this->runtime, array(
            'tag' => new TagWriteService($this->database, $this->runtime, new TagRecordMapping($definitions)),
            'bookmark' => new BookmarkWriteService($this->database, $this->runtime, new BookmarkRecordMapping($definitions)),
            'reminder' => new ReminderWriteService($this->database, $this->runtime, new ReminderRecordMapping($definitions),
                $this->reminderSender),
            'user' => $users,
            'group' => $groups
        ), null, null, $this->entityImages($users, $groups));
    }

    /** The legacy entity image folders of users and groups; null without a file store. */
    private function entityImageStorage(): ?EntityImageStorage
    {
        $root = (string)($this->fileEnvironment['root'] ?? '');
        return $root === '' ? null : new EntityImageStorage($root.'entity/');
    }

    /**
     * Images of users and groups (plan 20, 4d): the legacy entity folders, uploads as /files.
     * Null without a file store.
     */
    public function entityImages(UserWriteService $users, GroupWriteService $groups, ?FilePaths $paths = null): ?EntityImageService
    {
        $root = $paths !== null ? $paths->root : (string)($this->fileEnvironment['root'] ?? '');
        if($root === ''){ return null; }
        $paths = $paths ?? new FilePaths($root);
        $uploads = new ChunkedUpload($paths->uploadSessions(), $this->runtime->userId, FileRepository::shared($this->database)->mimeTypes(),
            null, self::iniBytes((string)ini_get('post_max_size')));
        return new EntityImageService(new EntityImageStorage($paths->root.'entity/'), $uploads, $this->runtime, array(
            'user' => static function(int $id) use ($users): void { $users->assertCanEditImage($id); },
            'group' => static function(int $id) use ($groups): void { $groups->assertCanEditImage($id); }
        ));
    }

    /** Create the QuerySource/Map definition controller. */
    public function recordPresentationController(): RecordPresentationController
    {
        $maps = new MapPresentationService(
            $this->presentations, $this->runtime, DefinitionLookup::shared($this->database)
        );
        return new RecordPresentationController(
            new QuerySourcePresentationService($this->presentations), $maps
        );
    }

    /** Create the query-to-GeoJSON controller. */
    public function mapDataController(): MapDataController
    {
        return new MapDataController(
            new MapFeatureService($this->database, $this->runtime, null, null, null, null, null,
                new TimeDataService($this->database, $this->runtime, $this->codes)),
            $this->runtime
        );
    }


    /** Create the record-to-temporal projection controller. */
    public function timeDataController(): TimeDataController
    {
        return new TimeDataController(
            new RecordQueryController($this->database, $this->runtime),
            new TimeDataService($this->database, $this->runtime, $this->codes),
            $this->runtime
        );
    }

    /**
     * Create the controller of the v4 website pages (plan 27a): live pages and instance frames.
     * The API of websites and pages is the record-based entities (recordEditController, plan 27d).
     */
    public function websiteController(): WebsiteController
    {
        $repository = new WebsiteRepository($this->database, $this->runtime);
        $languages = new LanguageCodes(self::languageCodesFile());
        $environment = $this->websiteEnvironment();
        $content = $this->pageContent($repository, $languages, $this->runtime);
        $renderer = static function(SiteUrls $urls) use ($repository, $languages, $environment, $content): PageRenderer {
            return new PageRenderer($repository->codes(), $languages, $environment + array('urls' => $urls), $content);
        };
        // the sitemap and robots.txt (plan 27m §5) and the check of a generated page list what a visitor sees
        $guest = new RuntimeContext($this->runtime->databaseName, $this->runtime->databaseNameFull, 0, $this->runtime->baseUrl);
        $guestRepository = new WebsiteRepository($this->database, $guest);
        $guestService = new WebsiteService($guestRepository, $languages, $environment['baseUrl']);
        return new WebsiteController(
            new WebsiteService($repository, $languages, $this->runtime->baseUrl),
            $renderer,
            $this->runtime,
            null,
            null,
            array(
                'context' => static function(int $id) use ($guestService): array { return $guestService->context($id, $id); },
                'renderer' => static function(SiteUrls $urls) use ($guestRepository, $languages, $environment): PageRenderer {
                    return new PageRenderer($guestRepository->codes(), $languages, $environment + array('urls' => $urls));
                }
            ),
            new GeneratedPages($this->generatedSites(), $guestRepository, $languages)
        );
    }

    /** The generated websites of the database (plan 27m §2): `generated-sites/{site id}/`. */
    public function generatedSites(): GeneratedSites
    {
        return new GeneratedSites((string)($this->reportEnvironment['sites'] ?? ''));
    }

    /** Website operations of the entities "website" and "page" (plans 27b, 27d) with the rights of the current user. */
    public function websiteEditService(): WebsiteEditService
    {
        $parts = $this->recordWriteParts();
        return new WebsiteEditService(
            new WebsiteRepository($this->database, $this->runtime),
            $parts['save'],
            $parts['delete'],
            $parts['permissions'],
            $parts['languages'],
            new SiteUrls($this->runtime->databaseName, $this->runtime->baseUrl, true),
            $this->runtime
        );
    }

    /**
     * Background job type of websites (plan 27b): website-build. Pages are rendered with the
     * rights of a visitor who is not logged in.
     *
     * @return array<int,JobHandlerInterface>
     */
    public function websiteJobHandlers(): array
    {
        $guest = new RuntimeContext($this->runtime->databaseName, $this->runtime->databaseNameFull, 0, $this->runtime->baseUrl);
        $repository = new WebsiteRepository($this->database, $guest);
        $languages = new LanguageCodes(self::languageCodesFile());
        $environment = $this->websiteEnvironment();
        $content = $this->pageContent($repository, $languages, $guest);
        $database = $this->database;
        $builder = new WebsiteBuilder(
            new WebsiteService($repository, $languages, $this->runtime->baseUrl),
            static function(SiteUrls $urls) use ($repository, $languages, $environment, $content): PageRenderer {
                return new PageRenderer($repository->codes(), $languages, $environment + array('urls' => $urls), $content);
            },
            $environment['database'],
            $environment['baseUrl'],
            // the records of the record pages (plan 27m §2.1), searched as a guest
            static function(array $query, int $limit) use ($database, $guest): array {
                $service = new RecordSearchService($database, $guest, new QueryBuilder($database));
                return $service->search(new SearchRequest($query, array('limit' => $limit)))->ids;
            }
        );
        return array(new WebsiteBuildJob($this->websiteEditService(), $builder, $this->generatedSites(), $this->runtime->userId));
    }

    /**
     * Field values and widgets of website pages (plan 27e) with the rights of a runtime: classes, no HTTP.
     * The Smarty engine is made on the first card.
     */
    private function pageContent(WebsiteRepository $repository, LanguageCodes $languages, RuntimeContext $runtime): PageContent
    {
        $database = $this->database;
        $runner = null;
        $querySources = new QuerySourcePresentationService($this->presentations);
        return new PageContent($repository, $languages, array(
            // the query of a public query source (Record cards, plan 27l §11.4); null when it can not be read
            'querySource' => static function(int $id) use ($querySources): ?array {
                try {
                    $query = $querySources->getQuerySource($id)['source']['query'] ?? null;
                } catch (\Throwable $error) {
                    return null;
                }
                return is_array($query) ? $query : null;
            },
            'search' => static function(array $query, int $limit) use ($database, $runtime): array {
                $service = new RecordSearchService($database, $runtime, new QueryBuilder($database));
                return $service->search(new SearchRequest($query, array('limit' => $limit)))->ids;
            },
            'render' => function(string $file, int $recordId, string $language) use (&$runner, $runtime): ?string {
                $runner = $runner ?? $this->smartyRunner($runtime);
                $result = $runner->run(array('file' => $file), array($recordId),
                    array('purpose' => 'render', 'mode' => 'html', 'language' => $language));
                return $result['error'] === null ? $result['output'] : null;
            },
            'generated' => (string)($this->reportEnvironment['generated'] ?? ''),
            'baseUrl' => $this->runtime->baseUrl,
            'database' => $this->runtime->databaseName
        ));
    }

    /** Values of the website renderer: database, base URL, CMS code exception. */
    private function websiteEnvironment(): array
    {
        return array(
            'database' => $this->runtime->databaseName,
            'baseUrl' => $this->runtime->baseUrl,
            'javaScriptAllowed' => $this->javaScriptAllowed()
        );
    }

    /** Create the planner used by the report background jobs. */
    public function reportJobPlanner(
        ReportRendererInterface $renderer,
        ReportRecordWriterInterface $writer
    ): ReportJobPlanner
    {
        return new ReportJobPlanner(
            $this->reportService($renderer, $writer),
            $this->reportRepository(),
            $this->reportPolicy(),
            $this->database,
            $this->runtime,
            $this->codes,
            new ReportOutputStore((string)($this->reportEnvironment['generated'] ?? ''))
        );
    }

    /**
     * Create the background job runner with the given job types.
     *
     * @param array<int,JobHandlerInterface> $handlers
     */
    public function jobRunner(array $handlers): JobRunner
    {
        $database = $this->database;
        return new JobRunner(
            new JobStore((string)($this->reportEnvironment['jobs'] ?? '')),
            $this->runtime,
            $handlers,
            $this->reportPolicy()->maxJobsPerDatabase(),
            static function(int $connectionId) use ($database): bool {
                return $database instanceof MysqlDatabase && $database->killQuery($connectionId);
            }
        );
    }

    /**
     * Create the background jobs controller (/api/{db}/jobs).
     *
     * @param array<int,JobHandlerInterface> $handlers
     */
    public function jobController(array $handlers): JobController
    {
        return new JobController($this->jobRunner($handlers), $this->runtime);
    }

    /**
     * Renderer of the new API: the srv Smarty engine. The legacy renderer given
     * by the caller (hserv) only converts templates on import/export
     * (ReportTemplateMgr is not ported).
     *
     * @param ReportRendererInterface $legacy Legacy renderer.
     * @param string|null $engine "legacy" runs the legacy engine instead (comparison tests only).
     */
    public function reportRenderer(ReportRendererInterface $legacy, ?string $engine = null): ReportRendererInterface
    {
        return $engine === 'legacy'
            ? $legacy
            : new SrvSmartyRenderer($this->smartyRunner(), $legacy);
    }

    /**
     * Background job types of reports: report-preview and report-generate.
     *
     * @return array<int,JobHandlerInterface>
     */
    public function reportJobHandlers(ReportRendererInterface $renderer, ReportRecordWriterInterface $writer): array
    {
        $planner = $this->reportJobPlanner($renderer, $writer);
        return array(
            new ReportPreviewJob($planner, $renderer),
            new ReportGenerateJob($planner, $renderer, $this->runtime->userId)
        );
    }

    /**
     * Background job type of record export (plan 13): export.
     *
     * @return array<int,JobHandlerInterface>
     */
    public function exportJobHandlers(): array
    {
        $planner = new ExportPlanner(
            $this->database,
            $this->runtime,
            new ExportSettings((array)($this->reportEnvironment['exportSettings'] ?? array())),
            $this->visibleIdsFilter()
        );
        $service = new ExportService($this->database, $this->runtime, $planner, array(
            'date' => $this->codes->id('DT_DATE'),
            'start' => $this->codes->id('DT_START_DATE'),
            'end' => $this->codes->id('DT_END_DATE'),
            'relationType' => $this->codes->id('DT_RELATION_TYPE')
        ));
        return array(new ExportJob($service, function(): int { return $this->connectionId(); }));
    }

    /**
     * Job type "record-action" (Explorer Actions tool, plan 33): field values, ownership,
     * titles, calculated fields and delete over a set of records. Limits: maxRecords and
     * timeLimit of the export settings; a delete of more than 10 records needs the server
     * password ($passwordForServerFunctions), half of the database only the database owner.
     *
     * @return array<int,JobHandlerInterface>
     */
    public function recordActionJobHandlers(): array
    {
        $settings = new ExportSettings((array)($this->reportEnvironment['exportSettings'] ?? array()));
        return array(new RecordActionJob(
            function(): array {
                $parts = $this->recordWriteParts();
                return array('save' => $parts['save'], 'delete' => $parts['delete']);
            },
            DefinitionLookup::shared($this->database),
            RecordRepository::shared($this->database),
            new RecordScope($this->database, $this->runtime),
            new DeleteGuard(DeleteGuard::serverPassword($this->serverFunctionsPassword)),
            $this->runtime->isDbOwner,
            $settings->maxRecords(),
            $settings->timeLimitSeconds(),
            function(): int { return $this->connectionId(); }
        ));
    }

    /** Template runner of the srv Smarty engine. */
    public function smartyRunner(?RuntimeContext $rights = null): SmartyTemplateRunner
    {
        $values = $this->reportEnvironment['engine'] ?? array();
        if(is_callable($values)){
            $values = call_user_func($values);
            $this->reportEnvironment['engine'] = $values;
        }
        $values = is_array($values) ? $values : array();
        if(empty($values['templateDir'])){
            $values['templateDir'] = (string)($this->reportEnvironment['templates'] ?? '');
        }
        $database = $this->database;
        $runtime = $rights ?? $this->runtime;
        $visibleIds = $this->visibleIdsFilter($runtime);
        $search = static function(string $query) use ($database, $runtime): array {
            $builder = new QueryBuilder($database);
            $decoded = json_decode($query, true);
            $request = is_array($decoded) ? $decoded : $builder->normalize($query);
            if(!is_array($request)){ return array(); }
            $service = new RecordSearchService($database, $runtime, $builder);
            return array_map('intval', $service->search(new SearchRequest($request, array('limit' => 100000)))->ids);
        };
        $codes = array();
        foreach(array('RT_RELATION', 'RT_CMS_PAGE', 'DT_RELATION_TYPE', 'DT_PRIMARY_RESOURCE', 'DT_TARGET_RESOURCE',
            'DT_SHORT_SUMMARY', 'DT_START_DATE', 'DT_END_DATE', 'DT_EXTENDED_DESCRIPTION', 'DT_PARENT_ENTITY') as $name){
            $codes[$name] = $this->codes->id($name);
        }
        return new SmartyTemplateRunner(
            new ReportEnvironment($values),
            $database,
            new RecordDataService($database, $runtime),
            $visibleIds,
            $search,
            $runtime->userId,
            $codes,
            $this->templateConstant()
        );
    }

    /**
     * `|constant` and `$heurist->constant()` of templates: RT_* / DT_* / TRM_* ids of this
     * database (SystemConstants), null for other names or a missing definition. Legacy
     * returned any defined PHP constant (2026-10-27).
     */
    private function templateConstant(): callable
    {
        $codes = $this->codes;
        return static function(string $name) use ($codes): ?int {
            if(!preg_match('/^(RT|DT|TRM)_[A-Z0-9_]+$/', $name)){ return null; }
            $id = $codes->id($name);
            return $id > 0 ? $id : null;
        };
    }

    /** Filter of record ids by the access rules of the current user (order kept). */
    private function visibleIdsFilter(?RuntimeContext $rights = null): callable
    {
        $records = RecordRepository::shared($this->database);
        $access = RecordAccess::fromRuntime($rights ?? $this->runtime);
        return static function(array $ids) use ($records, $access): array {
            return $records->visibleIds($ids, $access);
        };
    }

    /** Database connection id of the modern services (KILL QUERY on Stop). */
    public function connectionId(): int
    {
        return $this->database instanceof MysqlDatabase ? $this->database->connectionId() : 0;
    }

    private function reportService(ReportRendererInterface $renderer, ReportRecordWriterInterface $writer): ReportService
    {
        return new ReportService(
            $this->reportRepository(),
            new ReportTemplateStore((string)($this->reportEnvironment['templates'] ?? '')),
            $this->reportPolicy(),
            $renderer,
            $writer,
            $this->reportEnvironment['javaScriptAllowed'] ?? false,
            function(): RecordSaveService { return $this->recordWriteParts()['save']; },
            $this->codes
        );
    }

    private function reportRepository(): ReportRepository
    {
        return new ReportRepository($this->database, $this->runtime, $this->codes, $this->presentations);
    }

    private function reportPolicy(): ReportPolicy
    {
        return new ReportPolicy($this->runtime, (array)($this->reportEnvironment['settings'] ?? array()));
    }
}
