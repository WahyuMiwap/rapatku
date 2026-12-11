@extends('layouts.admin', ['active' => 'archives'])
@section('title', 'Arsip Tahunan — Rapatku')
@section('breadcrumb')
  <a href="{{ route('admin.dashboard') }}" class="text-slate-400">KELOLA RAPAT</a>
  <span class="text-slate-300">/</span>
  <span class="text-[#0F2F5B]">ARSIP TAHUNAN</span>
@endsection
@section('admin')
<div class="mt-4 space-y-4">
  <section class="rounded-3xl bg-gradient-to-br from-[#174A9E] via-[#123E85] to-[#0F2F5B] text-white p-6 sm:p-8 relative overflow-hidden shadow-sm">
    <div class="absolute -right-16 -top-16 w-64 h-64 rounded-full bg-white/10 pointer-events-none"></div>
    <div class="relative">
      <div class="text-xs font-semibold tracking-[0.2em] uppercase opacity-70">Retensi Data Rapatku</div>
      <h1 class="mt-2 text-3xl font-extrabold">Arsip Tahunan</h1>
      <p class="mt-2 max-w-3xl text-sm text-blue-100 leading-relaxed">
        Data rapat tahun sebelumnya dapat diunduh sebagai satu ZIP berisi PDF rekap, CSV peserta, metadata, dan manifest.
        Tanda tangan peserta sudah tertanam di PDF dan tidak disertakan sebagai file gambar terpisah.
        Setelah arsip diperiksa dan dikonfirmasi, data lama masuk masa tenggang {{ $graceDays }} hari sebelum dihapus permanen.
      </p>
    </div>
  </section>

  @if($errors->any())
    <div class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
      {{ $errors->first() }}
    </div>
  @endif

  @forelse($archives as $archive)
    <section class="card p-5 sm:p-6">
      <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-5">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-xl font-extrabold text-[#0F2F5B]">Arsip {{ $archive->year }}</h2>
            <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-extrabold
              {{ $archive->status === 'ready' ? 'bg-amber-50 text-amber-700 border border-amber-200' : '' }}
              {{ $archive->status === 'downloaded' ? 'bg-sky-50 text-sky-700 border border-sky-200' : '' }}
              {{ $archive->status === 'confirmed' ? 'bg-red-50 text-red-700 border border-red-200' : '' }}
              {{ $archive->status === 'purged' ? 'bg-slate-100 text-slate-600 border border-slate-200' : '' }}">
              {{ $archive->status_label }}
            </span>
          </div>

          <div class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
            <div class="rounded-2xl bg-slate-50 border border-slate-100 p-3">
              <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Rapat</div>
              <div class="mt-1 font-extrabold text-[#0F2F5B]">{{ number_format($archive->event_count) }}</div>
            </div>
            <div class="rounded-2xl bg-slate-50 border border-slate-100 p-3">
              <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Peserta</div>
              <div class="mt-1 font-extrabold text-[#0F2F5B]">{{ number_format($archive->attendee_count) }}</div>
            </div>
            <div class="rounded-2xl bg-slate-50 border border-slate-100 p-3">
              <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Diunduh</div>
              <div class="mt-1 font-semibold text-slate-700">
                {{ $archive->downloaded_at ? \App\Support\LocalTime::format($archive->downloaded_at, 'd M Y H:i') . ' WIB' : '-' }}
              </div>
            </div>
            <div class="rounded-2xl bg-slate-50 border border-slate-100 p-3">
              <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Hapus permanen</div>
              <div class="mt-1 font-semibold text-slate-700">
                @if($archive->status === 'purged')
                  {{ $archive->purged_at ? \App\Support\LocalTime::format($archive->purged_at, 'd M Y H:i') . ' WIB' : '-' }}
                @elseif($archive->purge_after)
                  {{ \App\Support\LocalTime::format($archive->purge_after, 'd M Y H:i') . ' WIB' }}
                @else
                  Setelah konfirmasi + {{ $graceDays }} hari
                @endif
              </div>
            </div>
          </div>

          @if($archive->checksum)
            <p class="mt-3 break-all text-[11px] text-slate-400">
              SHA-256 unduhan terakhir: <span class="font-mono">{{ $archive->checksum }}</span>
            </p>
          @endif
        </div>

        <div class="w-full lg:w-80 shrink-0 space-y-3">
          @if(in_array($archive->status, ['ready', 'downloaded'], true))
            <a href="{{ route('admin.archives.download', $archive->year) }}"
               class="btn-bnn w-full !py-3 text-xs inline-flex items-center justify-center gap-2">
              Unduh Arsip {{ $archive->year }} (.zip)
            </a>
          @endif

          @if($archive->status === 'downloaded')
            <form method="POST" action="{{ route('admin.archives.confirm', $archive->year) }}"
                  class="rounded-2xl border border-amber-200 bg-amber-50 p-4 space-y-3">
              @csrf
              <label class="flex items-start gap-2 text-xs leading-relaxed text-amber-900">
                <input type="checkbox" name="archive_checked" value="1" required class="mt-0.5">
                <span>Saya sudah membuka arsip, memeriksa kelengkapannya, dan menyimpannya di tempat yang aman.</span>
              </label>
              <div>
                <label class="text-xs font-bold text-amber-900">Ketik tahun {{ $archive->year }} untuk konfirmasi</label>
                <input type="number" name="confirmation_year" required inputmode="numeric"
                       placeholder="{{ $archive->year }}" class="input-bnn mt-1 bg-white">
              </div>
              <button type="submit" class="w-full rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-extrabold px-4 py-3 transition cursor-pointer">
                Konfirmasi & Mulai Masa Tenggang
              </button>
              <p class="text-[11px] leading-relaxed text-amber-800">
                Data {{ $archive->year }} akan disembunyikan dari dashboard dan dihapus permanen setelah {{ $graceDays }} hari bila tidak dipulihkan.
              </p>
            </form>
          @elseif($archive->status === 'confirmed')
            <form method="POST" action="{{ route('admin.archives.restore', $archive->year) }}"
                  data-confirm="Pulihkan data tahun {{ $archive->year }} dari masa tenggang penghapusan?"
                  data-confirm-title="Pulihkan Arsip"
                  data-confirm-btn="Ya, Pulihkan">
              @csrf
              <button type="submit" class="btn-soft w-full !py-3 text-xs">Pulihkan Data {{ $archive->year }}</button>
            </form>
          @elseif($archive->status === 'ready')
            <p class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs leading-relaxed text-slate-600">
              Unduh dan periksa arsip terlebih dahulu. Tombol konfirmasi akan muncul setelah unduhan tercatat.
            </p>
          @elseif($archive->status === 'purged')
            <p class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs leading-relaxed text-slate-600">
              Data tahun ini sudah dihapus permanen dari Rapatku. Salinan yang tersisa adalah arsip ZIP yang sebelumnya diunduh admin.
            </p>
          @endif
        </div>
      </div>
    </section>
  @empty
    <section class="card p-8 text-center">
      <h2 class="font-extrabold text-[#0F2F5B]">Belum ada arsip tahunan</h2>
      <p class="mt-2 text-sm text-slate-500">
        Notifikasi akan muncul ketika ada data rapat dari tahun sebelumnya yang belum diarsipkan.
      </p>
    </section>
  @endforelse
</div>
@endsection
