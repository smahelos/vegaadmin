<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Support;

use App\Application\ReceivedDocument\DTO\ReceivedDocumentAttachmentDTO;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentAttachmentStorageInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentNotFoundException;
use App\Domain\Shared\File\DTO\IncomingFile;
use App\Domain\User\ValueObjects\UserId;

final class ReceivedDocumentAttachments
{
    public function __construct(private readonly ReceivedDocumentAttachmentStorageInterface $storage) {}

    /**
     * Stores the uploads in the owner's directory; when one fails, the ones stored before it are removed.
     *
     * @param  list<IncomingFile>  $uploads
     * @return list<string>
     */
    public function store(UserId $owner, array $uploads): array
    {
        $stored = [];
        $done = false;
        try {
            foreach ($uploads as $upload) {
                $stored[] = $this->storage->store($owner, $upload);
            }
            $done = true;
        } finally {
            if (!$done) {
                $this->delete($stored);
            }
        }

        return $stored;
    }

    /** @param list<string> $stored */
    public function delete(array $stored): void
    {
        foreach ($stored as $path) {
            $this->storage->delete($path);
        }
    }

    /** @throws ReceivedDocumentNotFoundException when the document has no attachment of that name, or an update removed its file meanwhile */
    public function read(ReceivedDocumentDTO $document, string $name): ReceivedDocumentAttachmentDTO
    {
        foreach ($document->attachments as $path) {
            if (basename($path) === $name) {
                $content = $this->storage->read($path)
                    ?? throw new ReceivedDocumentNotFoundException('Received document attachment file not found');

                return new ReceivedDocumentAttachmentDTO($name, $content);
            }
        }

        throw new ReceivedDocumentNotFoundException('Received document attachment not found');
    }
}
