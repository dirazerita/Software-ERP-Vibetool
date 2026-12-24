<x-filament-panels::page>
    <form wire:submit="simpan" class="space-y-4">
        {{ $this->form }}
        <button class="erp-tombol utama" wire:loading.attr="disabled">Simpan pengaturan</button>
    </form>
</x-filament-panels::page>
