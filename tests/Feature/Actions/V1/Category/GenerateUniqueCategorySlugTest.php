<?php

namespace Tests\Feature\Actions\V1\Category;

use App\Actions\V1\Category\GenerateUniqueCategorySlug;
use Tests\Feature\Api\V1\Category\CategoryTestCase;

class GenerateUniqueCategorySlugTest extends CategoryTestCase
{
    public function test_it_adds_a_suffix_for_collisions_and_ignores_the_current_category(): void
    {
        $category = $this->makeCategory(['slug' => 'night-market']);
        $this->makeCategory(['slug' => 'night-market-1']);
        $action = $this->app->make(GenerateUniqueCategorySlug::class);

        $this->assertSame('night-market', $action->execute('Night Market', $category));
        $this->assertSame('night-market-2', $action->execute('Night Market'));
    }

    public function test_it_uses_the_category_fallback_when_a_name_has_no_slug_characters(): void
    {
        $action = $this->app->make(GenerateUniqueCategorySlug::class);

        $this->assertSame('category', $action->execute('!!!'));
    }
}
