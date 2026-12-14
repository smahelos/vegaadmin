<?php

namespace Database\Factories;

use App\Domain\Payment\Enums\PaymentMethodCode;
use App\Domain\Shared\Money\Enums\Currency;
use App\Models\PaymentMethod;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use App\Models\Status;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<ReceivedDocument>
 */
class ReceivedDocumentFactory extends Factory
{
    use DocumentParties;

    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Model>
     */
    protected $model = ReceivedDocument::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $optional = $this->faker->optional();
        $currency = $this->faker->randomElement(Currency::cases());

        return [
            'user_id' => User::factory(),
            'business_id' => $this->businessOfUser(),
            // A category of the document's owner, which the composite foreign key requires
            'category_id' => function (array $attributes): int {
                $categoryFactory = ReceivedDocumentCategory::factory();
                $category = $categoryFactory->create(['user_id' => $attributes['user_id']]);

                return $category->id;
            },
            'date' => $this->faker->dateTimeBetween('-1 year', 'now'),
            'amount' => $this->faker->randomFloat(
                2,
                10,
                10000,
            ),
            'currency' => $currency->value,
            'payment_method_id' => function (): int {
                $paymentMethodQuery = PaymentMethod::where('slug', PaymentMethodCode::BANK_ACCOUNT->value);

                return $paymentMethodQuery->value('id');
            },
            'reference_number' => $optional->numerify('REF-########'),
            'description' => $this->faker->sentence(),
            'tax_amount' => $this->faker->randomFloat(
                2,
                0,
                1000,
            ),
            'tax_included' => $this->faker->boolean(),
            'status_id' => Status::factory(),
            'attachments' => [],
            ...$this->party('supplier'),
            ...$this->party('customer'),
        ];
    }

    /**
     * Create a received document with a specific amount.
     */
    public function amount(float $amount): static
    {
        return $this->state(fn (array $attributes) => [
            'amount' => $amount,
        ]);
    }

    /**
     * Create a received document for a specific user.
     */
    public function forUser(User $user): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $user->id,
        ]);
    }

    /**
     * Create a received document with tax included.
     */
    public function taxIncluded(): static
    {
        return $this->state(fn (array $attributes) => [
            'tax_included' => true,
        ]);
    }

    /**
     * Create a received document without tax.
     */
    public function noTax(): static
    {
        return $this->state(
            fn (array $attributes) => [
                'tax_amount' => 0,
                'tax_included' => false,
            ],
        );
    }

    /**
     * Create a received document from a specific date.
     */
    public function fromDate(\DateTimeInterface $date): static
    {
        return $this->state(fn (array $attributes) => [
            'date' => $date,
        ]);
    }
}
