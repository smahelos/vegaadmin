<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Business;
use App\Models\ReceivedDocumentCategory;
use Carbon\CarbonImmutable;

trait BuildsReceivedDocumentInput
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function receivedDocumentInput(Business $business, array $overrides = []): array
    {
        $now = CarbonImmutable::now();
        $receivedDocumentCategoryFactory = ReceivedDocumentCategory::factory();
        $receivedDocumentCategory = $receivedDocumentCategoryFactory->create(['user_id' => $business->user_id]);

        return $overrides + [
            'user_id' => $business->user_id,
            'business_id' => $business->id,
            'date' => $now->toDateString(),
            'amount' => '123.45',
            'currency' => 'CZK',
            'category_id' => $receivedDocumentCategory->id,
            'reference_number' => 'EXP-' . uniqid(),
            ...$this->partyInput('supplier', 'One-off supplier'),
        ];
    }
}
