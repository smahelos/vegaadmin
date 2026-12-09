@props([
    'title',
    'close',
    'description' => null,
])

{{-- A modal dialog of a Livewire component, rendered while the component keeps it open; $close is the closing action.
     showModal() makes the rest of the page inert and holds the focus; wire:ignore.self keeps it open across updates.
     A button disabled while its request runs drops the focus to the page; the dialog gives it back afterwards.
     When the component removes the dialog, the focus returns to the opening button, or to the component's status
     message when the action removed that button too (an archived row) --}}
<dialog wire:ignore.self x-data="{
        opener: document.activeElement,
        component: $el.closest('[wire\\:id]'),
        init() {
            this.$el.showModal();
            this.unhook = this.$wire.$hook('commit', ({ succeed }) => {
                const focused = document.activeElement;
                succeed(() => setTimeout(() => {
                    if (document.activeElement === document.body && this.$el.contains(focused)) {
                        focused.focus();
                    }
                }));
            });
        },
        destroy() {
            this.unhook();
            setTimeout(() => {
                if (this.opener.isConnected) {
                    this.opener.focus();
                } else {
                    this.component?.querySelector('[role=status]')?.focus();
                }
            });
        },
    }" x-id="['dialog-title', 'dialog-description']"
    x-on:cancel.prevent="$wire.call(@js($close))" x-on:click.self="$wire.call(@js($close))"
    :aria-labelledby="$id('dialog-title')" @if ($description !== null) :aria-describedby="$id('dialog-description')" @endif
    class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-lg bg-white dark:bg-gray-800 shadow-xl text-left backdrop:bg-black/50">
    <div class="p-6 space-y-4">
        <h3 :id="$id('dialog-title')" class="text-lg font-semibold text-gray-900 dark:text-white">{{ $title }}</h3>
        @if ($description !== null)
            <p :id="$id('dialog-description')" class="text-sm text-gray-600 dark:text-gray-400 whitespace-normal">{{ $description }}</p>
        @endif
        {{ $slot }}
    </div>
</dialog>
