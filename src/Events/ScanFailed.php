<?php

namespace HomeSide\Vision\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Native\Mobile\Events\Contracts\DispatchableFromNative;

/**
 * Dispatched when a live or image scan cannot run.
 *
 * Payload: {id, reason}. Reasons: CAMERA_PERMISSION_DENIED,
 * CAMERA_UNAVAILABLE, BUSY, FILE_NOT_FOUND, UNREADABLE_IMAGE, ERROR.
 */
class ScanFailed implements DispatchableFromNative
{
    use Dispatchable, SerializesModels;

    public const CAMERA_PERMISSION_DENIED = 'CAMERA_PERMISSION_DENIED';

    public const CAMERA_UNAVAILABLE = 'CAMERA_UNAVAILABLE';

    public const BUSY = 'BUSY';

    public const FILE_NOT_FOUND = 'FILE_NOT_FOUND';

    public const UNREADABLE_IMAGE = 'UNREADABLE_IMAGE';

    public const ERROR = 'ERROR';

    public function __construct(
        public string $reason,
        public ?string $id = null,
    ) {}
}
