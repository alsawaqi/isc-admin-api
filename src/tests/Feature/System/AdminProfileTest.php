<?php

namespace Tests\Feature\System;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class AdminProfileTest extends TestCase
{
    public function test_profile_requires_authentication(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
    }

    #[TestWith([['User_Name' => 'Sample Admin'], 'Sample Admin'])]
    #[TestWith([['name' => 'Preferred Name', 'User_Name' => 'Sample Admin'], 'Preferred Name'])]
    public function test_profile_returns_the_signed_in_admin_name(array $attributes, string $expectedName): void
    {
        $user = new User;
        $user->setRawAttributes(['id' => 42] + $attributes);
        $user->setRelation('roles', new Collection);
        $user->setRelation('permissions', new Collection);

        $this->actingAs($user, 'sanctum')->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('id', 42)
            ->assertJsonPath('name', $expectedName);
    }
}
