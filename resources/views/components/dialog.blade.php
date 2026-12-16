@props([
    'title',
    'close',
    'description' => null,
    'wide' => false,
])

{{-- A modal dialog of a Livewire component, rendered while the component keeps it open; $close is the closing action.
     showModal() makes the rest of the page inert and holds the focus; it runs after Alpine's bindings, so the dialog
     has its name and records the first focus. wire:ignore.self keeps it open across updates.
     A button disabled while its request runs drops the focus to the page; the dialog gives it back afterwards.
     When the component removes the dialog, the focus returns to the opening button, or to the component's status
     message when the action removed that button too (an archived row) or the browser did not focus it (Safari).
     A click closes the dialog only when it starts and ends on the backdrop, not when a drag crosses the panel's edge.
     A wide dialog holds a group of form fields --}}
<dialog wire:ignore.self x-data="{
        opener: document.activeElement,
        focused: null,
        onBackdrop: false,
        component: $el.closest('[wire\\:id]'),
        init() {
            this.$nextTick(() => this.$el.showModal());
            this.unhook = this.$wire.$hook('commit', ({ succeed }) => {
                succeed(() => setTimeout(() => {
                    if (document.activeElement === document.body) {
                        this.focused?.focus();
                    }
                }));
            });
        },
        destroy() {
            this.unhook();
            setTimeout(() => {
                if (this.opener !== document.body && this.opener.isConnected) {
                    this.opener.focus();
                } else {
                    this.component?.querySelector('[role=status]')?.focus();
                }
            });
        },
    }" x-id="['dialog-title', 'dialog-description']"
    x-on:focusin="focused = $event.target" x-on:cancel.prevent="$wire.call(@js($close))" x-on:mousedown="onBackdrop = $event.target === $el" x-on:mouseup="onBackdrop = onBackdrop && $event.target === $el"
    x-on:click.self="onBackdrop && $wire.call(@js($close))"
    :aria-labelledby="$id('dialog-title')" @if ($description !== null) :aria-describedby="$id('dialog-description')" @endif
    @class([
        'm-auto w-[calc(100%-2rem)] rounded-lg bg-white dark:bg-gray-800 shadow-xl text-left backdrop:bg-black/50',
        'max-w-3xl' => $wide,
        'max-w-lg' => ! $wide,
    ])>
    <div class="p-6 space-y-4">
        <h3 :id="$id('dialog-title')" class="text-lg font-semibold text-gray-900 dark:text-white">{{ $title }}</h3>
        @if ($description !== null)
            <p :id="$id('dialog-description')" class="text-sm text-gray-600 dark:text-gray-400 whitespace-normal">{{ $description }}</p>
        @endif
        {{ $slot }}
    </div>
</dialog>
