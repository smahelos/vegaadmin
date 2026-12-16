<?php

declare(strict_types=1);

namespace App\Livewire\ReceivedDocument;

use App\Application\ReceivedDocument\Commands\DeleteReceivedDocument;
use App\Application\ReceivedDocument\Presenters\ReceivedDocumentPresenter;
use App\Application\ReceivedDocument\Queries\GetReceivedDocument;
use App\Application\Shared\Geography\Presenters\CountryOptionsPresenter;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Livewire\Shared\ActsForUser;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\App;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The detail of a received document; deleting it asks for a confirmation with the retention warning
 * (PRD_RECEIVED_DOCUMENTS section 6). The page has found the document before mounting it.
 */
final class ReceivedDocumentDetail extends Component
{
    use ActsForUser;

    #[Locked]
    public int $documentId;

    /** Whether the delete of the shown document waits in the dialog for the user's confirmation. */
    #[Locked]
    public bool $deleting = false;

    public function mount(int $documentId): void
    {
        $this->requireAllowed(GetReceivedDocument::class);
        $this->documentId = $documentId;
    }

    public function askDelete(): void
    {
        $this->requireAllowed(DeleteReceivedDocument::class);
        $this->deleting = true;
    }

    public function cancelDelete(): void
    {
        $this->deleting = false;
    }

    public function delete(): void
    {
        $this->requireAllowed(DeleteReceivedDocument::class);
        if (!$this->deleting) {
            return;
        }

        $this->runUseCase(
            new DeleteReceivedDocument(
                $this->userId(),
                ReceivedDocumentId::fromInt($this->documentId),
            ),
        );
        $session = session();
        $session->flash(
            'success',
            __('received_documents.messages.deleted'),
        );
        $this->redirectRoute(
            'frontend.received-documents.index',
            ['locale' => App::getLocale()],
        );
    }

    public function render(ReceivedDocumentPresenter $presenter, CountryOptionsPresenter $countries): View
    {
        $locale = App::getLocale();
        $detail = $this->runUseCase(
            new GetReceivedDocument(
                $this->userId(),
                ReceivedDocumentId::fromInt($this->documentId),
            ),
        );
        $document = $detail->document;

        return view(
            'livewire.received-document.received-document-detail',
            [
                'detail' => $detail,
                'document' => $document,
                'taxDocument' => $document->taxDocument(),
                'presenter' => $presenter,
                'countries' => $countries->options($locale),
                'locale' => $locale,
            ],
        );
    }
}
