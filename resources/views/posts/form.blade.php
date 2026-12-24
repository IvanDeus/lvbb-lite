@extends('layouts.app')

@section('title', $editing ? 'Edit post' : 'New post')

@section('content')
  <h2>{{ $editing ? 'Edit post' : 'New post' }}</h2>

  <form method="post" action="{{ $editing ? route('post_update_store', $post) : route('post_store') }}" enctype="multipart/form-data">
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
    <fieldset class="picture-field">
      <legend>Add pictures</legend>
      @error('images')<p class="errorlist">{{ $message }}</p>@enderror
      @foreach ($errors->get('images.*') as $messages)
        @foreach ($messages as $message)
          <p class="errorlist">{{ $message }}</p>
        @endforeach
      @endforeach
      <input class="field" type="file" name="images[]" id="images" accept="image/jpeg,image/png,image/webp" multiple>
      <p class="meta">JPG, PNG or WebP, resized to fit 400&times;300 px. The upload folder is capped at 1 GB.</p>
    </fieldset>
    @if ($post->exists && $post->images->isNotEmpty())
      <fieldset class="picture-remove">
        <legend>Pictures on this post</legend>
        @error('remove_images')<p class="errorlist">{{ $message }}</p>@enderror
        @foreach ($errors->get('remove_images.*') as $messages)
          @foreach ($messages as $message)
            <p class="errorlist">{{ $message }}</p>
          @endforeach
        @endforeach
        <div class="picture-choices">
          @foreach ($post->images as $picture)
            <label class="picture-choice">
              <img src="{{ $picture->url() }}" alt="Picture on {{ $post->title }}" width="{{ $picture->width }}" height="{{ $picture->height }}" loading="lazy">
              <span><input type="checkbox" name="remove_images[]" value="{{ $picture->id }}" @checked(in_array($picture->id, array_map('intval', (array) old('remove_images', []))))> remove picture</span>
            </label>
          @endforeach
        </div>
      </fieldset>
    @endif
    <button type="submit">{{ $editing ? 'Save' : 'Publish' }}</button>
  </form>
@endsection
