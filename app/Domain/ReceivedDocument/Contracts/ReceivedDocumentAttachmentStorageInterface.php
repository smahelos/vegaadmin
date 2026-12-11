<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Contracts;

use App\Domain\Shared\File\DTO\IncomingFile;
use App\Domain\User\ValueObjects\UserId;

/** The attachments of received documents, in the owner's directory on a disk outside the public root. */
interface ReceivedDocumentAttachmentStorageInterface
{
    /** @return string The stored path */
    public function store(UserId $owner, IncomingFile $file): string;

    /** Null when the file does not exist. */
    public function read(string $path): ?string;

    /** Deletes only a path this storage created; a missing file is no error. */
    public function delete(string $path): void;
}
