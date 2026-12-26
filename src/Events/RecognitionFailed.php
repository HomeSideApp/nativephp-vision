<?php

namespace HomeSide\Vision\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Native\Mobile\Events\Contracts\DispatchableFromNative;

/**
 * Dispatched when Vision::recognizeText() cannot read the image.
 *
 * Payload: {id, reason}. Reasons: FILE_NOT_FOUND, UNREADABLE_IMAGE, BUSY,
 * ERROR.
 */
class RecognitionFailed implements DispatchableFromNative
{
    use Dispatchable, SerializesModels;

    public const FILE_NOT_FOUND = 'FILE_NOT_FOUND';

    public const UNREADABLE_IMAGE = 'UNREADABLE_IMAGE';

    public const BUSY = 'BUSY';

    public const ERROR = 'ERROR';

    public function __construct(
        public string $reason,
        public ?string $id = null,
    ) {}
}
