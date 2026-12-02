@props(['id' => 'modal', 'title' => ''])

<div class="modal" id="{{ $id }}">
    <div class="modal-content">

        <div class="modal-header">
            <h2>{{ $title }}</h2>
            <button type="button" class="modal-close">&times;</button>
        </div>

        {{-- The partial view from the controller is loaded in here --}}
        <div class="modal-body"></div>

    </div>
</div>
