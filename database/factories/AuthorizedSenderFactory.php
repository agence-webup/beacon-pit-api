<?php

namespace Database\Factories;

use App\Models\AuthorizedSender;
use App\Support\SenderAbility;
use App\Support\SenderType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AuthorizedSender>
 */
class AuthorizedSenderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'identifier' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'type' => SenderType::Other,
            'token_hash' => hash('sha256', Str::random(40)),
            'abilities' => SenderAbility::all(),
            'enabled' => true,
        ];
    }

    /**
     * @param  list<string>  $abilities
     */
    public function allowing(array $abilities): static
    {
        return $this->state(['abilities' => $abilities]);
    }
}
