<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\ReceivedDocument\Enums\ReceivedDocumentType;
use App\Domain\Shared\Money\Enums\Currency;
use App\Models\ReceivedDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * An other expense without lines, the type with the fewest required columns; documents with lines and a VAT
 * summary are created through CreateReceivedDocument.
 *
 * @extends Factory<ReceivedDocument>
 */
class ReceivedDocumentFactory extends Factory
{
    use DocumentParties;

    /** @var class-string<Model> */
    protected $model = ReceivedDocument::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => ReceivedDocumentType::OTHER_EXPENSE->value,
            'business_id' => $this->businessOfUser(),
            'expense_date' => $this->faker->dateTimeBetween('-1 year', 'now'),
            'total' => $this->faker->randomFloat(
                2,
                10,
                10000,
            ),
            'currency' => Currency::CZK->value,
            'attachments' => [],
            ...$this->party('supplier'),
            ...$this->party('customer'),
        ];
    }
}
