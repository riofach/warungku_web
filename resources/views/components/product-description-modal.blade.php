{{-- Product Description Modal: muncul saat klik eye-button pada product card --}}
<div
    x-data="productDescriptionModal()"
    x-show="open"
    @open-description-modal.window="openWith($event.detail)"
    @keydown.escape.window="close()"
    class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-4 bg-black/50 backdrop-blur-sm"
    x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition ease-in duration-150"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    style="display:none;"
>
    <div
        class="bg-surface rounded-2xl shadow-xl w-full max-w-sm max-h-[80vh] flex flex-col overflow-hidden"
        @click.outside="close()"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-4"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 translate-y-4"
    >
        <!-- Header -->
        <div class="flex items-center justify-between p-4 border-b border-border shrink-0">
            <div>
                <p class="text-xs text-text-secondary mb-0.5">Deskripsi Produk</p>
                <h3 class="font-bold text-text-primary" x-text="item.name"></h3>
            </div>
            <button
                @click="close()"
                class="w-8 h-8 flex items-center justify-center rounded-full hover:bg-background transition-colors text-text-secondary"
            >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <!-- Body (scrollable) -->
        <div class="overflow-y-auto flex-1">
            <!-- Product Image -->
            <template x-if="item.imageUrl">
                <div class="aspect-video bg-gray-100 overflow-hidden">
                    <img
                        :src="item.imageUrl"
                        :alt="item.name"
                        class="w-full h-full object-cover"
                    >
                </div>
            </template>

            <!-- Description Text -->
            <div class="p-4">
                <p class="text-sm text-text-primary leading-relaxed whitespace-pre-line" x-text="item.description"></p>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    function productDescriptionModal() {
        return {
            open: false,
            item: { name: '', description: '', imageUrl: null },

            openWith(detail) {
                this.item = detail;
                this.open = true;
            },

            close() {
                this.open = false;
            },
        };
    }
</script>
@endpush
