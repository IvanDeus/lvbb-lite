<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Section;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\RedirectResponse;

class AdminController extends Controller
{
    public function posts(): View
    {
        return view('admin.posts', [
            'posts' => Post::with('author')->withCount('comments')->latest('created_at')->get(),
        ]);
    }

    /**
     * The staff manager for the collapsible sections on the public index: create a section, rename
     * or delete one, and move rows up and down. The admin group's `auth` + `staff` middleware is
     * what keeps this staff-only.
     */
    public function sections(): View
    {
        return view('admin.sections', [
            'sections' => Section::query()
                ->withCount('posts')
                ->orderBy('position')
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function storeSection(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
        ]);

        $position = ((int) Section::max('position')) + 1;
        $section = Section::create(['name' => $validated['name'], 'position' => $position]);

        return redirect()->route('admin_sections')->with('status', "Section \"{$section->name}\" created.");
    }

    public function renameSection(Request $request, Section $section): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
        ]);

        $section->update(['name' => $validated['name']]);

        return redirect()->route('admin_sections')->with('status', "Section \"{$section->name}\" renamed.");
    }

    /**
     * Swap one section with its neighbour and then rewrite every position as 1..n, inside a
     * transaction that locks the rows first. Rewriting the whole list keeps ties and gaps from
     * accumulating and makes the up/down buttons predictable at the two ends.
     */
    public function moveSection(Request $request, Section $section): RedirectResponse
    {
        $validated = $request->validate([
            'direction' => ['required', 'in:up,down'],
        ]);

        DB::transaction(function () use ($section, $validated): void {
            $sections = Section::query()
                ->orderBy('position')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->all();

            $current = null;
            foreach ($sections as $index => $candidate) {
                if ((int) $candidate->id === (int) $section->id) {
                    $current = $index;
                    break;
                }
            }

            if ($current === null) {
                return;
            }

            $target = $validated['direction'] === 'up' ? $current - 1 : $current + 1;
            if ($target < 0 || $target >= count($sections)) {
                return;
            }

            [$sections[$current], $sections[$target]] = [$sections[$target], $sections[$current]];

            foreach ($sections as $position => $item) {
                Section::whereKey($item->id)->update(['position' => $position + 1]);
            }
        });

        return redirect()->route('admin_sections');
    }

    public function destroySection(Section $section): RedirectResponse
    {
        $name = $section->name;
        $section->delete();

        return redirect()->route('admin_sections')->with('status', "Section \"{$name}\" deleted; its posts are now uncategorized.");
    }

    /**
     * The board's people, for looking at and not for touching. There is no add, edit or delete
     * route here to withhold: this table is the whole of what the admin offers a user row. The
     * `Last action` column is the roll-call's own, read through User::withLastActivity() rather than
     * a second copy of the SQL - and the ordering stays alphabetical, so here the column is a fact
     * about the account rather than the key its row is sorted by.
     */
    public function users(): View
    {
        return view('admin.users', ['users' => User::query()->withLastActivity()->orderBy('username')->get()]);
    }

    public function post(Request $request, Post $post): View
    {
        return view('admin.post', [
            'post' => $post->load(['author', 'images']),
            'comments' => Comment::paginateWithin($post->comments()->with('author'), $request->integer('page')),
        ]);
    }

    /**
     * Ten to a page, oldest first — the same rule the thread reads, so the two lists cannot disagree
     * about which reply came before which.
     */
    public function comments(Request $request): View
    {
        $comments = Comment::with(['post', 'author'])->oldest('created_at')->orderBy('id');

        return view('admin.comments', ['comments' => Comment::paginateWithin($comments, $request->integer('page'))]);
    }

    public function destroyPost(Post $post): RedirectResponse
    {
        $post->delete();

        return redirect()->route('admin_posts');
    }

    public function destroyComment(Comment $comment): RedirectResponse
    {
        $comment->delete();

        return redirect()->route('admin_comments');
    }
}
