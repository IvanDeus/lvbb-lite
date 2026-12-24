<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title', 'Bulletin Board')</title>
  <style>
    :root { color-scheme: light dark; }
    body { font-family: system-ui, sans-serif; max-width: 760px; margin: 0 auto; padding: 1.5rem 1rem; line-height: 1.5; }
    header { border-bottom: 2px solid currentColor; padding-bottom: .5rem; margin-bottom: 1.5rem; }
    .header-row { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; }
    header h1 { font-size: 1.25rem; margin: 0; }
    .header-actions { display: flex; flex-wrap: wrap; align-items: baseline; gap: .35rem 1rem; margin-top: .5rem; }
    .header-row .header-actions { margin-top: 0; }
    a { color: #0a6cff; }
    .post, .comment { border: 1px solid rgba(128,128,128,.4); border-radius: .5rem; padding: .75rem 1rem; margin-bottom: .75rem; }
    .post h2, .comment h3 { margin: 0 0 .35rem; font-size: 1.05rem; }
    .section-tools { display: flex; gap: .5rem; margin: 0 0 .75rem; }
    .post-section { border: 1px solid rgba(128,128,128,.4); border-radius: .5rem; padding: 1px; margin-bottom: .75rem; }
    .post-section > summary { cursor: pointer; padding: .25rem .35rem; font-weight: 600; }
    .post-section > summary .section-count { margin-left: .35rem; font-size: .8rem; font-weight: 400; opacity: .7; }
    .section-posts { margin-top: .5rem; }
    .post-section .post:last-child { margin-bottom: 0; }
    .section-empty { font-size: .9rem; opacity: .7; margin: .25rem 0; }
    .section-create { margin-bottom: 1rem; }
    .section-rename { display: flex; gap: .4rem; align-items: center; }
    .section-create .field, .section-rename .field { width: auto; margin: 0; }
    .meta { font-size: .8rem; opacity: .7; margin-bottom: .5rem; }
    .avatar { width: 1.5rem; height: 1.5rem; border-radius: 50%; vertical-align: -.35rem; margin-right: .3rem; }
    .avatar-full { border-radius: 50%; }
    .avatar-picker { border: 0; padding: 0; margin: .35rem 0 .75rem; }
    .avatars { display: flex; flex-wrap: wrap; gap: .75rem; margin: .35rem 0 .75rem; }
    .avatars label { display: flex; flex-direction: column; align-items: center; gap: .2rem; font-size: .75rem; cursor: pointer; }
    .avatars img { border: 1px solid rgba(128,128,128,.4); border-radius: 50%; }
    .body { white-space: pre-wrap; margin: 0 0 .5rem; }
    .post-pictures { display: flex; flex-wrap: wrap; gap: .5rem; margin: .25rem 0 .5rem; }
    .post-pictures img { max-width: 100%; height: auto; border: 1px solid rgba(128,128,128,.4); border-radius: .35rem; }
    .picture-field, .picture-remove { border: 1px solid rgba(128,128,128,.4); border-radius: .5rem; padding: .5rem .75rem; margin: 0 0 .75rem; }
    .picture-field legend, .picture-remove legend { font-weight: 600; padding: 0 .25rem; }
    .picture-choices { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: .5rem; }
    .picture-choice { display: flex; flex-direction: column; gap: .25rem; font-size: .8rem; }
    .picture-choice img { max-width: 160px; height: auto; border: 1px solid rgba(128,128,128,.4); border-radius: .35rem; }
    .field { display: block; width: 100%; box-sizing: border-box; font: inherit; padding: .5rem; margin: .35rem 0 .75rem; }
    .actions { display: flex; gap: .75rem; align-items: center; margin-top: .5rem; }
    .pager { display: flex; gap: .75rem; align-items: center; font-size: .85rem; margin: .75rem 0; }
    .pager-off { opacity: .5; }
    .errorlist { color: #c00; margin: 0 0 .5rem; }
    .messages { border: 1px solid rgba(128,128,128,.4); border-radius: .5rem; padding: .5rem .75rem; font-size: .9rem; margin: 0 0 1rem; }
    table { border-collapse: collapse; width: 100%; }
    th, td { text-align: left; padding: .35rem .5rem; border-bottom: 1px solid rgba(128,128,128,.4); font-size: .9rem; }
    footer { margin-top: 2.5rem; padding-top: .75rem; border-top: 1px solid rgba(128,128,128,.4); font-size: .8rem; opacity: .7; text-align: center; }
    .stats { width: fit-content; margin: 0 auto .75rem; border: 1px solid rgba(128,128,128,.4); border-radius: .5rem; padding: .4rem .75rem; font-size: .85rem; }
  </style>
  @yield('head')
</head>
<body>
  <header>
    <div class="header-row">
      <h1><a href="{{ route('post_list') }}" style="color:inherit;text-decoration:none">Bulletin Board</a></h1>
      @auth
        <span>hi, <a href="{{ route('profile') }}"><img class="avatar" src="{{ auth()->user()->avatarUrl() }}" alt="" width="24" height="24">{{ auth()->user()->username }}</a></span>
      @else
        <span class="header-actions">
          <a href="{{ route('login') }}">log in</a>
          <a href="{{ route('signup') }}">sign up</a>
        </span>
      @endauth
    </div>
    @auth
      <nav class="header-actions">
        <a href="{{ route('post_create') }}">new post</a>
        @if (auth()->user()->is_staff)
          <a href="{{ route('admin_posts') }}">admin</a>
        @endif
        <form method="post" action="{{ route('logout') }}" style="display:inline">
          @csrf
          <button type="submit" style="all:unset;cursor:pointer;color:#0a6cff;text-decoration:underline">log out</button>
        </form>
      </nav>
    @endauth
  </header>

  @if (session('status'))
    <p class="messages">{{ session('status') }}</p>
  @endif

  @yield('content')

  <footer>
    @include('partials.stats')
    Designed and developed by <a href="https://github.com/IvanDeus" target="_blank">Ivan Deus</a>
  </footer>
</body>
</html>
