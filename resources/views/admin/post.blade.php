@extends('layouts.app')

@section('title', 'Admin · '.$post->title)

@section('content')
  <h2>{{ $post->title }}</h2>
  <p class="meta"><img class="avatar" src="{{ $post->author->avatarUrl() }}" alt="" width="24" height="24">{{ $post->author->username }} &middot; {{ $post->created_at->format('Y-m-d H:i') }} &middot; #{{ $post->id }}</p>
  <p class="body">{{ $post->body }}</p>
  @if ($post->images->isNotEmpty())
    <div class="post-pictures">
      @foreach ($post->images as $picture)
        <img src="{{ $picture->url() }}" alt="Picture on {{ $post->title }}" width="{{ $picture->width }}" height="{{ $picture->height }}" loading="lazy">
      @endforeach
    </div>
  @endif

  <div class="actions">
    <a href="{{ route('post_update', $post) }}">edit</a>
    <a href="{{ route('post_detail', $post) }}">view on board</a>
    <a href="{{ route('admin_posts') }}">back to posts</a>
  </div>

  <h3>Comments ({{ $comments->total() }})</h3>
  <table>
    <tr><th>Author</th><th>Body</th><th>Created</th><th></th></tr>
    @forelse ($comments as $comment)
      <tr>
        <td><img class="avatar" src="{{ $comment->author->avatarUrl() }}" alt="" width="24" height="24">{{ $comment->author->username }}</td>
        <td>{{ Str::limit($comment->body, 60, '…') }}</td>
        <td>{{ $comment->created_at->format('Y-m-d H:i') }}</td>
        <td>
          <form method="post" action="{{ route('admin_comment_delete', $comment) }}">
            @csrf
            <button type="submit">delete</button>
          </form>
        </td>
      </tr>
    @empty
      <tr><td colspan="4">No comments.</td></tr>
    @endforelse
  </table>

  @include('partials.pager', ['comments' => $comments, 'link' => fn (int $page) => route('admin_post', ['post' => $post, 'page' => $page])])
@endsection
