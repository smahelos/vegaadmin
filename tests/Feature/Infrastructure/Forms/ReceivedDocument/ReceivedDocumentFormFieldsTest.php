<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Forms\ReceivedDocument;

use App\Infrastructure\Forms\ReceivedDocument\ReceivedDocumentFormFields;
use App\Models\ReceivedDocumentCategory;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ReceivedDocumentFormFieldsTest extends TestCase
{
    #[Test]
    public function category_names_include_inactive_categories(): void
    {
        $categoryFactory = ReceivedDocumentCategory::factory();
        $active = $categoryFactory->create(['is_active' => true]);
        $inactive = $categoryFactory->create(['is_active' => false]);

        $names = ReceivedDocumentFormFields::categoryNames();

        $this->assertSame($active->name, $names[$active->id]);
        $this->assertSame($inactive->name, $names[$inactive->id]);
    }
}
