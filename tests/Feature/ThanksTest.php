<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Thank;
use App\Models\User;
use Tests\TestCase;

class ThanksTest extends TestCase
{
    private User $writer;

    private User $reader;

    private Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->writer = User::factory()->create(['username' => 'donne']);
        $this->reader = User::factory()->create(['username' => 'herbert']);
        $this->post = Post::factory()->for($this->writer, 'author')->create(['title' => 'Holy Sonnets']);
    }

    public function test_a_guest_sees_the_count_but_no_thank_button(): void
    {
        $page = $this->get('/post/'.$this->post->id)->assertOk();

        $page->assertSee('0 thanks')
            ->assertDontSee('/post/'.$this->post->id.'/thank', false);
        $this->get('/user/donne')->assertOk()->assertSee('0 thanks received');
    }

    public function test_a_logged_in_writer_can_thank_and_unthank_a_post(): void
    {
        $this->actingAs($this->reader)
            ->post('/post/'.$this->post->id.'/thank')
            ->assertRedirect('/post/'.$this->post->id);

        $this->assertDatabaseHas('thanks', ['post_id' => $this->post->id, 'user_id' => $this->reader->id]);

        $page = $this->get('/post/'.$this->post->id)->assertOk();
        $page->assertSee('1 thank')
            ->assertSee('action="'.route('post_thank_store', $this->post).'"', false)
            ->assertSee('>unthank</button>', false);

        $this->actingAs($this->reader)
            ->post('/post/'.$this->post->id.'/thank')
            ->assertRedirect('/post/'.$this->post->id);

        $this->assertDatabaseMissing('thanks', ['post_id' => $this->post->id, 'user_id' => $this->reader->id]);

        $page = $this->get('/post/'.$this->post->id)->assertOk();
        $page->assertSee('0 thanks')->assertSee('>thank</button>', false);
    }

    public function test_each_writer_can_thank_a_post_only_once(): void
    {
        $this->actingAs($this->reader);

        $this->post('/post/'.$this->post->id.'/thank');
        $this->post('/post/'.$this->post->id.'/thank');
        $this->post('/post/'.$this->post->id.'/thank');

        $this->assertSame(1, Thank::where('post_id', $this->post->id)->where('user_id', $this->reader->id)->count());
    }

    public function test_the_public_profile_shows_total_thanks_received_across_posts(): void
    {
        $other = Post::factory()->for($this->writer, 'author')->create(['title' => 'The Canonization']);
        $third = User::factory()->create(['username' => 'marvell']);
        $stranger = Post::factory()->for($this->reader, 'author')->create(['title' => 'To His Coy Mistress']);

        $this->post->thanks()->create(['user_id' => $this->reader->id]);
        $other->thanks()->create(['user_id' => $this->reader->id]);
        $other->thanks()->create(['user_id' => $third->id]);
        $stranger->thanks()->create(['user_id' => $third->id]);

        $this->get('/user/donne')->assertOk()->assertSee('3 thanks received');
        $this->actingAs($third)->get('/user/donne')->assertOk()->assertSee('3 thanks received');
        $this->get('/user/herbert')->assertOk()->assertSee('1 thank received');
    }

    public function test_a_guest_is_sent_to_login_and_writes_nothing(): void
    {
        $this->post('/post/'.$this->post->id.'/thank')->assertRedirect('/login');

        $this->assertDatabaseMissing('thanks', ['post_id' => $this->post->id]);
    }

    public function test_a_get_is_refused(): void
    {
        $this->actingAs($this->reader);

        $this->get('/post/'.$this->post->id.'/thank')->assertMethodNotAllowed();

        $this->assertDatabaseMissing('thanks', ['post_id' => $this->post->id]);
    }

    public function test_the_page_number_rides_along_so_the_writer_returns_to_their_page(): void
    {
        for ($number = 0; $number < 12; $number++) {
            Comment::factory()->for($this->post, 'post')->for($this->writer, 'author')->create([
                'body' => 'reply '.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
            ]);
        }

        $this->actingAs($this->reader)
            ->post('/post/'.$this->post->id.'/thank', ['page' => 2])
            ->assertRedirect('/post/'.$this->post->id.'?page=2');

        $this->get('/post/'.$this->post->id.'?page=2')
            ->assertOk()
            ->assertSee('name="page" value="2"', false);
    }

    public function test_deleting_a_post_or_writer_takes_its_thanks_with_it(): void
    {
        $this->actingAs($this->reader)->post('/post/'.$this->post->id.'/thank');
        $this->post->delete();

        $this->assertDatabaseMissing('thanks', ['post_id' => $this->post->id]);

        $second = Post::factory()->for($this->reader, 'author')->create(['title' => 'A Valediction']);
        $second->thanks()->create(['user_id' => $this->writer->id]);
        $this->reader->delete();

        $this->assertDatabaseMissing('thanks', ['post_id' => $second->id]);
    }

    public function test_the_index_counts_thanks_too(): void
    {
        $this->post->thanks()->create(['user_id' => $this->reader->id]);

        $this->get('/')
            ->assertOk()
            ->assertSee('1 thank')
            ->assertSee('Holy Sonnets');
    }
}
