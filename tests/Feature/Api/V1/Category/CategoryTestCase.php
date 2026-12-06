<?php

namespace Tests\Feature\Api\V1\Category;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class CategoryTestCase extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(UserRole $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    protected function makeCategory(array $attributes = []): Category
    {
        static $sequence = 0;
        $sequence++;

        return Category::create([
            'name' => "Category {$sequence}",
            'slug' => "category-{$sequence}",
            ...$attributes,
        ]);
    }

    protected function makeEventFor(Category $category): Event
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);

        return Event::create([
            'organizer_id' => $organizer->id,
            'category_id' => $category->id,
            'title' => 'Linked Event',
            'slug' => 'linked-event-'.$category->id,
            'description' => 'An event linked to a category.',
            'location' => 'Main Hall',
            'start_at' => now()->addDays(10),
            'end_at' => now()->addDays(10)->addHour(),
        ]);
    }
}
