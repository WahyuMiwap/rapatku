@extends('layouts.app')
@php
  $adminEmail = auth()->user()->email ?? 'Admin';
  $adminInitial = strtoupper(substr($adminEmail, 0, 1));
  $active = $active ?? 'dashboard';
  $isSettingsGroupActive = in_array($active, ['settings', 'employees']);
@endphp
@section('content')
<div class="min-h-screen bg-[#0F2F5B] p-2 sm:p-4 lg:p-6">
  <div class="max-w-7xl mx-auto">
    <div class="flex items-start">
      {{-- Sidebar fixed (sticky di viewport, tinggi penuh agar profil di bawah) --}}
      <aside class="hidden md:flex w-56 shrink-0 flex-col py-6 pl-3 sm:pl-4 pr-0 text-white sticky top-2 sm:top-4 lg:top-6 self-start h-[calc(100vh-1rem)] sm:h-[calc(100vh-2rem)] lg:h-[calc(100vh-3rem)]">
        {{-- Bagian Atas: Brand & Menu Navigasi --}}
        <div>
          <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5 px-2">
            <div class="w-9 h-9 rounded-xl bg-white p-1 flex items-center justify-center shadow-sm shrink-0 overflow-hidden">
              <img src="{{ $appLogo }}" alt="Logo" class="w-full h-full object-contain">
            </div>
            <div>
              <div class="font-extrabold text-sm leading-none text-white tracking-wide">Rapatku</div>
              <div class="text-[10px] font-bold tracking-[0.22em] uppercase text-blue-200/70 mt-1">BNN KOTA SURABAYA</div>
            </div>
          </a>
                    <nav class="mt-8 space-y-1.5 text-xs">
            {{-- Menu 1: Kelola Rapat --}}
            <a href="{{ route('admin.dashboard') }}" class="side-link {{ in_array($active, ['dashboard', 'events', 'detail']) ? 'active' : '' }}">
              <svg class="w-4 h-4 shrink-0 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
              </svg>
              <span>Kelola Rapat</span>
            </a>

            {{-- Menu 2: Pengaturan (Accordion Group dengan Sub-Menu) --}}
            <div class="mr-3.5 space-y-1">
              <button type="button"
                      id="btnTogglePengaturan"
                      onclick="toggleSubmenuPengaturan()"
                      class="w-full flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-2xl text-xs font-bold transition cursor-pointer select-none {{ $isSettingsGroupActive ? 'bg-white/10 text-white shadow-xs' : 'text-blue-200/80 hover:bg-white/5 hover:text-white' }}">
                <div class="flex items-center gap-2.5">
                  <svg class="w-4 h-4 shrink-0 {{ $isSettingsGroupActive ? 'text-white' : 'text-blue-300/80' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                  </svg>
                  <span>Pengaturan</span>
                </div>
                <svg id="chevronPengaturan" class="w-3.5 h-3.5 shrink-0 transition-transform duration-200 {{ $isSettingsGroupActive ? 'rotate-180 text-white' : 'text-blue-300/60' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
              </button>

              {{-- Sub-Menu Items --}}
              <div id="submenuPengaturan" class="{{ $isSettingsGroupActive ? '' : 'hidden' }} ml-3 pl-2.5 border-l-2 border-white/15 space-y-1 pt-1 pb-1">
                {{-- Sub-Item 1: Data Pegawai --}}
                <a href="{{ route('admin.employees.index') }}"
                   class="sub-link-item flex items-center gap-2 px-2.5 py-1.5 rounded-xl text-xs transition {{ $active === 'employees' ? 'bg-white text-[#0F2F5B] font-extrabold shadow-sm' : 'text-blue-200/80 hover:text-white hover:bg-white/10 font-medium' }}">
                  <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                  </svg>
                  <span>Data Pegawai</span>
                </a>

                {{-- Sub-Item 2: Profil & Password --}}
                <a href="{{ route('admin.settings.index') }}#profil"
                   data-section="profil"
                   class="sub-link-item flex items-center gap-2 px-2.5 py-1.5 rounded-xl text-xs transition {{ ($active === 'settings') ? 'bg-white text-[#0F2F5B] font-extrabold shadow-sm' : 'text-blue-200/80 hover:text-white hover:bg-white/10 font-medium' }}">
                  <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                  </svg>
                  <span>Profil & Password</span>
                </a>

                @if(auth()->user()?->isSuperAdmin())
                  {{-- Sub-Item 3: Admin Panitia --}}
                  <a href="{{ route('admin.settings.index') }}#users"
                     data-section="users"
                     class="sub-link-item flex items-center gap-2 px-2.5 py-1.5 rounded-xl text-xs font-medium transition text-blue-200/80 hover:text-white hover:bg-white/10">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                    <span>Admin Panitia</span>
                  </a>

                  {{-- Sub-Item 4: Kategori Rapat --}}
                  <a href="{{ route('admin.settings.index') }}#kategori"
                     data-section="kategori"
                     class="sub-link-item flex items-center gap-2 px-2.5 py-1.5 rounded-xl text-xs font-medium transition text-blue-200/80 hover:text-white hover:bg-white/10">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                    </svg>
                    <span>Kategori Rapat</span>
                  </a>

                  {{-- Sub-Item 5: Penandatangan --}}
                  <a href="{{ route('admin.settings.index') }}#penandatangan"
                     data-section="penandatangan"
                     class="sub-link-item flex items-center gap-2 px-2.5 py-1.5 rounded-xl text-xs font-medium transition text-blue-200/80 hover:text-white hover:bg-white/10">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                    </svg>
                    <span>Penandatangan</span>
                  </a>

                  {{-- Sub-Item 6: Logo & Tampilan --}}
                  <a href="{{ route('admin.settings.index') }}#logo"
                     data-section="logo"
                     class="sub-link-item flex items-center gap-2 px-2.5 py-1.5 rounded-xl text-xs font-medium transition text-blue-200/80 hover:text-white hover:bg-white/10">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    <span>Logo & Tampilan</span>
                  </a>
                @endif
              </div>
            </div>

            {{-- Menu 3: Log Aktivitas (Khusus Superadmin) --}}
            @if(auth()->user()?->isSuperAdmin())
              <a href="{{ route('admin.logs.index') }}" class="side-link {{ $active === 'logs' ? 'active' : '' }}">
                <svg class="w-4 h-4 shrink-0 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 11-18 0z" />
                </svg>
                <span>Log Aktivitas</span>
              </a>
            @endif
          </nav>
        </div>

        {{-- Bagian Bawah: Profil Admin & Logout --}}
        <div class="mt-auto pt-4">
          <div class="mr-3 sm:mr-4 rounded-xl bg-white/5 border border-white/10 p-2.5 text-white">
            <div class="flex items-center gap-2">
              <div class="w-8 h-8 rounded-full bg-white text-[#0F2F5B] font-extrabold text-xs flex items-center justify-center shrink-0">
                {{ $adminInitial }}
              </div>
              <div class="min-w-0 flex-1">
                <div class="text-xs font-bold truncate leading-tight">{{ $adminEmail }}</div>
                <div class="text-[10px] font-semibold uppercase tracking-wider text-blue-200/80 mt-0.5 leading-tight">
                  {{ auth()->user()?->role_label ?? 'Admin' }}
                </div>
              </div>
            </div>
            <form method="POST" action="{{ route('logout') }}" class="mt-2.5">
              @csrf
              <button class="w-full text-[11px] font-bold tracking-wider uppercase bg-white/10 hover:bg-white text-white hover:text-[#0F2F5B] transition rounded-lg py-1.5 text-center">
                Logout
              </button>
            </form>
          </div>
        </div>
      </aside>

      {{-- Overlay drawer mobile (klik untuk menutup) --}}
      <div id="mobileDrawerOverlay"
           onclick="closeMobileDrawer()"
           aria-hidden="true"
           class="md:hidden fixed inset-0 z-40 bg-[#0B1F3D]/60 opacity-0 pointer-events-none transition-opacity duration-200"></div>

      {{-- Drawer navigasi mobile: sidebar geser dari kiri (khusus < md) --}}
      <aside id="mobileDrawer"
             aria-label="Menu navigasi"
             aria-hidden="true"
             class="md:hidden fixed inset-y-0 left-0 z-50 w-[280px] max-w-[85vw] bg-[#0F2F5B] text-white shadow-2xl -translate-x-full transition-transform duration-200 ease-out flex flex-col py-6 px-4 overflow-y-auto">
        {{-- Header drawer: Brand & tombol tutup --}}
        <div class="flex items-start justify-between gap-2">
          <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5 px-1">
            <div class="w-9 h-9 rounded-xl bg-white p-1 flex items-center justify-center shadow-sm shrink-0 overflow-hidden">
              <img src="{{ $appLogo }}" alt="Logo" class="w-full h-full object-contain">
            </div>
            <div>
              <div class="font-extrabold text-sm leading-none text-white tracking-wide">Rapatku</div>
              <div class="text-[10px] font-bold tracking-[0.22em] uppercase text-blue-200/70 mt-1">BNN KOTA SURABAYA</div>
            </div>
          </a>
          <button type="button"
                  onclick="closeMobileDrawer()"
                  aria-label="Tutup menu navigasi"
                  class="inline-flex items-center justify-center w-9 h-9 shrink-0 rounded-lg bg-white/10 text-white hover:bg-white/20 transition cursor-pointer">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        {{-- Menu drawer: sama dengan menu sidebar desktop --}}
        <nav class="mt-8 space-y-1.5 text-xs flex-1">
          {{-- Menu 1: Kelola Rapat --}}
          <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-2xl text-xs font-bold transition {{ in_array($active, ['dashboard', 'events', 'detail']) ? 'bg-white text-[#0F2F5B] shadow-sm' : 'text-blue-200/80 hover:bg-white/5 hover:text-white' }}">
            <svg class="w-4 h-4 shrink-0 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
            </svg>
            <span>Kelola Rapat</span>
          </a>

          {{-- Menu 2: Pengaturan (Accordion Group dengan Sub-Menu) --}}
          <div class="space-y-1">
            <button type="button"
                    id="btnTogglePengaturanMobile"
                    onclick="toggleSubmenuPengaturanMobile()"
                    class="w-full flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-2xl text-xs font-bold transition cursor-pointer select-none {{ $isSettingsGroupActive ? 'bg-white/10 text-white shadow-xs' : 'text-blue-200/80 hover:bg-white/5 hover:text-white' }}">
              <div class="flex items-center gap-2.5">
                <svg class="w-4 h-4 shrink-0 {{ $isSettingsGroupActive ? 'text-white' : 'text-blue-300/80' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <span>Pengaturan</span>
              </div>
              <svg id="chevronPengaturanMobile" class="w-3.5 h-3.5 shrink-0 transition-transform duration-200 {{ $isSettingsGroupActive ? 'rotate-180 text-white' : 'text-blue-300/60' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
              </svg>
            </button>

            {{-- Sub-Menu Items --}}
            <div id="submenuPengaturanMobile" class="{{ $isSettingsGroupActive ? '' : 'hidden' }} ml-3 pl-2.5 border-l-2 border-white/15 space-y-1 pt-1 pb-1">
              {{-- Sub-Item 1: Data Pegawai --}}
              <a href="{{ route('admin.employees.index') }}"
                 class="flex items-center gap-2 px-2.5 py-1.5 rounded-xl text-xs transition {{ $active === 'employees' ? 'bg-white text-[#0F2F5B] font-extrabold shadow-sm' : 'text-blue-200/80 hover:text-white hover:bg-white/10 font-medium' }}">
                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
                <span>Data Pegawai</span>
              </a>

              {{-- Sub-Item 2: Profil & Password --}}
              <a href="{{ route('admin.settings.index') }}#profil"
                 class="flex items-center gap-2 px-2.5 py-1.5 rounded-xl text-xs transition {{ ($active === 'settings') ? 'bg-white text-[#0F2F5B] font-extrabold shadow-sm' : 'text-blue-200/80 hover:text-white hover:bg-white/10 font-medium' }}">
                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                </svg>
                <span>Profil & Password</span>
              </a>

              @if(auth()->user()?->isSuperAdmin())
                {{-- Sub-Item 3: Admin Panitia --}}
                <a href="{{ route('admin.settings.index') }}#users"
                   class="flex items-center gap-2 px-2.5 py-1.5 rounded-xl text-xs font-medium transition text-blue-200/80 hover:text-white hover:bg-white/10">
                  <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                  </svg>
                  <span>Admin Panitia</span>
                </a>

                {{-- Sub-Item 4: Kategori Rapat --}}
                <a href="{{ route('admin.settings.index') }}#kategori"
                   class="flex items-center gap-2 px-2.5 py-1.5 rounded-xl text-xs font-medium transition text-blue-200/80 hover:text-white hover:bg-white/10">
                  <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                  </svg>
                  <span>Kategori Rapat</span>
                </a>

                {{-- Sub-Item 5: Penandatangan --}}
                <a href="{{ route('admin.settings.index') }}#penandatangan"
                   class="flex items-center gap-2 px-2.5 py-1.5 rounded-xl text-xs font-medium transition text-blue-200/80 hover:text-white hover:bg-white/10">
                  <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                  </svg>
                  <span>Penandatangan</span>
                </a>

                {{-- Sub-Item 6: Logo & Tampilan --}}
                <a href="{{ route('admin.settings.index') }}#logo"
                   class="flex items-center gap-2 px-2.5 py-1.5 rounded-xl text-xs font-medium transition text-blue-200/80 hover:text-white hover:bg-white/10">
                  <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                  </svg>
                  <span>Logo & Tampilan</span>
                </a>
              @endif
            </div>
          </div>

          {{-- Menu 3: Log Aktivitas (Khusus Superadmin) --}}
          @if(auth()->user()?->isSuperAdmin())
            <a href="{{ route('admin.logs.index') }}" class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-2xl text-xs font-bold transition {{ $active === 'logs' ? 'bg-white text-[#0F2F5B] shadow-sm' : 'text-blue-200/80 hover:bg-white/5 hover:text-white' }}">
              <svg class="w-4 h-4 shrink-0 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 11-18 0z" />
              </svg>
              <span>Log Aktivitas</span>
            </a>
          @endif
        </nav>

        {{-- Bagian Bawah: Profil Admin & Logout --}}
        <div class="mt-auto pt-4">
          <div class="rounded-xl bg-white/5 border border-white/10 p-2.5 text-white">
            <div class="flex items-center gap-2">
              <div class="w-8 h-8 rounded-full bg-white text-[#0F2F5B] font-extrabold text-xs flex items-center justify-center shrink-0">
                {{ $adminInitial }}
              </div>
              <div class="min-w-0 flex-1">
                <div class="text-xs font-bold truncate leading-tight">{{ $adminEmail }}</div>
                <div class="text-[10px] font-semibold uppercase tracking-wider text-blue-200/80 mt-0.5 leading-tight">
                  {{ auth()->user()?->role_label ?? 'Admin' }}
                </div>
              </div>
            </div>
            <form method="POST" action="{{ route('logout') }}" class="mt-2.5">
              @csrf
              <button class="w-full text-[11px] font-bold tracking-wider uppercase bg-white/10 hover:bg-white text-white hover:text-[#0F2F5B] transition rounded-lg py-1.5 text-center">
                Logout
              </button>
            </form>
          </div>
        </div>
      </aside>

      <main class="flex-1 min-w-0 bg-[#F6F8FC] rounded-[1.8rem] rounded-tl-none p-4 sm:p-6 lg:p-8 min-h-[calc(100vh-1rem)] sm:min-h-[calc(100vh-2rem)] lg:min-h-[calc(100vh-3rem)] flex flex-col justify-between">
        <div>
          <div class="flex items-center justify-between gap-3">
            <div class="flex items-center gap-2.5 min-w-0">
              <button type="button"
                      id="btnMobileNav"
                      onclick="openMobileDrawer()"
                      aria-expanded="false"
                      aria-controls="mobileDrawer"
                      aria-label="Buka menu navigasi"
                      class="md:hidden inline-flex items-center justify-center w-9 h-9 shrink-0 rounded-lg bg-white border border-slate-200 text-[#0F2F5B] hover:bg-slate-50 transition cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
              </button>
              <div class="flex items-center gap-2 text-[11px] font-bold tracking-[0.18em]">
                @hasSection('breadcrumb')
                  @yield('breadcrumb')
                @else
                  <span class="text-[#0F2F5B]">{{ strtoupper($__env->yieldContent('title', 'Dashboard')) }}</span>
                @endif
              </div>
            </div>
            <div class="flex items-center gap-2">
              @hasSection('header_actions')
                @yield('header_actions')
              @endif
            </div>
          </div>

          @yield('admin')
        </div>

        <p class="mt-6 text-center text-[11px] text-slate-400">Rapatku · Daftar Hadir Digital · Biru BNN #174A9E</p>
      </main>
    </div>
  </div>
</div>

<script>
function openMobileDrawer() {
  const drawer = document.getElementById('mobileDrawer');
  const overlay = document.getElementById('mobileDrawerOverlay');
  const btn = document.getElementById('btnMobileNav');
  if (!drawer) return;

  drawer.classList.remove('-translate-x-full');
  drawer.setAttribute('aria-hidden', 'false');
  if (overlay) overlay.classList.remove('opacity-0', 'pointer-events-none');
  document.body.classList.add('overflow-hidden');
  if (btn) btn.setAttribute('aria-expanded', 'true');
}

function closeMobileDrawer() {
  const drawer = document.getElementById('mobileDrawer');
  const overlay = document.getElementById('mobileDrawerOverlay');
  const btn = document.getElementById('btnMobileNav');
  if (!drawer || drawer.classList.contains('-translate-x-full')) return;

  drawer.classList.add('-translate-x-full');
  drawer.setAttribute('aria-hidden', 'true');
  if (overlay) overlay.classList.add('opacity-0', 'pointer-events-none');
  document.body.classList.remove('overflow-hidden');
  if (btn) btn.setAttribute('aria-expanded', 'false');
}

function toggleSubmenuPengaturanMobile() {
  const submenu = document.getElementById('submenuPengaturanMobile');
  const chevron = document.getElementById('chevronPengaturanMobile');
  if (submenu) {
    const isClosed = submenu.classList.contains('hidden');
    if (isClosed) {
      submenu.classList.remove('hidden');
      if (chevron) chevron.classList.add('rotate-180');
    } else {
      submenu.classList.add('hidden');
      if (chevron) chevron.classList.remove('rotate-180');
    }
  }
}

document.addEventListener('DOMContentLoaded', () => {
  const drawer = document.getElementById('mobileDrawer');

  if (drawer) {
    drawer.querySelectorAll('a').forEach(link => {
      link.addEventListener('click', closeMobileDrawer);
    });
  }

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      closeMobileDrawer();
    }
  });
});

function toggleSubmenuPengaturan() {
  const submenu = document.getElementById('submenuPengaturan');
  const chevron = document.getElementById('chevronPengaturan');
  if (submenu) {
    const isClosed = submenu.classList.contains('hidden');
    if (isClosed) {
      submenu.classList.remove('hidden');
      if (chevron) chevron.classList.add('rotate-180');
    } else {
      submenu.classList.add('hidden');
      if (chevron) chevron.classList.remove('rotate-180');
    }
  }
}

// Helper: set link sub-menu aktif (latar putih dengan teks gelap)
function setActiveSubmenu(targetLink) {
  if (!targetLink) return;
  const allSubLinks = document.querySelectorAll('#submenuPengaturan .sub-link-item');
  allSubLinks.forEach(el => {
    el.classList.remove('bg-white', 'text-[#0F2F5B]', 'font-extrabold', 'shadow-sm');
    if (!el.classList.contains('text-blue-200/80')) el.classList.add('text-blue-200/80');
    if (!el.classList.contains('font-medium')) el.classList.add('font-medium');
  });
  targetLink.classList.remove('text-blue-200/80', 'font-medium');
  targetLink.classList.add('bg-white', 'text-[#0F2F5B]', 'font-extrabold', 'shadow-sm');
}

// Inisialisasi navigasi sub-menu & scrollspy di halaman pengaturan
document.addEventListener('DOMContentLoaded', () => {
  const isSettingsPage = window.location.pathname.includes('/admin/settings');
  const subLinks = document.querySelectorAll('#submenuPengaturan .sub-link-item');

  function updateActiveByHash() {
    if (!isSettingsPage) return;
    const hash = window.location.hash.replace('#', '');
    if (hash) {
      const matchLink = document.querySelector(`#submenuPengaturan a[data-section="${hash}"]`);
      if (matchLink) {
        setActiveSubmenu(matchLink);
        return;
      }
    }
    const profilLink = document.querySelector('#submenuPengaturan a[data-section="profil"]');
    if (profilLink) {
      setActiveSubmenu(profilLink);
    }
  }

  // 1. Sinkronisasi aktif saat halaman pertama dibuka
  updateActiveByHash();

  // 2. Sinkronisasi saat URL hash berubah
  window.addEventListener('hashchange', updateActiveByHash);

  // 3. Listener klik pada sub-menu (pindah warna putih langsung & smooth scroll)
  let isScrollingFromClick = false;
  let scrollTimer = null;

  subLinks.forEach(link => {
    link.addEventListener('click', function (e) {
      const sectionId = this.dataset.section;
      if (sectionId && isSettingsPage) {
        const targetEl = document.getElementById(sectionId);
        if (targetEl) {
          e.preventDefault();
          setActiveSubmenu(this);

          isScrollingFromClick = true;
          clearTimeout(scrollTimer);
          scrollTimer = setTimeout(() => {
            isScrollingFromClick = false;
          }, 800);

          history.pushState(null, null, '#' + sectionId);
          targetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      }
    });
  });

  // 4. ScrollSpy: warna putih otomatis mengikuti section yang sedang dilihat saat di-scroll
  if (isSettingsPage && 'IntersectionObserver' in window) {
    const sectionIds = ['profil', 'users', 'kategori', 'penandatangan', 'logo'];
    const sections = sectionIds
      .map(id => document.getElementById(id))
      .filter(el => el !== null);

    const observer = new IntersectionObserver((entries) => {
      if (isScrollingFromClick) return;

      const intersecting = entries.filter(entry => entry.isIntersecting);
      if (intersecting.length > 0) {
        intersecting.sort((a, b) => Math.abs(a.boundingClientRect.top) - Math.abs(b.boundingClientRect.top));
        const activeId = intersecting[0].target.id;
        const matchLink = document.querySelector(`#submenuPengaturan a[data-section="${activeId}"]`);
        if (matchLink) {
          setActiveSubmenu(matchLink);
        }
      }
    }, {
      root: null,
      rootMargin: '-10% 0px -60% 0px',
      threshold: [0, 0.25, 0.5, 0.75]
    });

    sections.forEach(sec => observer.observe(sec));
  }
});
</script>
@endsection
