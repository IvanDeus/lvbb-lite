@extends('layouts.app')

@section('title', $editing ? 'Edit post' : 'New post')

@section('content')
  <h2>{{ $editing ? 'Edit post' : 'New post' }}</h2>

  <form method="post" action="{{ $editing ? route('post_update_store', $post) : route('post_store') }}">
    @csrf
    <p>
      <label for="title">Title</label>
      @error('title')<p class="errorlist">{{ $message }}</p>@enderror
      <input class="field" type="text" name="title" id="title" placeholder="Title"
             value="{{ old('title', $post->title) }}" maxlength="200" required>
    </p>
    <p>
      <label for="body">Body</label>
      @error('body')<p class="errorlist">{{ $message }}</p>@enderror
      <textarea class="field" name="body" id="body" rows="8" placeholder="What is on the board?" required>{{ old('body', $post->body) }}</textarea>
    </p>
    <p>
      <label for="section_id">Section</label>
      @error('section_id')<p class="errorlist">{{ $message }}</p>@enderror
      <select class="field" name="section_id" id="section_id">
        <option value="" @selected((string) old('section_id', $post->section_id) === '')>No section</option>
        @foreach ($sections as $section)
          <option value="{{ $section->id }}" @selected((string) old('section_id', $post->section_id) === (string) $section->id)>{{ $section->name }}</option>
        @endforeach
      </select>
    </p>
    <button type="submit">{{ $editing ? 'Save' : 'Publish' }}</button>
  </form>
@endsection
