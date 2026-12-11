<?php

namespace Database\Factories;

use App\Models\ReceivedDocumentCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<ReceivedDocumentCategory>
 */
class ReceivedDocumentCategoryFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Model>
     */
    protected $model = ReceivedDocumentCategory::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = $this->faker->words(2, true);
        $unique = $this->faker->unique();

        return [
            'name' => $name,
            'slug' => $unique->slug(),
            'description' => $this->faker->sentence(),
            'color' => $this->faker->hexColor(),
            'is_active' => $this->faker->boolean(85), // 85% chance of being active
        ];
    }
}
