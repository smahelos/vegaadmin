<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Storage\ReceivedDocument;

use App\Domain\Shared\File\DTO\IncomingFile;
use App\Domain\User\ValueObjects\UserId;
use App\Infrastructure\Storage\ReceivedDocument\PrivateReceivedDocumentAttachmentStorage;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class PrivateReceivedDocumentAttachmentStorageTest extends TestCase
{
    #[Test]
    public function names_the_file_by_the_extension_the_request_validation_accepts(): void
    {
        Storage::fake('documents');
        $storage = new PrivateReceivedDocumentAttachmentStorage;
        $owner = new UserId(7);

        $pdfAlias = $storage->store(
            $owner,
            $this->file('application/x-pdf'),
        );
        $jpeg = $storage->store(
            $owner,
            $this->file('image/jpeg'),
        );

        $this->assertMatchesRegularExpression('~^7/received-documents/[0-9a-f-]{36}\.pdf$~', $pdfAlias);
        $this->assertStringEndsWith('.jpg', $jpeg);
        $this->expectException(RuntimeException::class);
        $storage->store(
            $owner,
            $this->file('text/html'),
        );
    }

    #[Test]
    public function deletes_only_paths_of_received_document_attachments(): void
    {
        Storage::fake('documents');
        $disk = Storage::disk('documents');
        $attachment = '7/received-documents/1b4e28ba-2fa1-11d2-883f-0016d3cca427.pdf';
        $invoicePdf = '7/15.pdf';
        $traversal = '7/received-documents/../15.pdf';
        $disk->put($attachment, 'receipt');
        $disk->put($invoicePdf, 'invoice');
        $storage = new PrivateReceivedDocumentAttachmentStorage;

        $storage->delete($invoicePdf);
        $storage->delete($traversal);
        $storage->delete($attachment);

        $disk->assertExists($invoicePdf);
        $disk->assertMissing($attachment);
    }

    private function file(string $mime): IncomingFile
    {
        return new IncomingFile(
            originalName: 'receipt',
            extension: '',
            mime: $mime,
            sizeBytes: 7,
            path: __FILE__,
        );
    }
}
