<?php

/**
 * WP-CLI backup subcommands
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\WpCliAddon\Commands;

use Duplicator\Addons\WpCliAddon\Utils\CliOutput;
use Duplicator\Addons\WpCliAddon\Utils\StderrLogger;
use Duplicator\Addons\WpCliAddon\Core\DuplicatorCli;
use Duplicator\Addons\WpCliAddon\Core\LicenseWpCli;
use Duplicator\Core\Models\Api\ApiField;
use Duplicator\Core\Options\Rules\ArchiveEngineRule;
use Duplicator\Core\Options\Rules\CompressionRule;
use Duplicator\Core\Options\Rules\DbDumpEngineRule;
use Duplicator\Package\Archive\PackageArchive;
use Duplicator\Package\BackupRequestService;
use Duplicator\Package\ProtectionStatus;
use Duplicator\Addons\WpCliAddon\Package\BackupBuild;
use Duplicator\Libs\Snap\SnapWP;
use Duplicator\Models\FixesEntity;
use Duplicator\Models\Storages\StoragesUtil;
use Duplicator\Models\TemplateEntity;
use Duplicator\Package\AbstractPackage;
use Duplicator\Package\AutoTune\AutoTuneSessionEntity;
use Duplicator\Package\DupPackage;
use Duplicator\Package\PackageExecutionInfo;
use Duplicator\Package\PackageUtils;
use Duplicator\Package\Storage\Status\StatusChecker;
use Duplicator\Package\TemporaryPackageUtils;
use Duplicator\Utils\Lock\LockUtil;
use Duplicator\Utils\Logging\DupLog;
use Error;
use Exception;
use WP_CLI;

use function WP_CLI\Utils\format_items;

/**
 * Manage Duplicator Backups: list, inspect, log, queue, build, cancel, transfer, delete, clean up, check storages and protection,
 * explain how to install one.
 */
class BackupCommand
{
    /** @var string Requester of WP-CLI Backups and channel of the activity log events of every command */
    const REQUESTER = 'WP-CLI';

    const STORAGES_UPDATE_MIN_INTERVAL = 10;

    private BackupRequestService $service;

    private ProtectionStatus $protectionStatus;

    /** @var array<string,ApiField> Request options add-ons offer, by input name */
    private array $options = [];

    /**
     * @param BackupRequestService $service          Backup request service
     * @param ProtectionStatus     $protectionStatus Protection verdict
     */
    public function __construct(BackupRequestService $service, ProtectionStatus $protectionStatus)
    {
        $this->service          = $service;
        $this->protectionStatus = $protectionStatus;
    }

    /**
     * List the most recent Backups.
     *
     * ## OPTIONS
     *
     * [--limit=<n>]
     * : Maximum number of Backups to list, at most 100.
     *
     * [--status=<status>]
     * : Only the Backups with this status: queued, running, cancelling, cancelled, failed or complete.
     *
     * [--type=<type>]
     * : Type of Backups to list: standard (default) or a type an add-on adds, such as incremental.
     *
     * [--format=<format>]
     * : Output format, table or json. Default table.
     *
     * ## EXAMPLES
     *
     *     wp duplicator backup list
     *     wp duplicator backup list --limit=5 --format=json
     *     wp duplicator backup list --status=failed
     *     wp duplicator backup list --type=incremental
     *
     * @subcommand list
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function listBackups($args, $assocArgs = []): void
    {
        $format = CliOutput::getFormat($assocArgs);
        $rows   = $this->service->listBackups(
            (int) ($assocArgs['limit'] ?? BackupRequestService::LIST_LIMIT),
            (string) ($assocArgs['status'] ?? ''),
            (string) ($assocArgs['type'] ?? BackupRequestService::LIST_TYPE_STANDARD)
        );
        if (is_wp_error($rows)) {
            WP_CLI::error($rows->get_error_message());
            return;
        }
        format_items(
            $format,
            $rows,
            [
                'id',
                'name',
                'created',
                'status',
                'size',
            ]
        );
    }

    /**
     * Show the state of a Backup.
     *
     * ## OPTIONS
     *
     * <id>
     * : The Backup id.
     *
     * [--format=<format>]
     * : Output format, table or json. Default table.
     *
     * ## EXAMPLES
     *
     *     wp duplicator backup get 12
     *     wp duplicator backup status 12 --format=json
     *
     * @alias status
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function get($args, $assocArgs = []): void
    {
        $id     = (int) ($args[0] ?? 0);
        $status = $this->service->getStatus($id);
        if (is_wp_error($status)) {
            WP_CLI::error($status->get_error_message());
        }

        $this->printRow(self::buildStatusRow($id, $status), CliOutput::getFormat($assocArgs));
    }

    /**
     * Register the queue subcommand with the options add-ons offer, such as --template_id, known once every add-on
     * initialized, so it is registered on init. Static, so WP-CLI does not list it as a subcommand.
     *
     * @param self $command The backup commands that run the queue subcommand
     *
     * @return void
     */
    public static function registerQueue(self $command): void
    {
        $command->options = $command->service->getRequestOptions();
        $synopsis         = [
            [
                'type'        => 'assoc',
                'name'        => 'scope',
                'optional'    => true,
                'description' => 'Make it the full backup of the template, all or database: its exclusions are removed and the scope '
                    . 'sets what it contains. Not passed, the template is used as it is.',
            ],
            [
                'type'        => 'assoc',
                'name'        => 'password',
                'optional'    => true,
                'description' => 'Protect the Backup with this installer password; a template that encrypts the archive keeps '
                    . 'encrypting it. Not passed, the template protection applies.',
            ],
            [
                'type'        => 'assoc',
                'name'        => 'storages',
                'optional'    => true,
                'description' => 'Comma-separated storage ids to keep the Backup in. Default the default local storage.',
            ],
            [
                'type'        => 'assoc',
                'name'        => 'reason',
                'optional'    => true,
                'description' => 'Why the Backup is created, stored as attribution.',
            ],
        ];
        foreach ($command->options as $name => $option) {
            $synopsis[] = [
                'type'        => 'assoc',
                'name'        => $name,
                'optional'    => true,
                'description' => $option->getDescription(),
            ];
        }

        WP_CLI::add_command(
            'duplicator backup queue',
            static function (array $args, array $assocArgs) use ($command): void {
                $command->runQueue($assocArgs);
            },
            LicenseWpCli::guard([
                'shortdesc' => 'Queue a Backup built in the background by the site; returns at once with its id.',
                'synopsis'  => $synopsis,
            ])
        );
    }

    /**
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    private function runQueue(array $assocArgs): void
    {
        $id = $this->service->request(
            self::REQUESTER,
            (string) ($assocArgs['reason'] ?? ''),
            (isset($assocArgs['scope']) ? (string) $assocArgs['scope'] : null),
            DuplicatorCli::EXECUTION_TYPE_WP_CLI,
            (isset($this->options[BackupRequestService::OPTION_TEMPLATE_ID])
                ? self::parsePositiveId($assocArgs, BackupRequestService::OPTION_TEMPLATE_ID, 'template')
                : 0),
            self::parseStorageIds((string) ($assocArgs['storages'] ?? '')),
            (string) ($assocArgs['password'] ?? '')
        );
        if (is_wp_error($id)) {
            WP_CLI::error($id->get_error_message());
        }

        WP_CLI::success("Backup queued with id {$id}. Check its progress with: wp duplicator backup get {$id}");
    }

    /**
     * Deprecated: use wp duplicator backup queue.
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function create($args, $assocArgs = []): void
    {
        WP_CLI::warning('wp duplicator backup create is deprecated, use wp duplicator backup queue.');
        $this->runQueue($assocArgs);
    }

    /**
     * Delete a Backup and its files on this server, without confirmation. Copies on remote storages are kept.
     *
     * ## OPTIONS
     *
     * <id>
     * : The Backup id.
     *
     * ## EXAMPLES
     *
     *     wp duplicator backup delete 12
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function delete($args, $assocArgs = []): void
    {
        $result = $this->service->delete((int) ($args[0] ?? 0));
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
            return;
        }
        WP_CLI::success($result['message']);
    }

    /**
     * Stop a queued or running Backup, or its transfer, without confirmation; the partial Backup is discarded.
     *
     * ## OPTIONS
     *
     * <id>
     * : The Backup id.
     *
     * ## EXAMPLES
     *
     *     wp duplicator backup cancel 12
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function cancel($args, $assocArgs = []): void
    {
        $result = $this->service->cancel((int) ($args[0] ?? 0));
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
            return;
        }
        WP_CLI::success($result['message']);
    }

    /**
     * Print the build log of a Backup; redirect it to save it to a file.
     *
     * ## OPTIONS
     *
     * <id>
     * : The Backup id.
     *
     * [--format=<format>]
     * : Output format: text (the log as it is, the default) or json.
     *
     * ## EXAMPLES
     *
     *     wp duplicator backup log 12
     *     wp duplicator backup log 12 > backup-12.log
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function log($args, $assocArgs = []): void
    {
        $format = (string) ($assocArgs['format'] ?? 'text');
        if (!in_array($format, ['text', 'json'], true)) {
            WP_CLI::error('The format must be text or json.');
        }

        $result = $this->service->getLog((int) ($args[0] ?? 0));
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
            return;
        }
        if ($format === 'json') {
            WP_CLI::line((string) wp_json_encode($result));
            return;
        }
        if ($result['message'] !== '') {
            WP_CLI::warning($result['message']);
        }
        WP_CLI::line($result['log']);
    }

    /**
     * Explain how a Backup is installed.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format: text (the default) or json.
     *
     * ## EXAMPLES
     *
     *     wp duplicator backup install-guide
     *
     * @subcommand install-guide
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function installGuide($args, $assocArgs = []): void
    {
        $format = (string) ($assocArgs['format'] ?? 'text');
        if (!in_array($format, ['text', 'json'], true)) {
            WP_CLI::error('The format must be text or json.');
        }

        $result = $this->service->getInstallGuide();
        WP_CLI::line($format === 'json' ? (string) wp_json_encode($result) : $result['instructions']);
    }

    /**
     * Build a Backup in the shell process and wait until it is complete.
     *
     * ## OPTIONS
     *
     * [--template=<id>]
     * : The template to build with. Default the default template.
     *
     * [--dir=<path>]
     * : Copy the archive and the installer to this existing, writable folder after the build.
     *
     * [--delete]
     * : Delete the Backup at the end.
     *
     * [--phpzip]
     * : Build the archive with ZipArchive instead of shell zip.
     *
     * [--duparchive]
     * : Build the archive with DupArchive instead of shell zip.
     *
     * [--phpsqldump]
     * : No effect: the database is exported with mysqldump.
     *
     * [--format=<format>]
     * : Output format, table or json. Default table, the progress messages; json prints only the built Backup
     * as backup get does, the progress messages going to standard error. json can't be used with --delete.
     *
     * ## EXAMPLES
     *
     *     wp duplicator backup build
     *     wp duplicator backup build --template=3 --dir=/backups --delete
     *     wp duplicator backup build --format=json
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function build($args, $assocArgs = []): void
    {
        $format = CliOutput::getFormat($assocArgs);
        unset($assocArgs['format']);
        if ($format !== 'json') {
            self::runBuild($args, $assocArgs);
            return;
        }
        if (!empty($assocArgs['delete'])) {
            WP_CLI::error('--format=json prints the built Backup, so it can\'t be used with --delete.');
        }

        WP_CLI::set_logger(new StderrLogger(false));
        $id     = self::runBuild($args, $assocArgs);
        $status = $this->service->getStatus($id);
        if (is_wp_error($status)) {
            WP_CLI::error($status->get_error_message());
        }
        $this->printRow(self::buildStatusRow($id, $status), $format);
    }

    /**
     * Delete every Backup with its files in the default local storage, and the temporary files, without confirmation.
     *
     * ## EXAMPLES
     *
     *     wp duplicator backup cleanup
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function cleanup($args, $assocArgs = []): void
    {
        self::runCleanup();
    }

    /**
     * Check that the finished Backups are still in their storages, contacting each storage, and record a missing copy.
     *
     * ## OPTIONS
     *
     * [--minInterval=<seconds>]
     * : Skip the Backups checked or changed more recently than this. A short default applies; a lower value is raised to the minimum.
     *
     * [--delete]
     * : Then delete the finished Backups left without a copy in any storage.
     *
     * ## EXAMPLES
     *
     *     wp duplicator backup storages-update
     *     wp duplicator backup storages-update --minInterval=30 --delete
     *
     * @subcommand storages-update
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function storagesUpdate($args, $assocArgs = []): void
    {
        self::runStoragesUpdate($assocArgs);
    }

    /**
     * Copy a complete Backup between the default local storage and another storage, either way.
     *
     * ## OPTIONS
     *
     * <id>
     * : The Backup id.
     *
     * --from=<id>
     * : The storage that holds the Backup.
     *
     * --to=<id>
     * : The storage to copy it to. One of --from and --to is the default local storage.
     *
     * ## EXAMPLES
     *
     *     wp duplicator backup transfer 12 --from=1 --to=3
     *     wp duplicator backup transfer 12 --from=3 --to=1
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function transfer($args, $assocArgs = []): void
    {
        $id     = (int) ($args[0] ?? 0);
        $result = $this->service->transfer(
            $id,
            self::parsePositiveId($assocArgs, 'from', 'storage'),
            self::parsePositiveId($assocArgs, 'to', 'storage')
        );
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }

        WP_CLI::success("Transfer of Backup {$id} started. Check its progress with: wp duplicator backup get {$id}");
    }

    /**
     * Report whether the site is protected: a recent Backup with a finished copy on remote storage.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format, table or json. Default table.
     *
     * ## EXAMPLES
     *
     *     wp duplicator backup protection-status
     *     wp duplicator backup protection-status --format=json
     *
     * @subcommand protection-status
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function showProtectionStatus($args, $assocArgs = []): void
    {
        $format = CliOutput::getFormat($assocArgs);
        $this->printRow($this->protectionStatus->get(), $format);
    }

    /**
     * Build the output row of a Backup status; can_proceed is an API-request flag and is left out.
     *
     * @param int                  $id     Backup id
     * @param array<string, mixed> $status Output of BackupRequestService::getStatus()
     *
     * @return array<string, mixed>
     */
    public static function buildStatusRow(int $id, array $status): array
    {
        unset($status['can_proceed']);
        return ['id' => $id] + $status;
    }

    /**
     * Parse an id option, stopping the command on a value that is not a positive integer.
     *
     * @param array<string,scalar> $assocArgs Command options
     * @param string               $option    Option name
     * @param string               $item      What the id names, for the error
     *
     * @return int The id, 0 when not passed
     */
    private static function parsePositiveId(array $assocArgs, string $option, string $item): int
    {
        if (!isset($assocArgs[$option])) {
            return 0;
        }
        $value = trim((string) $assocArgs[$option]);
        if (preg_match('/^[1-9]\d*$/', $value) !== 1) {
            WP_CLI::error("Invalid {$item} id: '{$value}'.");
        }
        return (int) $value;
    }

    /**
     * Parse a comma-separated storage id list, stopping the command on an entry that is not a positive integer.
     *
     * @param string $list Comma-separated ids
     *
     * @return int[]
     */
    public static function parseStorageIds(string $list): array
    {
        if (trim($list) === '') {
            return [];
        }

        $ids = [];
        foreach (explode(',', $list) as $item) {
            $item = trim($item);
            if (preg_match('/^[1-9]\d*$/', $item) !== 1) {
                WP_CLI::error("Invalid storage id: '{$item}'.");
            }
            $ids[] = (int) $item;
        }
        return $ids;
    }

    /**
     * Print one result as a single table row, nested values as JSON text, or as one JSON line.
     *
     * @param array<string, mixed> $row    Result
     * @param string               $format One of CliOutput::FORMATS
     *
     * @return void
     */
    private function printRow(array $row, string $format): void
    {
        if ($format === 'json') {
            WP_CLI::line((string) wp_json_encode($row));
            return;
        }

        $flat = array_map(fn($value) => is_array($value) ? (string) wp_json_encode($value) : $value, $row);
        format_items($format, [$flat], array_keys($flat));
    }

    /**
     * Check that the finished Backups are still in their storages, recording a missing copy
     *
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public static function runStoragesUpdate(array $assocArgs = []): void
    {
        try {
            WP_CLI::log('Starting remote backup status check...');
            $minInterval = max(self::STORAGES_UPDATE_MIN_INTERVAL, (int) ($assocArgs['minInterval'] ?? StatusChecker::MIN_INTERVAL_WP_CLI));
            $delete      = isset($assocArgs['delete']) && (bool)$assocArgs['delete'];
            WP_CLI::log('Skipping backups checked in the last ' . $minInterval . ' seconds');
            if ($delete) {
                WP_CLI::log('Deleting backups that don\'t have at least one storage or error status...');
            }

            $totalProcessed = 0;
            do {
                if (($processed = StatusChecker::processNextChunk($minInterval)) < 0) {
                    throw new Exception('Failed to process next chunk');
                }
                WP_CLI::log('Processing ... total processed ' . $totalProcessed);
                $totalProcessed += $processed;
            } while ($processed > 0);

            WP_CLI::success(sprintf('Successfully checked %d backups.', $totalProcessed));

            if ($delete) {
                WP_CLI::log('Deleting backups that don\'t have at least one storage or error status...');
                $totalDeleted = 0;
                do {
                    $deleted       = PackageUtils::bulkDeletePackageWithoutStoragesChunk();
                    $totalDeleted += $deleted;
                    WP_CLI::log('Deleting ... total deleted ' . $totalDeleted);
                } while ($deleted > 0);
                WP_CLI::success(sprintf('Successfully deleted %d backups that don\'t have at least one storage or error status.', $totalDeleted));
            }
        } catch (Exception | Error $e) {
            WP_CLI::error($e->getMessage());
        }
    }

    /**
     * Build a Backup in the shell process and wait until it is complete
     *
     * @param scalar[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return int Id of the built Backup; a failure ends the command
     */
    public static function runBuild(array $args, array $assocArgs = []): int
    {
        $packageId = 0;
        try {
            $failed = false;
            WP_CLI::debug("Excecute Backup Build");
            DupLog::trace('WP-CLI: Backup Build Command');
            $assocArgs = wp_parse_args(
                $assocArgs,
                [
                    'phpsqldump' => false, // Not implemented yet
                    'phpzip'     => false, // If true use php zip instead shell zip, default false and use shell zip
                    'duparchive' => false, // If true use dup archive engine, default false and use shell zip
                    'template'   => 0, // The template id to use, if not specified the default template will be used
                    'dir'        => '', // The directory to copy the backup to, if not specified the backup will not be copied
                    'delete'     => false, // Delete the package after copying
                ]
            );
            // The option values are strings, or true for a flag without a value
            $assocArgs['dir'] = (string) $assocArgs['dir'];

            $tempalteId = $assocArgs['template'];

            if (!is_writable(DUPLICATOR_SSDIR_PATH_TMP)) {
                throw new Exception('Current user does not have permission to write to the Duplicator temporary directory');
            }

            if (strlen($assocArgs['dir']) > 0 && !is_dir($assocArgs['dir'])) {
                throw new Exception('The directory specified does not exist');
            }

            if (strlen($assocArgs['dir']) > 0 && !is_writable($assocArgs['dir'])) {
                throw new Exception('The directory specified is not writable');
            }

            if ($tempalteId == 0) {
                if (($template = TemplateEntity::getDefaultTemplate()) == null) {
                    throw new Exception('No default template found');
                }
            } else {
                if (($template = TemplateEntity::getById($tempalteId)) == null) {
                    throw new Exception("Template {$tempalteId} not found");
                }
            }

            $homePath = SnapWP::getHomePath();
            if (!is_dir($homePath) || chdir($homePath) == false) {
                throw new Exception("Failed to change directory to {$homePath}");
            }

            if (PackageUtils::isBackupCreationDisabledOnSite($siteMessage)) {
                throw new Exception((string) $siteMessage);
            }

            if (PackageUtils::isBackupCreationBlocked($blockMessage)) {
                throw new Exception((string) $blockMessage);
            }

            if (!LockUtil::lockProcessOrThrowWaiting()) {
                DupLog::trace("Process locked so skipping");
                throw new Exception("Another cron already running so skipping");
            }

            if ($assocArgs['phpzip']) {
                $archiveEngine = PackageArchive::BUILD_MODE_ZIP_ARCHIVE;
            } elseif ($assocArgs['duparchive']) {
                $archiveEngine = PackageArchive::BUILD_MODE_DUP_ARCHIVE;
            } else {
                $archiveEngine = PackageArchive::BUILD_MODE_SHELL_EXEC;
            }
            // The engines apply to this Backup only, the site's build settings are not changed;
            // an engine the server can't run is replaced by the first one it can
            $requestedEngines = [
                ArchiveEngineRule::OPTION_KEY => $archiveEngine,
                CompressionRule::OPTION_KEY   => true,
                DbDumpEngineRule::OPTION_KEY  => DbDumpEngineRule::VALUE_MYSQLDUMP,
            ];

            FixesEntity::getInstance()->clear();
            $package = new DupPackage(
                [StoragesUtil::getDefaultStorageId()],
                $template,
                new PackageExecutionInfo(DuplicatorCli::EXECUTION_TYPE_WP_CLI)
            );
            $package->save();
            $packageId = $package->getId();
            WP_CLI::success("Building Backup[{$packageId}] {$package->getName()} ...");

            DupLog::trace('WP-CLI: Backup Build Command: Start build');
            WP_CLI::debug("Run Process");

            do {
                BackupBuild::process($package, $requestedEngines, PackageArchive::ZIP_MODE_SINGLE_THREAD);
                WP_CLI::debug("Run build end Package status " . $package->getStatus());

                if ($package->getStatus() < AbstractPackage::STATUS_PRE_PROCESS) {
                    throw new Exception('Package status error: ' . $package->getStatus());
                }
            } while ($package->getStatus() < AbstractPackage::STATUS_COMPLETE);
            $package->save();

            if (!self::copyBuiltBackup($package, $assocArgs['dir'], (bool) $assocArgs['delete'])) {
                $failed = true;
            }
            WP_CLI::success("Backup {$package->getName()} Build Completed");
        } catch (Exception | Error $e) {
            WP_CLI::warning($e->getMessage());
            $failed = true;
        } finally {
            LockUtil::unlockProcess();
            DupLog::trace('WP-CLI: Backup Build Command end');
            DupLog::close();
        }

        if ($failed) {
            WP_CLI::error("Command Backup Build Failed");
        } else {
            WP_CLI::success("Command Backup Build Completed");
        }
        return $packageId;
    }

    /**
     * Copy the archive and the installer of a built Backup to a folder, then delete the Backup when requested and
     * every copy succeeded
     *
     * @param AbstractPackage $package   The built Backup
     * @param string          $targetDir Folder to copy the files to, empty to copy nothing
     * @param bool            $delete    Whether to delete the Backup
     *
     * @return bool false when a file could not be copied
     */
    public static function copyBuiltBackup(AbstractPackage $package, string $targetDir, bool $delete): bool
    {
        $failed = false;
        if (strlen($targetDir) > 0) {
            $backupFile    = $package->getLocalPackageFilePath(AbstractPackage::FILE_TYPE_ARCHIVE);
            $installerFile = $package->getLocalPackageFilePath(AbstractPackage::FILE_TYPE_INSTALLER);

            if (!file_exists($backupFile)) {
                WP_CLI::warning("Backup file not found: {$backupFile}");
                $failed = true;
            } else {
                $backupFileTarget = $targetDir . '/' . basename($backupFile);
                if (!copy($backupFile, $backupFileTarget)) {
                    WP_CLI::warning("Failed to copy backup file to {$backupFileTarget}");
                    $failed = true;
                }
            }

            if (!file_exists($installerFile)) {
                WP_CLI::warning("Installer file not found: {$installerFile}");
                $failed = true;
            } else {
                $installerFileTarget = $targetDir . '/' . basename($installerFile);
                if (!copy($installerFile, $installerFileTarget)) {
                    WP_CLI::warning("Failed to copy installer file to {$installerFileTarget}");
                    $failed = true;
                }
            }

            if (!$failed) {
                WP_CLI::success("Backup files copied to {$targetDir}");
            }
        }

        if ($delete) {
            if ($failed) {
                WP_CLI::warning("Backup {$package->getName()} not deleted because the copy failed");
            } else {
                $package->delete();
                WP_CLI::success("Backup {$package->getName()} Deleted");
            }
        }

        return !$failed;
    }

    /**
     * Remove every Backup with its local files, and the temporary files
     *
     * @return void
     */
    public static function runCleanup(): void
    {
        if (!LockUtil::lockProcess()) {
            WP_CLI::error('Build cleanup skipped because the Duplicator process lock is busy or unavailable.');
        }

        $failed = false;
        try {
            if (DupPackage::isPackageRunning()) {
                throw new Exception('Build cleanup skipped because a Backup is active.');
            }

            // Between AutoTune attempts no Backup is running, but force-deleting
            // the attempt Backups would corrupt the session.
            if (AutoTuneSessionEntity::getInstance()->isRunning()) {
                throw new Exception('Build cleanup skipped because an AutoTune session is running.');
            }

            foreach (DupPackage::getIdsByStatus() as $id) {
                // Deleted by id: a Backup whose data can't be loaded is deleted too.
                $package = DupPackage::getById($id);
                $name    = $package === false ? '' : ' ' . $package->getName();
                WP_CLI::line("Delete Backup[{$id}]{$name}");
                if (!DupPackage::forceDelete($id)) {
                    WP_CLI::warning("Failed to delete Backup[{$id}]");
                    $failed = true;
                }
            }

            TemporaryPackageUtils::deleteTemporaryPackage();

            foreach (PackageUtils::getOrphanedPackageFiles() as $filepath) {
                if (is_writable($filepath) && unlink($filepath)) {
                    WP_CLI::line("Delete Orphaned Backup File: {$filepath}");
                } else {
                    WP_CLI::warning("Failed to delete Orphaned Backup File: {$filepath}");
                    $failed = true;
                }
            }

            PackageUtils::tmpCleanup(true);
        } catch (Exception | Error $e) {
            WP_CLI::warning($e->getMessage());
            $failed = true;
        } finally {
            LockUtil::unlockProcess();
            DupLog::trace('WP-CLI: Backup Build Command end');
            DupLog::close();
        }

        if ($failed) {
            WP_CLI::error('Build Cleanup Failed');
        }
        WP_CLI::success("Build Cleanup Completed");
    }
}
