<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ReceivedDocumentCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReceivedDocumentCategory>
 */
final class ReceivedDocumentCategoryFactory extends Factory
{
    protected $model = ReceivedDocumentCategory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $unique = $this->faker->unique();

        return [
            'user_id' => User::factory(),
            // Unique, because a user's category names are
            'name' => $unique->words(3, true),
        ];
    }
}
