<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Application\ReceivedDocument\DTO\ReceivedDocumentAttachmentDTO;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\Mime\MimeTypes;

/** A file a user uploaded, always downloaded: the browser never renders it on the app's origin. */
final class AttachmentDownload
{
    public static function response(ReceivedDocumentAttachmentDTO $file): Response
    {
        $mimeTypes = MimeTypes::getDefault();
        $types = $mimeTypes->getMimeTypes(
            pathinfo($file->filename, PATHINFO_EXTENSION),
        );
        $disposition = HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            $file->filename,
        );

        return new Response(
            $file->content,
            200,
            [
                'Content-Type' => $types[0] ?? 'application/octet-stream',
                'Content-Disposition' => $disposition,
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
