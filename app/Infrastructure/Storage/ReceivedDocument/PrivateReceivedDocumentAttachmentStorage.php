<?php

declare(strict_types=1);

namespace App\Infrastructure\Storage\ReceivedDocument;

use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentAttachmentStorageInterface;
use App\Domain\Shared\File\DTO\IncomingFile;
use App\Domain\User\ValueObjects\UserId;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Mime\MimeTypes;

final class PrivateReceivedDocumentAttachmentStorage implements ReceivedDocumentAttachmentStorageInterface
{
    private const DISK = 'documents';

    // The disk also holds the PDFs of issued invoices, so only paths of this shape are ever deleted
    private const PATH_PATTERN = '~^\d+/received-documents/[0-9a-f-]{36}\.(pdf|jpg|png)$~';

    // The extensions Admin\ReceivedDocumentRequest accepts, resolved from the MIME type the same way as its mimes rule
    private const EXTENSIONS = [
        'pdf',
        'jpg',
        'png',
    ];

    public function store(UserId $owner, IncomingFile $file): string
    {
        $mimeTypes = MimeTypes::getDefault();
        $extension = $mimeTypes->getExtensions($file->mime)[0] ?? null;
        if (
            !in_array(
                $extension,
                self::EXTENSIONS,
                true,
            )
        ) {
            throw new RuntimeException('The attachment type is not allowed');
        }

        $uuid = Str::uuid();
        $path = $owner->value . '/received-documents/' . $uuid->toString() . '.' . $extension;
        $content = file_get_contents($file->path);
        $disk = Storage::disk(self::DISK);
        if ($content === false || !$disk->put($path, $content)) {
            // A failed write can leave a truncated file behind
            $disk->delete($path);

            throw new RuntimeException('The attachment could not be stored');
        }

        return $path;
    }

    public function read(string $path): ?string
    {
        $disk = Storage::disk(self::DISK);

        return $disk->get($path);
    }

    public function delete(string $path): void
    {
        if (preg_match(self::PATH_PATTERN, $path) === 1) {
            $disk = Storage::disk(self::DISK);
            $disk->delete($path);
        }
    }
}
