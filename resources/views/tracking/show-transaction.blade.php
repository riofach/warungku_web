@extends('layouts.app')

@section('title', 'Struk Transaksi - ' . $transaction->code)

@section('content')
    <div class="container mx-auto px-4 py-6 max-w-2xl">

        {{-- Header --}}
        <div class="card p-5 mb-4">
            <div class="text-center mb-4">
                <p class="text-xs text-text-tertiary font-medium uppercase tracking-wide mb-1">Kode Transaksi Kasir</p>
                <div class="flex items-center justify-center gap-2">
                    <span class="text-xl font-mono font-bold text-primary tracking-wider">{{ $transaction->code }}</span>
                    <button
                        @click="navigator.clipboard.writeText('{{ $transaction->code }}'); $dispatch('toast', { message: 'Kode berhasil disalin!', type: 'success' })"
                        class="p-1.5 hover:bg-surface rounded-full transition-colors text-text-secondary hover:text-primary"
                        title="Salin Kode">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                        </svg>
                    </button>
                </div>
                <p class="text-xs text-text-secondary mt-1">
                    {{ \Carbon\Carbon::parse($transaction->created_at)->translatedFormat('d F Y, H:i') }} WIB
                </p>
            </div>

            {{-- Status Badge --}}
            <div class="w-full flex justify-center">
                <span class="inline-flex items-center gap-2 px-5 py-2 rounded-full text-sm font-semibold bg-success/15 text-success border border-success/40">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    <span class="leading-none">Transaksi Selesai</span>
                </span>
            </div>
        </div>

        {{-- Transaction Details --}}
        <div class="card p-5 mb-4">
            <h2 class="font-semibold text-sm uppercase tracking-wide text-text-secondary mb-4">
                Detail Transaksi
            </h2>

            {{-- Info --}}
            <div class="grid grid-cols-2 gap-x-4 gap-y-3 mb-4 pb-4 border-b border-border text-sm">
                <div>
                    <p class="text-text-tertiary text-xs mb-0.5">Jenis</p>
                    <p class="font-medium">Transaksi Kasir (POS)</p>
                </div>
                <div>
                    <p class="text-text-tertiary text-xs mb-0.5">Metode Bayar</p>
                    <p class="font-medium">{{ strtoupper($transaction->payment_method) }}</p>
                </div>
                @if ($transaction->payment_method === 'cash')
                    <div>
                        <p class="text-text-tertiary text-xs mb-0.5">Uang Diterima</p>
                        <p class="font-medium">Rp {{ number_format($transaction->cash_received ?? 0, 0, ',', '.') }}</p>
                    </div>
                    <div>
                        <p class="text-text-tertiary text-xs mb-0.5">Kembalian</p>
                        <p class="font-medium">Rp {{ number_format($transaction->change ?? 0, 0, ',', '.') }}</p>
                    </div>
                @endif
                <div>
                    <p class="text-text-tertiary text-xs mb-0.5">Waktu Transaksi</p>
                    <p class="font-medium">{{ \Carbon\Carbon::parse($transaction->created_at)->translatedFormat('d M Y, H:i') }}</p>
                </div>
            </div>

            {{-- Items List --}}
            <h3 class="text-sm font-medium text-text-secondary mb-3">Item Transaksi</h3>
            <div class="space-y-2 mb-4">
                @foreach ($transaction->transactionItems as $item)
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="w-6 h-6 rounded bg-primary/10 text-primary text-xs font-bold flex items-center justify-center shrink-0">
                                {{ $item->quantity }}
                            </span>
                            <span class="text-sm truncate">
                                {{ $item->item?->name ?? 'Item dihapus' }}
                                @if ($item->unit)
                                    <span class="text-text-tertiary">({{ $item->unit->label }})</span>
                                @endif
                            </span>
                        </div>
                        <span class="text-sm font-medium shrink-0 ml-2">
                            Rp {{ number_format($item->subtotal, 0, ',', '.') }}
                        </span>
                    </div>
                @endforeach
            </div>

            {{-- Total --}}
            <div class="flex items-center justify-between pt-3 border-t border-border">
                <span class="font-semibold">Total Pembayaran</span>
                <span class="font-bold text-lg text-primary">
                    Rp {{ number_format($transaction->total, 0, ',', '.') }}
                </span>
            </div>
        </div>

        {{-- Action Buttons --}}
        <div class="flex flex-col sm:flex-row gap-3">
            {{-- Download Invoice --}}
            <a href="{{ route('tracking.invoice', $transaction->code) }}"
                title="Unduh Invoice"
                class="flex items-center justify-center gap-2 flex-1 px-4 py-2.5 rounded-lg font-medium text-sm border transition-colors border-primary text-primary hover:bg-primary/10 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Download Invoice
            </a>

            {{-- Chat Admin --}}
            @php
                $waNumber = \App\Models\Setting::getValue('whatsapp_number', '');
                $waText = urlencode("Halo Admin, saya ingin menanyakan transaksi dengan kode: {$transaction->code}");
                $waUrl = $waNumber ? "https://wa.me/{$waNumber}?text={$waText}" : '#';
            @endphp
            <a href="{{ $waUrl }}"
                @if (!$waNumber) @click.prevent="$dispatch('toast', { message: 'Nomor WhatsApp belum dikonfigurasi', type: 'error' })" @endif
                target="_blank"
                class="flex items-center justify-center gap-2 flex-1 px-4 py-2.5 rounded-lg font-medium text-sm bg-[#25D366] text-white hover:bg-[#1ebe5a] transition-colors">
                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z" />
                    <path d="M12 0C5.373 0 0 5.373 0 12c0 2.127.562 4.12 1.536 5.854L.057 23.882a.5.5 0 00.611.611l6.028-1.478A11.955 11.955 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 22a9.94 9.94 0 01-5.13-1.422l-.37-.22-3.528.865.882-3.53-.243-.385A10 10 0 1112 22z" />
                </svg>
                Chat Admin
            </a>
        </div>

        {{-- Navigation Links --}}
        <div class="flex flex-col sm:flex-row gap-3 mt-4">
            <a href="{{ route('tracking.index') }}" class="btn-outline w-full text-center text-sm">
                ← Lacak Pesanan Lain
            </a>
            <a href="{{ route('home') }}" class="btn-primary w-full text-center text-sm">
                Kembali Belanja
            </a>
        </div>
    </div>
@endsection
