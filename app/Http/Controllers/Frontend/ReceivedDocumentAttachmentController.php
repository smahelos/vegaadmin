<?php

declare(strict_types=1);

namespace App\Http\Controllers\Frontend;

use App\Application\ReceivedDocument\Queries\GetReceivedDocumentAttachment;
use App\Application\Shared\UseCase\Actor;
use App\Application\Shared\UseCase\Contracts\AuthorizingUseCaseRunnerInterface;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\User\ValueObjects\UserId;
use App\Http\Controllers\Controller;
use App\Http\Support\AttachmentDownload;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

final class ReceivedDocumentAttachmentController extends Controller
{
    public function __construct(private readonly AuthorizingUseCaseRunnerInterface $useCases) {}

    public function download(
        string $locale,
        int $document,
        string $attachment,
    ): Response {
        $owner = UserId::fromInt((int) Auth::id());
        $file = $this->useCases->run(
            Actor::user($owner),
            new GetReceivedDocumentAttachment(
                $owner,
                ReceivedDocumentId::fromInt($document),
                $attachment,
            ),
        );

        return AttachmentDownload::response($file);
    }
}
