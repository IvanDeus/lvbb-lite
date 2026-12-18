<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Section;
use App\Models\User;
use Tests\TestCase;

class SectionTest extends TestCase
{
    public function test_guests_are_sent_to_login_and_plain_users_are_forbidden(): void
    {
        $section = $this->makeSection('Guarded section');
        $before = Section::count();

        $this->get('/admin/sections')->assertRedirect('/login');
        $this->post('/admin/sections', ['name' => 'Not allowed'])->assertRedirect('/login');
        $this->post("/admin/sections/{$section->id}/rename", ['name' => 'Not allowed'])->assertRedirect('/login');
        $this->post("/admin/sections/{$section->id}/move", ['direction' => 'up'])->assertRedirect('/login');
        $this->post("/admin/sections/{$section->id}/delete")->assertRedirect('/login');

        $user = User::factory()->create();
        $this->actingAs($user)->get('/admin/sections')->assertForbidden();
        $this->actingAs($user)->post('/admin/sections', ['name' => 'Not allowed'])->assertForbidden();
        $this->actingAs($user)->post("/admin/sections/{$section->id}/rename", ['name' => 'Hijacked'])->assertForbidden();
        $this->actingAs($user)->post("/admin/sections/{$section->id}/move", ['direction' => 'up'])->assertForbidden();
        $this->actingAs($user)->post("/admin/sections/{$section->id}/delete")->assertForbidden();

        $this->assertSame($before, Section::count());
        $this->assertDatabaseHas('sections', ['id' => $section->id, 'name' => 'Guarded section']);
    }

    public function test_staff_can_create_a_section_with_a_name_up_to_150_characters(): void
    {
        $admin = User::factory()->staff()->create();
        $before = Section::count();
        $maxPosition = (int) Section::max('position');

        $this->actingAs($admin)->get('/admin/sections')->assertOk()->assertSee('Sections');

        $this->actingAs($admin)
            ->post('/admin/sections', ['name' => 'Creative writing'])
            ->assertRedirect('/admin/sections')
            ->assertSessionHas('status');

        $created = Section::where('name', 'Creative writing')->first();
        $this->assertNotNull($created);
        $this->assertSame($maxPosition + 1, (int) $created->position);
        $this->assertSame($before + 1, Section::count());

        $longest = str_repeat('a', 150);
        $this->actingAs($admin)
            ->post('/admin/sections', ['name' => $longest])
            ->assertRedirect('/admin/sections');
        $this->assertDatabaseHas('sections', ['name' => $longest]);

        $tooLong = str_repeat('b', 151);
        $beforeInvalid = Section::count();
        $this->actingAs($admin)
            ->post('/admin/sections', ['name' => $tooLong])
            ->assertSessionHasErrors('name');
        $this->actingAs($admin)
            ->post('/admin/sections', ['name' => ''])
            ->assertSessionHasErrors('name');

        $this->assertSame($beforeInvalid, Section::count());
        $this->assertDatabaseMissing('sections', ['name' => $tooLong]);
    }

    public function test_staff_can_rename_and_delete_sections_and_the_posts_survive(): void
    {
        $admin = User::factory()->staff()->create();
        $section = $this->makeSection('Old section name');
        $post = Post::factory()->create(['title' => 'Survivor', 'section_id' => $section->id]);

        $tooLong = str_repeat('z', 151);
        $this->actingAs($admin)
            ->post("/admin/sections/{$section->id}/rename", ['name' => $tooLong])
            ->assertSessionHasErrors('name');
        $this->assertSame('Old section name', $section->fresh()->name);

        $this->actingAs($admin)
            ->post("/admin/sections/{$section->id}/rename", ['name' => 'New section name'])
            ->assertRedirect('/admin/sections');
        $this->assertSame('New section name', $section->fresh()->name);

        $this->actingAs($admin)
            ->post("/admin/sections/{$section->id}/delete")
            ->assertRedirect('/admin/sections');

        $this->assertDatabaseMissing('sections', ['id' => $section->id]);
        $this->assertDatabaseHas('posts', ['id' => $post->id, 'title' => 'Survivor', 'section_id' => null]);
    }

    public function test_staff_can_move_sections_up_and_down(): void
    {
        $admin = User::factory()->staff()->create();
        $first = $this->makeSection('Order one');
        $second = $this->makeSection('Order two');
        $third = $this->makeSection('Order three');

        $orderedIds = fn () => Section::query()
            ->orderBy('position')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $order = $orderedIds();
        $firstAt = array_search((int) $first->id, $order, true);
        $this->assertSame($firstAt + 1, array_search((int) $second->id, $order, true));
        $this->assertSame($firstAt + 2, array_search((int) $third->id, $order, true));

        $this->actingAs($admin)
            ->post("/admin/sections/{$third->id}/move", ['direction' => 'up'])
            ->assertRedirect('/admin/sections');

        $order = $orderedIds();
        $this->assertSame($firstAt, array_search((int) $first->id, $order, true));
        $this->assertSame($firstAt + 1, array_search((int) $third->id, $order, true));
        $this->assertSame($firstAt + 2, array_search((int) $second->id, $order, true));

        $this->actingAs($admin)->post("/admin/sections/{$third->id}/move", ['direction' => 'down']);
        $order = $orderedIds();
        $this->assertSame($firstAt, array_search((int) $first->id, $order, true));
        $this->assertSame($firstAt + 1, array_search((int) $second->id, $order, true));
        $this->assertSame($firstAt + 2, array_search((int) $third->id, $order, true));

        $positions = Section::query()->orderBy('position')->orderBy('id')->pluck('position')->map(fn ($p) => (int) $p)->all();
        $this->assertSame(range(1, count($positions)), $positions);

        // The top row cannot move up and the bottom row cannot move down; both are quiet no-ops.
        $before = $orderedIds();
        $top = Section::query()->orderBy('position')->orderBy('id')->first();
        $bottom = Section::query()->orderBy('position', 'desc')->orderBy('id', 'desc')->first();
        $this->actingAs($admin)->post("/admin/sections/{$top->id}/move", ['direction' => 'up'])->assertRedirect('/admin/sections');
        $this->actingAs($admin)->post("/admin/sections/{$bottom->id}/move", ['direction' => 'down'])->assertRedirect('/admin/sections');
        $this->assertSame($before, $orderedIds());
    }

    public function test_the_index_renders_posts_in_collapsible_sections_in_order(): void
    {
        $base = (int) Section::max('position') + 100;
        $earlier = Section::create(['name' => 'Earlier section', 'position' => $base]);
        $later = Section::create(['name' => 'Later section', 'position' => $base + 1]);

        Post::factory()->create([
            'title' => 'Older in the earlier section',
            'section_id' => $earlier->id,
            'created_at' => now()->subDay(),
        ]);
        Post::factory()->create([
            'title' => 'Newer in the earlier section',
            'section_id' => $earlier->id,
            'created_at' => now(),
        ]);
        Post::factory()->create(['title' => 'In the later section', 'section_id' => $later->id]);
        Post::factory()->create(['title' => 'Loose post', 'section_id' => null]);

        $response = $this->get('/')->assertOk();
        $html = $response->getContent();

        $response->assertSee('<details class="post-section" data-section-id="'.$earlier->id.'" open>', false)
            ->assertSee('<summary>', false)
            ->assertSee('Earlier section')
            ->assertSee('Later section')
            ->assertSee('2 posts')
            ->assertSee('No posts in this section yet.')
            ->assertSee('Uncategorized')
            ->assertSee('data-section-toggle="close"', false)
            ->assertSee('localStorage', false)
            ->assertSee('Loose post');

        $earlierAt = strpos($html, 'data-section-id="'.$earlier->id.'"');
        $laterAt = strpos($html, 'data-section-id="'.$later->id.'"');
        $uncategorizedAt = strpos($html, 'data-section-id="uncategorized"');

        $this->assertNotFalse($earlierAt);
        $this->assertNotFalse($laterAt);
        $this->assertNotFalse($uncategorizedAt);
        $this->assertLessThan($laterAt, $earlierAt);
        $this->assertLessThan($uncategorizedAt, $laterAt);

        $earlierBlock = substr($html, $earlierAt, $laterAt - $earlierAt);
        $this->assertStringContainsString('Newer in the earlier section', $earlierBlock);
        $this->assertStringContainsString('Older in the earlier section', $earlierBlock);
        $this->assertLessThan(
            strpos($earlierBlock, 'Older in the earlier section'),
            strpos($earlierBlock, 'Newer in the earlier section'),
        );
        $this->assertStringNotContainsString('In the later section', $earlierBlock);
        $this->assertLessThan(strpos($html, 'Loose post'), $uncategorizedAt);
    }

    public function test_a_post_can_be_created_in_a_section_and_edited_out_of_it(): void
    {
        $section = $this->makeSection('Assignable section');
        $author = User::factory()->create();
        $missing = (int) Section::max('id') + 1000;

        $this->actingAs($author)
            ->get('/post/new')
            ->assertOk()
            ->assertSee('name="section_id"', false)
            ->assertSee($section->name);

        $this->actingAs($author)
            ->post('/post/new', [
                'title' => 'Filed under craft',
                'body' => 'A body.',
                'section_id' => $section->id,
            ])
            ->assertRedirect();

        $post = Post::firstWhere('title', 'Filed under craft');
        $this->assertNotNull($post);
        $this->assertSame((int) $section->id, (int) $post->section_id);

        $this->actingAs($author)
            ->get("/post/{$post->id}/edit")
            ->assertOk()
            ->assertSee('value="'.$section->id.'" selected', false);

        $this->actingAs($author)
            ->post('/post/new', [
                'title' => 'Bad section',
                'body' => 'A body.',
                'section_id' => $missing,
            ])
            ->assertSessionHasErrors('section_id');
        $this->assertDatabaseMissing('posts', ['title' => 'Bad section']);

        $this->actingAs($author)
            ->post("/post/{$post->id}/edit", [
                'title' => 'Filed under craft',
                'body' => 'A body.',
                'section_id' => '',
            ])
            ->assertRedirect("/post/{$post->id}");
        $this->assertNull($post->fresh()->section_id);
    }

    public function test_the_seeder_creates_the_two_example_sections_in_order(): void
    {
        // The suite runs against a live board, so clear this table only inside the test transaction
        // and put the seeded rows back by letting DatabaseTransactions roll the whole test back.
        Section::query()->delete();

        $this->seed();

        $sections = Section::query()->orderBy('position')->orderBy('id')->get();
        $this->assertSame(['Literature reviews', 'Other stuff'], $sections->pluck('name')->all());
        $this->assertSame([1, 2], $sections->pluck('position')->map(fn ($p) => (int) $p)->all());
    }

    private function makeSection(string $name, ?int $position = null): Section
    {
        return Section::create([
            'name' => $name,
            'position' => $position ?? ((int) Section::max('position')) + 1,
        ]);
    }
}
