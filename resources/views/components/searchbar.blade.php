{{-- Usage: <x-searchbar id="search" placeholder="Search tasks..." /> --}}
@props(['id' => 'search', 'placeholder' => 'Search...'])

<input type="text" id="{{ $id }}" class="form-control search-input"
    placeholder="{{ $placeholder }}" value="{{ request('search') }}">
