<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Forms\ReceivedDocument;

use App\Infrastructure\Forms\ReceivedDocument\ReceivedDocumentFormFields;
use App\Models\ReceivedDocumentCategory;
use App\Models\User;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ReceivedDocumentFormFieldsTest extends TestCase
{
    #[Test]
    public function category_names_include_archived_categories_with_their_owner(): void
    {
        $userFactory = User::factory();
        $owner = $userFactory->create();
        $categoryFactory = ReceivedDocumentCategory::factory();
        $active = $categoryFactory->create(['user_id' => $owner->id]);
        $archived = $categoryFactory->create(
            [
                'user_id' => $owner->id,
                'archived_at' => CarbonImmutable::now(),
            ],
        );

        $names = ReceivedDocumentFormFields::categoryNames();

        $this->assertSame($active->name . ' (' . $owner->name . ')', $names[$active->id]);
        $this->assertSame($archived->name . ' (' . $owner->name . ')', $names[$archived->id]);
    }
}
