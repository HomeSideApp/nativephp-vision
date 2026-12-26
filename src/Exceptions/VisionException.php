<?php

namespace HomeSide\Vision\Exceptions;

use RuntimeException;

/**
 * Raised when the PHP API is given arguments the native bridge cannot use.
 *
 * The error code is exposed as {@see $errorCode} (one of the constants
 * below) so callers can branch on it without parsing the message.
 */
class VisionException extends RuntimeException
{
    public const INVALID_ARGUMENTS = 'INVALID_ARGUMENTS';

    public const FILE_NOT_FOUND = 'FILE_NOT_FOUND';

    public function __construct(
        string $message,
        public readonly string $errorCode = self::INVALID_ARGUMENTS,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function invalidArguments(string $message): self
    {
        return new self($message, self::INVALID_ARGUMENTS);
    }

    public static function fileNotFound(string $path): self
    {
        return new self("File not found: {$path}", self::FILE_NOT_FOUND);
    }
}
