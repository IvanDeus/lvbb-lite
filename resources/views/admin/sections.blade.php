@extends('layouts.app')

@section('title', 'Admin · Sections')

@section('content')
  <h2>Sections</h2>
  <p><a href="{{ route('admin_posts') }}">Posts</a> &middot; <a href="{{ route('admin_comments') }}">Comments</a> &middot; <a href="{{ route('admin_users') }}">Users</a></p>

  <form method="post" action="{{ route('admin_sections_store') }}" class="section-create">
    @csrf
    <label for="new-section-name">New section</label>
    @error('name')<p class="errorlist">{{ $message }}</p>@enderror
    <div class="actions">
      <input class="field" type="text" name="name" id="new-section-name" value="{{ old('name') }}" maxlength="150" placeholder="Section name" required>
      <button type="submit">create</button>
    </div>
  </form>

  <table>
    <tr><th>#</th><th>Name</th><th>Posts</th><th></th></tr>
    @forelse ($sections as $section)
      <tr>
        <td>{{ $loop->iteration }}</td>
        <td>
          <form method="post" action="{{ route('admin_section_update', $section) }}" class="section-rename">
            @csrf
            <input class="field" type="text" name="name" value="{{ $section->name }}" maxlength="150" required aria-label="Section name">
            <button type="submit">rename</button>
          </form>
        </td>
        <td>{{ $section->posts_count }}</td>
        <td>
          <div class="actions" style="margin-top:0">
            <form method="post" action="{{ route('admin_section_move', $section) }}">
              @csrf
              <input type="hidden" name="direction" value="up">
              <button type="submit" @disabled($loop->first)>up</button>
            </form>
            <form method="post" action="{{ route('admin_section_move', $section) }}">
              @csrf
              <input type="hidden" name="direction" value="down">
              <button type="submit" @disabled($loop->last)>down</button>
            </form>
            <form method="post" action="{{ route('admin_section_delete', $section) }}" onsubmit="return confirm('Delete this section? Its posts will stay on the board without a section.')">
              @csrf
              <button type="submit">delete</button>
            </form>
          </div>
        </td>
      </tr>
    @empty
      <tr><td colspan="4">No sections yet.</td></tr>
    @endforelse
  </table>
@endsection
