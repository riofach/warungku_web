@extends('layouts.app')

@section('title', 'Info Toko')

@section('content')
<div class="flex flex-col gap-4 px-4 py-6">

    {{-- Page Title --}}
    <div>
        <h1 class="text-xl font-bold text-text-primary">Info Toko</h1>
        <p class="text-sm text-text-secondary mt-1">Kontak dan informasi warung kami</p>
    </div>

    {{-- Store Info Card --}}
    <div class="bg-surface rounded-2xl border border-border shadow-sm overflow-hidden">

        {{-- Store Header --}}
        <div class="flex items-center gap-4 p-5 border-b border-border">
            <div class="w-14 h-14 shrink-0 rounded-xl bg-primary/10 flex items-center justify-center">
                <img src="{{ asset('logo-warung.png') }}" alt="Logo" class="w-10 h-10 object-contain">
            </div>
            <div>
                <h2 class="text-base font-bold text-text-primary">{{ $warungName }}</h2>
                <p class="text-xs text-text-secondary mt-0.5">Warung Sembako &amp; Kebutuhan Harian</p>
            </div>
        </div>

        <div class="divide-y divide-border">

            {{-- Address --}}
            @if($storeAddress)
            <div class="flex items-start gap-3 p-4">
                <div class="w-9 h-9 shrink-0 rounded-lg bg-blue-50 flex items-center justify-center mt-0.5">
                    <svg class="w-5 h-5 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-xs font-semibold text-text-secondary uppercase tracking-wide mb-1">Alamat</p>
                    <p class="text-sm text-text-primary leading-relaxed">{{ $storeAddress }}</p>
                </div>
            </div>
            @endif

            {{-- WhatsApp --}}
            @if($whatsappNumber)
            <div class="p-4">
                <a
                    href="https://wa.me/{{ $whatsappNumber }}?text={{ urlencode('Halo Admin, saya ingin bertanya tentang produk atau pesanan.') }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="flex items-center gap-3 w-full py-3 px-4 rounded-xl bg-[#25D366] text-white font-semibold text-sm hover:bg-[#1ebe5a] active:bg-[#18a84e] transition-colors shadow-sm"
                >
                    <svg class="w-5 h-5 shrink-0" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z"/>
                        <path d="M12 0C5.373 0 0 5.373 0 12c0 2.127.562 4.12 1.536 5.854L.057 23.882a.5.5 0 00.611.611l6.028-1.478A11.955 11.955 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 22a9.94 9.94 0 01-5.13-1.422l-.37-.22-3.528.865.882-3.53-.243-.385A10 10 0 1112 22z"/>
                    </svg>
                    <span>Hubungi via WhatsApp</span>
                    <svg class="w-4 h-4 ml-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                    </svg>
                </a>
            </div>
            @endif

        </div>
    </div>

    {{-- No contact info fallback --}}
    @if(!$storeAddress && !$whatsappNumber)
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-sm text-amber-800">
        Informasi kontak belum tersedia. Silakan kunjungi warung kami langsung.
    </div>
    @endif

</div>
@endsection
