<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentAttachmentStorageInterface;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryReadRepositoryInterface;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryWriteRepositoryInterface;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentReadRepositoryInterface;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentWriteRepositoryInterface;
use App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Repositories\EloquentReceivedDocumentCategoryRepository;
use App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Repositories\EloquentReceivedDocumentRepository;
use App\Infrastructure\Storage\ReceivedDocument\PrivateReceivedDocumentAttachmentStorage;
use Illuminate\Support\ServiceProvider;

/**
 * Composition root of the ReceivedDocument bounded context.
 *
 * Wires the context's Domain, Infrastructure and Application layers in one place (ADR D-042).
 */
final class ReceivedDocumentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->registerInfrastructure();
    }

    /**
     * Infrastructure implementations: Eloquent repositories, framework adapters, external gateways.
     */
    private function registerInfrastructure(): void
    {
        $this->app->bind(
            ReceivedDocumentReadRepositoryInterface::class,
            EloquentReceivedDocumentRepository::class,
        );

        $this->app->bind(
            ReceivedDocumentWriteRepositoryInterface::class,
            EloquentReceivedDocumentRepository::class,
        );

        $this->app->bind(
            ReceivedDocumentCategoryReadRepositoryInterface::class,
            EloquentReceivedDocumentCategoryRepository::class,
        );

        $this->app->bind(
            ReceivedDocumentCategoryWriteRepositoryInterface::class,
            EloquentReceivedDocumentCategoryRepository::class,
        );

        $this->app->bind(
            ReceivedDocumentAttachmentStorageInterface::class,
            PrivateReceivedDocumentAttachmentStorage::class,
        );
    }
}
