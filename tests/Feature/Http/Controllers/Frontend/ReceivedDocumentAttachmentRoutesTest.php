<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Frontend;

use App\Models\ReceivedDocument;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsParties;
use Tests\TestCase;

/** Who downloads an attachment of a received document in the frontend (PRD_RECEIVED_DOCUMENTS, A11). */
final class ReceivedDocumentAttachmentRoutesTest extends TestCase
{
    use BuildsParties;

    private User $owner;

    private ReceivedDocument $receivedDocument;

    private string $name;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->frontendUser();
        $path = $this->owner->id . '/received-documents/1b4e28ba-2fa1-11d2-883f-0016d3cca427.png';
        Storage::fake('documents');
        $disk = Storage::disk('documents');
        $disk->put($path, 'png receipt');
        $receivedDocumentFactory = ReceivedDocument::factory();
        $this->receivedDocument = $receivedDocumentFactory->create(
            ['user_id' => $this->owner->id, 'attachments' => [$path]],
        );
        $this->name = basename($path);
    }

    #[Test]
    public function a_guest_is_not_authenticated(): void
    {
        $response = $this->getJson(
            $this->url($this->name),
        );

        $response->assertUnauthorized();
    }

    #[Test]
    public function a_user_without_the_permission_is_forbidden(): void
    {
        $userFactory = User::factory();

        $httpClient = $this->actingAs($userFactory->create(), 'web');
        $response = $httpClient->get(
            $this->url($this->name),
        );

        $response->assertForbidden();
    }

    #[Test]
    public function another_users_attachment_is_not_found(): void
    {
        $httpClient = $this->actingAs($this->frontendUser(), 'web');
        $response = $httpClient->get(
            $this->url($this->name),
        );

        $response->assertNotFound();
    }

    #[Test]
    public function a_file_the_document_does_not_list_is_not_found(): void
    {
        $httpClient = $this->actingAs($this->owner, 'web');
        $response = $httpClient->get(
            $this->url('00000000-0000-0000-0000-000000000000.png'),
        );

        $response->assertNotFound();
    }

    #[Test]
    public function an_attachment_whose_file_an_update_removed_meanwhile_is_not_found(): void
    {
        $disk = Storage::disk('documents');
        $disk->delete($this->owner->id . '/received-documents/' . $this->name);

        $httpClient = $this->actingAs($this->owner, 'web');
        $response = $httpClient->get(
            $this->url($this->name),
        );

        $response->assertNotFound();
    }

    #[Test]
    public function the_owner_downloads_the_attachment(): void
    {
        $httpClient = $this->actingAs($this->owner, 'web');
        $response = $httpClient->get(
            $this->url($this->name),
        );

        $response = $response->assertOk();
        $this->assertSame('png receipt', $response->getContent());
        $response = $response->assertHeader('Content-Type', 'image/png');
        $response = $response->assertHeader('Content-Disposition', 'attachment; filename=' . $this->name);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    private function url(string $name): string
    {
        return route(
            'frontend.received-documents.attachments.download',
            [
                'locale' => 'cs',
                'document' => $this->receivedDocument->id,
                'attachment' => $name,
            ],
        );
    }
}
