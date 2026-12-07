<?php

declare(strict_types=1);

namespace App\Http\Controllers\Frontend;

use App\Application\Invoice\Commands\DeleteCorrectiveDocument;
use App\Application\Invoice\Presenters\InvoiceDetailPresenter;
use App\Application\Invoice\Queries\GetCorrectiveDocument;
use App\Application\Invoice\Queries\GetCorrectiveDocumentCreateForm;
use App\Application\Invoice\Queries\GetCorrectiveDocumentForEdit;
use App\Application\Invoice\Queries\GetCorrectiveDocumentPdf;
use App\Application\Shared\Geography\Presenters\CountryOptionsPresenter;
use App\Application\Shared\UseCase\Actor;
use App\Application\Shared\UseCase\Contracts\AuthorizingUseCaseRunnerInterface;
use App\Domain\Invoice\Exceptions\InvoiceIssuedException;
use App\Domain\Invoice\Exceptions\InvoiceNotIssuedException;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\User\ValueObjects\UserId;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Corrective documents of issued invoices (D-050, points 12–16). The form is the Livewire component
 * `CorrectiveDocumentForm`, which creates and updates the draft; issuing is `IssueCorrectiveDocumentDialog`.
 */
final class CorrectiveDocumentController extends Controller
{
    public function __construct(
        private readonly AuthorizingUseCaseRunnerInterface $useCases,
        private readonly InvoiceDetailPresenter $details,
        private readonly CountryOptionsPresenter $countries,
    ) {}

    public function create(string $locale, int $invoice): View|RedirectResponse
    {
        $owner = $this->owner();
        try {
            $this->useCases->run(
                Actor::user($owner),
                new GetCorrectiveDocumentCreateForm(
                    $owner,
                    InvoiceId::fromInt($invoice),
                ),
            );
        } catch (InvoiceNotIssuedException) {
            return $this->toInvoice(
                $locale,
                $invoice,
                __('corrective_documents.messages.invoice_not_issued'),
            );
        }

        return view(
            'frontend.corrective-documents.create',
            ['invoiceId' => $invoice],
        );
    }

    public function show(string $locale, int $document): View
    {
        $owner = $this->owner();
        $found = $this->useCases->run(
            Actor::user($owner),
            new GetCorrectiveDocument(
                $owner,
                CorrectiveDocumentId::fromInt($document),
            ),
        );

        return view(
            'frontend.corrective-documents.show',
            [
                'document' => $found,
                'presenter' => $this->details,
                'countries' => $this->countries->options($locale),
            ],
        );
    }

    public function edit(string $locale, int $document): View|RedirectResponse
    {
        $owner = $this->owner();
        try {
            $this->useCases->run(
                Actor::user($owner),
                new GetCorrectiveDocumentForEdit(
                    $owner,
                    CorrectiveDocumentId::fromInt($document),
                ),
            );
        } catch (InvoiceIssuedException) {
            $redirector = redirect();
            $redirect = $redirector->route(
                'frontend.corrective-documents.show',
                ['locale' => $locale, 'document' => $document],
            );

            return $redirect->with(
                'error',
                __('corrective_documents.messages.issued_locked'),
            );
        }

        return view(
            'frontend.corrective-documents.edit',
            ['documentId' => $document],
        );
    }

    public function download(
        string $locale,
        int $document,
        Request $request,
    ): Response {
        $owner = $this->owner();
        $pdf = $this->useCases->run(
            Actor::user($owner),
            new GetCorrectiveDocumentPdf(
                $owner,
                CorrectiveDocumentId::fromInt($document),
            ),
        );
        $disposition = HeaderUtils::makeDisposition(
            $request->has('preview') ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
            $pdf->filename,
        );

        return new Response(
            $pdf->content,
            200,
            ['Content-Type' => 'application/pdf', 'Content-Disposition' => $disposition],
        );
    }

    public function destroy(string $locale, int $document): RedirectResponse
    {
        $owner = $this->owner();
        $deleted = $this->useCases->run(
            Actor::user($owner),
            new DeleteCorrectiveDocument(
                $owner,
                CorrectiveDocumentId::fromInt($document),
            ),
        );
        $redirector = redirect();
        $redirect = $redirector->route(
            'frontend.invoice.show',
            ['locale' => $locale, 'id' => $deleted->invoiceId->value],
        );

        return $redirect->with(
            'success',
            __('corrective_documents.messages.deleted'),
        );
    }

    private function toInvoice(
        string $locale,
        int $invoice,
        string $message,
    ): RedirectResponse {
        $redirector = redirect();
        $redirect = $redirector->route(
            'frontend.invoice.show',
            ['locale' => $locale, 'id' => $invoice],
        );

        return $redirect->with('error', $message);
    }

    private function owner(): UserId
    {
        return UserId::fromInt((int) Auth::id());
    }
}
