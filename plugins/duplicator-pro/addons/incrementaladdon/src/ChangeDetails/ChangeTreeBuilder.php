<?php

/**
 * Turns the manifest's flat relative paths into jsTree nodes
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\ChangeDetails;

use Duplicator\Libs\Snap\SnapString;

/**
 * Builds the fully-loaded node list the change-details modal hands to jsTree.
 *
 * The node shape follows what the scan step's tree emits (text carrying the size/nodes
 * spans, `type`, `state`, `children`, `li_attr`, `a_attr`) so the shared jstree snap
 * theme renders it identically. Unlike the scan tree this one is fully loaded: it
 * describes a recorded snapshot, not the live filesystem, so there is nothing to
 * lazy-load and no directory is ever stat'ed.
 */
final class ChangeTreeBuilder
{
    /** @var string CSS class prefix applied to a file node's LI per change status */
    private const NODE_CLASS_PREFIX = 'dupli-inc-node-';

    /** @var string CSS class added to the LI of a file under an unwatched path */
    private const NODE_CLASS_UNWATCHED = 'dupli-inc-node-unwatched';

    /** @var int Depth up to which folders render expanded */
    private const OPEN_UNTIL_DEPTH = 0;

    /**
     * Build the jsTree node list for a manifest's file section
     *
     * @param array<string,array<int,array<string,mixed>>> $filesByStatus Entries grouped by status
     * @param string                                       $emptyText     Text for the placeholder node
     *
     * @return array<int,array<string,mixed>> Top-level nodes, or a single info node when empty
     */
    public function build(array $filesByStatus, string $emptyText = ''): array
    {
        $entries = $this->flatten($filesByStatus);

        if (count($entries) === 0) {
            return [$this->buildInfoNode($emptyText)];
        }

        return $this->emitLevel($entries, 0);
    }

    /**
     * Flatten the per-status groups into one list of entries
     *
     * @param array<string,array<int,array<string,mixed>>> $filesByStatus Entries grouped by status
     *
     * @return array<int,array{path:string,status:string,size:int,mtime:int,watched:bool}>
     */
    private function flatten(array $filesByStatus): array
    {
        $entries = [];

        foreach ($filesByStatus as $status => $group) {
            if (!is_array($group)) {
                continue;
            }

            foreach ($group as $entry) {
                $path = trim((string) ($entry['path'] ?? ''), '/');
                if ($path === '') {
                    continue;
                }

                $entries[] = [
                    'path'    => $path,
                    'status'  => (string) $status,
                    'size'    => (int) ($entry['size'] ?? 0),
                    'mtime'   => (int) ($entry['mtime'] ?? 0),
                    'watched' => (bool) ($entry['watched'] ?? true),
                ];
            }
        }

        return $entries;
    }

    /**
     * Emit one directory level: folders first, then files, each sorted by name.
     *
     * Entry paths are relative to the level being emitted, so descending just means
     * stripping the leading segment — no tree of references to walk.
     *
     * @param array<int,array{path:string,status:string,size:int,mtime:int,watched:bool}> $entries Entries at this level
     * @param int                                                                         $depth   Current depth
     *
     * @return array<int,array<string,mixed>>
     */
    private function emitLevel(array $entries, int $depth): array
    {
        $dirs  = [];
        $files = [];

        foreach ($entries as $entry) {
            $separator = strpos($entry['path'], '/');

            if ($separator === false) {
                $files[$entry['path']] = $entry;
                continue;
            }

            $name          = substr($entry['path'], 0, $separator);
            $entry['path'] = substr($entry['path'], $separator + 1);
            if ($name === '' || $entry['path'] === '') {
                continue;
            }

            $dirs[$name][] = $entry;
        }

        ksort($dirs, SORT_NATURAL | SORT_FLAG_CASE);
        ksort($files, SORT_NATURAL | SORT_FLAG_CASE);

        $nodes = [];
        foreach ($dirs as $name => $children) {
            $nodes[] = $this->buildFolderNode((string) $name, $children, $depth);
        }
        foreach ($files as $name => $entry) {
            $nodes[] = $this->buildFileNode((string) $name, $entry);
        }

        return $nodes;
    }

    /**
     * Build a folder node, aggregating the size and file count of its subtree
     *
     * A folder counts as unwatched when nothing below it is watched.
     *
     * @param string                                                                      $name    Folder name
     * @param array<int,array{path:string,status:string,size:int,mtime:int,watched:bool}> $entries Entries below this folder
     * @param int                                                                         $depth   Current depth
     *
     * @return array<string,mixed>
     */
    private function buildFolderNode(string $name, array $entries, int $depth): array
    {
        $size    = 0;
        $watched = false;
        foreach ($entries as $entry) {
            $size   += $entry['size'];
            $watched = $watched || $entry['watched'];
        }

        return [
            'text'     => $this->buildNodeText($name, $size, count($entries), $watched),
            'type'     => 'folder',
            'state'    => [
                'opened'   => ($depth <= self::OPEN_UNTIL_DEPTH),
                'disabled' => false,
                'selected' => false,
            ],
            'children' => $this->emitLevel($entries, $depth + 1),
            'li_attr'  => ['class' => 'dupli-inc-node-folder'],
            'a_attr'   => [],
        ];
    }

    /**
     * Build a file node carrying its change status
     *
     * @param string                                                           $name Base file name
     * @param array{path:string,status:string,size:int,mtime:int,watched:bool} $info Recorded entry
     *
     * @return array<string,mixed>
     */
    private function buildFileNode(string $name, array $info): array
    {
        $status = $info['status'];
        $class  = self::NODE_CLASS_PREFIX . $status;
        $title  = self::getStatusLabel($status);
        if (!$info['watched']) {
            $class .= ' ' . self::NODE_CLASS_UNWATCHED;
            /* translators: %s: change status of the file, e.g. "Modified" */
            $title = sprintf(__('%s, unwatched', 'duplicator-pro'), $title);
        }

        return [
            'text'     => $this->buildNodeText($name, $info['size'], 0, $info['watched']),
            'type'     => 'file',
            'state'    => [
                'opened'   => false,
                'disabled' => false,
                'selected' => false,
            ],
            'children' => [],
            'li_attr'  => ['class' => $class],
            'a_attr'   => ['title' => $title],
        ];
    }

    /**
     * Placeholder node shown when a manifest recorded no file changes
     *
     * @param string $text Message to display
     *
     * @return array<string,mixed>
     */
    private function buildInfoNode(string $text): array
    {
        return [
            'text'  => $text,
            'type'  => 'info-text',
            'state' => [
                'opened'   => false,
                'disabled' => true,
                'selected' => false,
            ],
        ];
    }

    /**
     * Compose the node label, mirroring the scan tree's size/nodes columns
     *
     * @param string $name    Node name
     * @param int    $size    Size in bytes
     * @param int    $count   Descendant file count, 0 for a file node
     * @param bool   $watched Whether the node's changes can wake a backup
     *
     * @return string HTML-safe label with the two right-aligned columns
     */
    private function buildNodeText(string $name, int $size, int $count, bool $watched): string
    {
        $label = esc_html($name);
        if (!$watched) {
            $label = '<span class="dupli-inc-unwatched-tag">' . esc_html__('(not watched)', 'duplicator-pro') . '</span> ' . $label;
        }

        return $label
            . ' <span class="size">' . esc_html(SnapString::byteSize($size)) . '</span>'
            . ' <span class="nodes">' . ($count > 0 ? esc_html(number_format_i18n($count)) : '&nbsp;') . '</span>';
    }

    /**
     * Human label for a change status
     *
     * @param string $status One of the IncrementalChangeManifest::STATUS_* values
     *
     * @return string
     */
    public static function getStatusLabel(string $status): string
    {
        switch ($status) {
            case IncrementalChangeManifest::STATUS_ADDED:
                return __('Added', 'duplicator-pro');
            case IncrementalChangeManifest::STATUS_MODIFIED:
                return __('Modified', 'duplicator-pro');
            case IncrementalChangeManifest::STATUS_DELETED:
                return __('Deleted', 'duplicator-pro');
            default:
                return $status;
        }
    }
}
