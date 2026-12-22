<?php

/**
 * Cloud-side processing status of one transferred incremental snapshot
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Models;

use Duplicator\Package\Storage\UploadInfo;

/**
 * Tracks what Duplicator Cloud is doing with a snapshot once its transfer completed.
 *
 * A finished transfer only means the archive arrived: the cloud still has to process
 * it before the snapshot can anchor the next delta. This holds that post-transfer
 * state together with the polling bookkeeping that advances it.
 */
class RemoteSyncStatus
{
    /** @var string Nothing tracked: the snapshot never reached the cloud processing stage */
    public const STATE_NONE = '';

    /** @var string The cloud accepted the upload and queued it */
    public const STATE_QUEUED = 'queued';

    /** @var string The cloud is processing the upload */
    public const STATE_PROCESSING = 'processing';

    /** @var string The cloud finished processing successfully */
    public const STATE_COMPLETED = 'completed';

    /** @var string The cloud could not process the upload */
    public const STATE_FAILED = 'failed';

    /** @var string One of the STATE_* values */
    protected string $state = self::STATE_NONE;

    /** @var string Cloud upload UUID used to poll the processing status */
    protected string $uploadUuid = '';

    /** @var ?int Processing percent (0-99), null while unknown */
    protected ?int $percent = null;

    /** @var string Localized description of the processing work */
    protected string $message = '';

    /** @var int When the snapshot entered the queued state */
    protected int $queuedAt = 0;

    /** @var int When the processing status was last polled */
    protected int $lastPollAt = 0;

    /** @var int Consecutive polls the cloud had no record of the upload */
    protected int $notFoundCount = 0;

    /** @var ?int Bytes the cloud stores for the snapshot, null while it never reported one */
    protected ?int $storedSize = null;

    /** @var int When the stored size was flagged as one that can still grow, 0 while it is settled */
    protected int $storedSizeStaleAt = 0;

    /**
     * Get the current state, STATE_NONE when nothing is tracked
     *
     * @return string
     */
    public function getState(): string
    {
        return $this->state;
    }

    /**
     * Whether the cloud processing stage has been entered at all
     *
     * @return bool
     */
    public function isTracked(): bool
    {
        return $this->state !== self::STATE_NONE;
    }

    /**
     * True while the cloud still has to finish processing the snapshot
     *
     * @return bool
     */
    public function isPending(): bool
    {
        return in_array($this->state, [self::STATE_QUEUED, self::STATE_PROCESSING], true);
    }

    /**
     * Start tracking the cloud-side processing of a transferred snapshot
     *
     * @param string $uploadUuid Cloud upload UUID to poll
     *
     * @return void
     */
    public function start(string $uploadUuid): void
    {
        $this->state      = self::STATE_QUEUED;
        $this->uploadUuid = $uploadUuid;
        $this->queuedAt   = time();
    }

    /**
     * Record the upload UUID the transfer is currently exposing.
     *
     * The transfer-wide data is rebuilt on every request and the per-file copy is
     * cleared when a file finishes, so a transfer spanning requests stops exposing
     * the UUID before it completes. Calling this while it is still visible keeps it
     * available for the completion.
     *
     * @param UploadInfo $uploadInfo The cloud upload info
     *
     * @return bool True when the stored value changed and the snapshot needs saving
     */
    public function rememberUploadUuid(UploadInfo $uploadInfo): bool
    {
        $uuid = $uploadInfo->generalExtraData['UploadUuid'] ?? ($uploadInfo->copyExtraData['UploadUuid'] ?? '');
        if (!is_string($uuid) || $uuid === '' || $this->uploadUuid === $uuid) {
            return false;
        }

        $this->uploadUuid = $uuid;

        return true;
    }

    /**
     * Record the progress the cloud reported for a snapshot it is processing
     *
     * @param ?int   $percent Percent done (0-99), null while unknown
     * @param string $message Localized description of the work
     *
     * @return void
     */
    public function setProgress(?int $percent, string $message): void
    {
        $this->state   = self::STATE_PROCESSING;
        $this->percent = $percent;
        $this->message = $message;
    }

    /**
     * Mark the cloud-side processing as finished successfully.
     *
     * The stored size is left alone: it outlives the processing state.
     *
     * @return void
     */
    public function complete(): void
    {
        $this->state   = self::STATE_COMPLETED;
        $this->percent = null;
        $this->message = '';
    }

    /**
     * Mark the cloud-side processing as failed
     *
     * @param string $message Reason the cloud could not process the snapshot
     *
     * @return void
     */
    public function fail(string $message): void
    {
        $this->state   = self::STATE_FAILED;
        $this->percent = null;
        $this->message = $message;
    }

    /**
     * Get the cloud upload UUID to poll, '' when none was recorded
     *
     * @return string
     */
    public function getUploadUuid(): string
    {
        return $this->uploadUuid;
    }

    /**
     * Get the processing percent, null while unknown
     *
     * @return ?int
     */
    public function getPercent(): ?int
    {
        return $this->percent;
    }

    /**
     * Get the localized description of the processing work
     *
     * @return string
     */
    public function getMessage(): string
    {
        return $this->message;
    }

    /**
     * Get when the snapshot entered the queued state
     *
     * @return int
     */
    public function getQueuedAt(): int
    {
        return $this->queuedAt;
    }

    /**
     * Get when the processing status was last polled
     *
     * @return int
     */
    public function getLastPollAt(): int
    {
        return $this->lastPollAt;
    }

    /**
     * Stamp the moment a processing poll was attempted
     *
     * @return void
     */
    public function touchPoll(): void
    {
        $this->lastPollAt = time();
    }

    /**
     * Count a poll the cloud had no record of the upload for
     *
     * @return int The updated consecutive not-found count
     */
    public function incrementNotFound(): int
    {
        return ++$this->notFoundCount;
    }

    /**
     * Clear the consecutive not-found count after a poll the cloud answered
     *
     * @return void
     */
    public function resetNotFound(): void
    {
        $this->notFoundCount = 0;
    }

    /**
     * Get the bytes the cloud stores for the snapshot, null while it never
     * reported one
     *
     * @return ?int
     */
    public function getStoredSize(): ?int
    {
        return $this->storedSize;
    }

    /**
     * Record the bytes the cloud reported for the snapshot
     *
     * @param int $storedSize Stored bytes
     *
     * @return void
     */
    public function setStoredSize(int $storedSize): void
    {
        $this->storedSize = $storedSize;
    }

    /**
     * Whether the recorded stored size can still grow
     *
     * @return bool
     */
    public function isStoredSizeStale(): bool
    {
        return $this->storedSizeStaleAt > 0;
    }

    /**
     * Get when the stored size was flagged, 0 while it is settled
     *
     * @return int
     */
    public function getStoredSizeStaleAt(): int
    {
        return $this->storedSizeStaleAt;
    }

    /**
     * Flag the recorded stored size as one the cloud can still grow.
     *
     * Re-flagging keeps the first stamp, so repeated trims cannot push the
     * give-up deadline back indefinitely.
     *
     * @return void
     */
    public function markStoredSizeStale(): void
    {
        if ($this->storedSizeStaleAt === 0) {
            $this->storedSizeStaleAt = time();
        }
    }

    /**
     * Accept the recorded stored size as the final one
     *
     * @return void
     */
    public function clearStoredSizeStale(): void
    {
        $this->storedSizeStaleAt = 0;
    }
}
