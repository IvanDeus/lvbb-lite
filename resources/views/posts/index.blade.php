@extends('layouts.app')

@section('content')
  @if ($sectionGroups->isNotEmpty() || $unsectioned->isNotEmpty())
    <div class="section-tools">
      <button type="button" data-section-toggle="open">Expand all</button>
      <button type="button" data-section-toggle="close">Collapse all</button>
    </div>
    @foreach ($sectionGroups as $group)
      <details class="post-section" data-section-id="{{ $group['section']->id }}" open>
        <summary>
          <span class="section-name">{{ $group['section']->name }}</span>
          <span class="section-count">{{ $group['posts']->count() }} {{ Str::plural('post', $group['posts']->count()) }}</span>
        </summary>
        <div class="section-posts">
          @forelse ($group['posts'] as $post)
            @include('posts._summary', ['post' => $post])
          @empty
            <p class="section-empty">No posts in this section yet.</p>
          @endforelse
        </div>
      </details>
    @endforeach
    @if ($unsectioned->isNotEmpty())
      <details class="post-section" data-section-id="uncategorized" open>
        <summary>
          <span class="section-name">Uncategorized</span>
          <span class="section-count">{{ $unsectioned->count() }} {{ Str::plural('post', $unsectioned->count()) }}</span>
        </summary>
        <div class="section-posts">
          @foreach ($unsectioned as $post)
            @include('posts._summary', ['post' => $post])
          @endforeach
        </div>
      </details>
    @endif
  @else
    <p>Nothing on the board yet. <a href="{{ route('post_create') }}">Post something</a>.</p>
  @endif

  <script>
    (() => {
      const storageKey = 'lvbb.sections.collapsed';
      const sections = Array.from(document.querySelectorAll('details.post-section'));
      if (!sections.length) return;

      const readState = () => {
        try {
          const raw = window.localStorage.getItem(storageKey);
          const parsed = raw ? JSON.parse(raw) : {};
          return parsed && typeof parsed === 'object' ? parsed : {};
        } catch (error) {
          return {};
        }
      };
      const saveState = (state) => {
        try {
          window.localStorage.setItem(storageKey, JSON.stringify(state));
        } catch (error) {
          /* private mode or storage disabled: native <details> still collapses */
        }
      };

      const saved = readState();
      sections.forEach((section) => {
        const id = section.dataset.sectionId;
        if (Object.prototype.hasOwnProperty.call(saved, id)) {
          section.open = !saved[id];
        }
      });
      sections.forEach((section) => {
        section.addEventListener('toggle', () => {
          const state = readState();
          state[section.dataset.sectionId] = !section.open;
          saveState(state);
        });
      });
      document.querySelectorAll('[data-section-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
          const shouldOpen = button.dataset.sectionToggle === 'open';
          sections.forEach((section) => { section.open = shouldOpen; });
          const state = readState();
          sections.forEach((section) => { state[section.dataset.sectionId] = !shouldOpen; });
          saveState(state);
        });
      });
    })();
  </script>
@endsection
