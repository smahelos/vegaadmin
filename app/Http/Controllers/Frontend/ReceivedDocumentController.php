<?php

declare(strict_types=1);

namespace App\Http\Controllers\Frontend;

use App\Application\ReceivedDocument\Queries\GetReceivedDocument;
use App\Application\ReceivedDocument\Queries\GetReceivedDocumentForEdit;
use App\Application\Shared\UseCase\Actor;
use App\Application\Shared\UseCase\Contracts\AuthorizingUseCaseRunnerInterface;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\User\ValueObjects\UserId;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

/**
 * Pages of the received documents; the Livewire components on them run the use cases. The detail and the edit page
 * run their Query first, so a missing permission is a 403 and another user's document a 404 before the page renders. The component
 * runs it again to render: the same exception thrown there arrives wrapped in ViewException, which ExceptionHandling
 * does not map, and would be a 500 (docs/system/OVERVIEW.md, Detail pages).
 */
final class ReceivedDocumentController extends Controller
{
    public function __construct(
        private readonly AuthorizingUseCaseRunnerInterface $useCases,
    ) {}

    public function index(): View
    {
        return view('frontend.received-documents.index');
    }

    public function create(): View
    {
        return view('frontend.received-documents.create');
    }

    public function show(string $locale, int $document): View
    {
        $owner = $this->owner();
        $found = $this->useCases->run(
            Actor::user($owner),
            new GetReceivedDocument(
                $owner,
                ReceivedDocumentId::fromInt($document),
            ),
        );

        return view(
            'frontend.received-documents.show',
            ['documentId' => $found->document->id->value],
        );
    }

    public function edit(string $locale, int $document): View
    {
        $owner = $this->owner();
        $found = $this->useCases->run(
            Actor::user($owner),
            new GetReceivedDocumentForEdit(
                $owner,
                ReceivedDocumentId::fromInt($document),
            ),
        );

        return view(
            'frontend.received-documents.edit',
            ['documentId' => $found->document?->id->value],
        );
    }

    private function owner(): UserId
    {
        return UserId::fromInt((int) Auth::id());
    }
}
