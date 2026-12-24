<?php

namespace App\Http\Controllers;

use App\Http\Requests\CommentRequest;
use App\Http\Requests\PostRequest;
use App\Models\Comment;
use App\Models\Post;
use App\Models\PostImage;
use App\Models\Section;
use App\Services\PostPictureStore;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PostController extends Controller
{
    public function __construct(private readonly PostPictureStore $pictures) {}

    public function index(): View
    {
        $posts = Post::with(['author', 'images'])->withCount(['comments', 'thanks'])->latest('created_at')->get();
        $sections = Section::query()->orderBy('position')->orderBy('id')->get();

        return view('posts.index', [
            'posts' => $posts,
            'sectionGroups' => $sections->map(fn (Section $section) => [
                'section' => $section,
                'posts' => $posts->where('section_id', $section->id)->values(),
            ]),
            'unsectioned' => $posts->whereNull('section_id')->values(),
        ]);
    }

    /**
     * `{post}` arrives as a string rather than a bound model: a number with no post behind it is
     * this page's own subject, and implicit binding would throw before it could be answered. The
     * cast keeps an id past bigint range a missing post too — PHP saturates it to the largest value
     * the column holds, so the lookup misses instead of the driver raising.
     */
    public function show(Request $request, string $post): View|Response
    {
        $found = Post::withCount('thanks')->find((int) $post);

        if ($found === null) {
            return response()->view('posts.missing', [], 404);
        }

        $found->load(['author', 'images']);

        return view('posts.show', [
            'post' => $found,
            'comments' => Comment::paginateWithin($found->comments()->with('author'), $request->integer('page')),
            'canManage' => $found->canBeManagedBy($request->user()),
            'thanksCount' => (int) $found->thanks_count,
            'thanked' => $request->user() !== null
                && $found->thanks()->where('user_id', (int) $request->user()->id)->exists(),
        ]);
    }

    /**
     * Toggle the signed-in writer's thank on a post. The route sits behind `auth`, so a guest is
     * sent to the login page and a logged-in GET answers 405 because only POST is registered.
     * `page` rides along in a hidden field so the writer returns to the replies they were reading.
     */
    public function thank(Request $request, Post $post): RedirectResponse
    {
        $existing = $post->thanks()->where('user_id', (int) $request->user()->id)->first();

        if ($existing !== null) {
            $existing->delete();
        } else {
            $post->thanks()->create(['user_id' => (int) $request->user()->id]);
        }

        $page = $request->integer('page');

        return redirect()->route('post_detail', $page > 1 ? ['post' => $post, 'page' => $page] : $post);
    }

    public function storeComment(CommentRequest $request, Post $post): RedirectResponse
    {
        $comment = new Comment($request->validated());
        $comment->post()->associate($post);
        $comment->author()->associate($request->user());
        $comment->save();

        // A reply is the newest row in the thread, so it lives on the last page. Sending the writer
        // back to the first would leave them reading replies they had already read. `page` stays out
        // of the URL until there is a second page to ask for.
        $lastPage = Comment::lastPage($post->comments()->count());

        return redirect()->route('post_detail', $lastPage > 1 ? ['post' => $post, 'page' => $lastPage] : $post);
    }

    public function create(): View
    {
        return view('posts.form', [
            'post' => new Post,
            'editing' => false,
            'sections' => Section::query()->orderBy('position')->orderBy('id')->get(),
        ]);
    }

    public function store(PostRequest $request): RedirectResponse
    {
        $post = new Post($request->postAttributes());
        $post->author()->associate($request->user());
        $post->save();

        $this->pictures->save($post, $request->pictures());

        return redirect()->route('post_detail', $post);
    }

    public function edit(Request $request, Post $post): View|RedirectResponse
    {
        if (! $post->canBeManagedBy($request->user())) {
            return redirect()->route('post_detail', $post);
        }

        $post->load('images');

        return view('posts.form', [
            'post' => $post,
            'editing' => true,
            'sections' => Section::query()->orderBy('position')->orderBy('id')->get(),
        ]);
    }

    public function update(PostRequest $request, Post $post): View|RedirectResponse
    {
        if (! $post->canBeManagedBy($request->user())) {
            return redirect()->route('post_detail', $post);
        }

        $post->fill($request->postAttributes())->save();

        $this->pictures->save($post, $request->pictures(), $request->removePictureIds());

        return redirect()->route('post_detail', $post);
    }

    public function picture(string $name): StreamedResponse
    {
        if (preg_match(PostImage::NAME, $name) !== 1) {
            abort(404);
        }

        $path = 'posts/'.$name;

        if (! Storage::disk('uploads')->exists($path)) {
            abort(404);
        }

        return Storage::disk('uploads')->response($path, $name, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    public function confirmDelete(Request $request, Post $post): View|RedirectResponse
    {
        if (! $post->canBeManagedBy($request->user())) {
            return redirect()->route('post_detail', $post);
        }

        return view('posts.confirm_delete', ['post' => $post]);
    }

    public function destroy(Request $request, Post $post): RedirectResponse
    {
        if (! $post->canBeManagedBy($request->user())) {
            return redirect()->route('post_detail', $post);
        }

        $post->delete();

        return redirect()->route('post_list');
    }
}
