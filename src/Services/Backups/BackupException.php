<?php

namespace Creopse\Creopse\Services\Backups;

use RuntimeException;

/**
 * Why a backup could not be made or restored, with a code that the admin
 * panel translates.
 */
class BackupException extends RuntimeException
{
    public const ALREADY_RUNNING = 'already_running';

    public const INTERRUPTED = 'interrupted';

    public const NO_SPACE = 'no_space';

    public const NO_ZIP = 'no_zip';

    public const PUBLIC_DISK = 'public_disk';

    public const UNSUPPORTED_DATABASE = 'unsupported_database';

    public const INVALID_FILE = 'invalid_file';

    public const FAILED = 'failed';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
