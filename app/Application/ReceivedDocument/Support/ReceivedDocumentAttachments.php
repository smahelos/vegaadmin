<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Support;

use App\Application\ReceivedDocument\DTO\ReceivedDocumentAttachmentDTO;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentAttachmentStorageInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentNotFoundException;
use App\Domain\User\ValueObjects\UserId;

final class ReceivedDocumentAttachments
{
    public function __construct(private readonly ReceivedDocumentAttachmentStorageInterface $storage) {}

    /**
     * The callback commits the received document before the removed files are deleted. On failure only the new uploads are removed.
     *
     * @template T
     *
     * @param  list<string>  $stored
     * @param  callable(callable(): list<string>): T  $save
     * @return T
     */
    public function saveWithAttachments(
        UserId $owner,
        array $stored,
        ReceivedDocumentWriteData $data,
        callable $save,
    ): mixed {
        $removed = array_values(
            array_intersect($stored, $data->removedAttachments),
        );
        $attachments = array_values(
            array_diff($stored, $removed),
        );
        $uploaded = [];
        $saved = false;
        try {
            $result = $save(
                function () use ($owner, $data, $attachments, &$uploaded): array {
                    foreach ($data->uploads as $upload) {
                        $uploaded[] = $this->storage->store($owner, $upload);
                    }

                    return [...$attachments, ...$uploaded];
                },
            );
            $saved = true;
        } finally {
            foreach ($saved ? $removed : $uploaded as $path) {
                $this->storage->delete($path);
            }
        }

        return $result;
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
