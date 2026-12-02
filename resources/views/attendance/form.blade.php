@extends('layouts.app')
@section('title', 'Absen — '.$event->title)
@section('content')
@php
  $categories = $categories ?? \App\Models\Category::getList();
@endphp
<div class="min-h-screen bg-gradient-to-b from-[#0F2F5B] to-[#174A9E] p-4 pb-10">
  <div class="max-w-md mx-auto">
    <div class="text-center text-white pt-4">
      <div class="w-14 h-14 mx-auto mb-2 rounded-2xl bg-white p-1.5 shadow-md flex items-center justify-center overflow-hidden">
        <img src="{{ $appLogo }}" alt="Logo" class="w-full h-full object-contain">
      </div>
      <div class="text-[10px] font-bold tracking-[0.25em] uppercase opacity-70">Rapatku · BNN</div>
      <h1 class="font-extrabold text-xl mt-1">{{ $event->title }}</h1>
      <p class="text-xs opacity-80">{{ $event->event_date->format('d M Y') }} @if($event->category) · {{ $event->category }} @endif</p>
    </div>
    <div class="card p-5 mt-4">
      @if($errors->any())
        <div class="bg-red-50 border border-red-100 text-red-700 text-sm p-3 rounded-xl">
          @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
      @endif

      <form id="absenForm" method="POST" action="{{ route('absen.store', $event->slug) }}" class="mt-1 space-y-4">
        @csrf
        @if($event->isEksternal())
          <div>
            <span class="text-sm font-bold text-[#0F2F5B]">Kategori Peserta</span>
            <div class="mt-2 grid grid-cols-2 gap-2 text-sm">
              <label class="flex items-center gap-2 border rounded-xl px-3 py-2.5 cursor-pointer has-[:checked]:border-[#174A9E] has-[:checked]:bg-[#EAF0FA]"><input type="radio" name="kategori_instansi" value="internal" {{ old('kategori_instansi') === 'internal' ? 'checked' : '' }} required class="accent-[#174A9E]"> <span class="font-semibold">Internal BNN</span></label>
              <label class="flex items-center gap-2 border rounded-xl px-3 py-2.5 cursor-pointer has-[:checked]:border-[#174A9E] has-[:checked]:bg-[#EAF0FA]"><input type="radio" name="kategori_instansi" value="eksternal" {{ old('kategori_instansi', 'eksternal') === 'eksternal' ? 'checked' : '' }} class="accent-[#174A9E]"> <span class="font-semibold">Eksternal (Tamu)</span></label>
            </div>
          </div>
        @else
          {{-- Rapat Internal: Kategori otomatis terkunci sebagai Internal BNN, pilihan eksternal disembunyikan --}}
          <input type="hidden" name="kategori_instansi" id="hiddenKategoriInstansi" value="internal">
        @endif

        <input type="hidden" name="employee_id" id="inputEmployeeId" value="{{ old('employee_id') }}">

        <div class="relative">
          <label class="text-sm font-bold text-[#0F2F5B]">Nama lengkap <span class="text-red-500">*</span></label>
          <div class="relative mt-1">
            <input name="nama" id="inputNama" value="{{ old('nama') }}" required minlength="3" maxlength="100" class="input-bnn" placeholder="Nama sesuai undangan" autocomplete="off">
            <div id="searchSpinner" class="hidden absolute right-3 top-1/2 -translate-y-1/2">
              <svg class="animate-spin h-4 w-4 text-[#174A9E]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
              </svg>
            </div>
          </div>

          {{-- Dropdown hasil pencarian pegawai --}}
          <div id="employeeDropdown" class="hidden absolute left-0 right-0 top-full mt-1 bg-white border border-slate-200 rounded-xl shadow-2xl z-50 max-h-60 overflow-y-auto divide-y divide-slate-100"></div>
        </div>
        <div id="wrapDivisi">
          <label class="text-sm font-bold text-[#0F2F5B]">Divisi / Bagian <span class="text-red-500">*</span></label>
          <select name="divisi" id="selectDivisi" class="input-bnn mt-1 cursor-pointer">
            <option value="" disabled {{ old('divisi') ? '' : 'selected' }}>-- Pilih Divisi / Bidang --</option>
            @foreach($categories as $cat)
              <option value="{{ $cat }}" {{ old('divisi') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
            @endforeach
          </select>
        </div>
        <div id="wrapInstansi">
          <label class="text-sm font-bold text-[#0F2F5B]">Asal Instansi / Lembaga / Tempat <span class="text-red-500">*</span></label>
          <input name="nama_instansi" id="inputNamaInstansi" value="{{ old('nama_instansi') }}" maxlength="150" class="input-bnn mt-1" placeholder="cth. Dinas Kesehatan / SMAN 5 / Kelurahan Barata Jaya">
        </div>
        <div id="wrapJabatan">
          <label class="text-sm font-bold text-[#0F2F5B]">Jabatan <span class="text-red-500">*</span></label>
          <input name="jabatan" id="inputJabatan" value="{{ old('jabatan') }}" required maxlength="150" class="input-bnn mt-1" placeholder="cth. Kepala BNN / Kasubbag Umum / Katim / Staf">
        </div>
        <div>
          <label class="text-sm font-bold text-[#0F2F5B]">No. HP / WA <span class="text-red-500">*</span></label>
          <div class="mt-1 flex items-stretch w-full border border-[#d7e0ef] rounded-[.8rem] bg-white overflow-hidden focus-within:border-[#174A9E] focus-within:ring-[3px] focus-within:ring-[#174A9E]/15 transition">
            <span class="inline-flex items-center px-3 bg-slate-100 text-slate-600 font-semibold text-sm border-r border-[#d7e0ef] select-none shrink-0">+62</span>
            <input type="tel" id="inputNoTelp" name="no_telp" value="{{ old('no_telp') }}" required inputmode="tel" autocomplete="tel-national" placeholder="813-xxxx-xxxx" class="w-full px-3 py-[.6rem] bg-transparent text-slate-800 placeholder:text-slate-400 focus:outline-none">
          </div>
        </div>
        <div>
          <span class="text-sm font-bold text-[#0F2F5B]">Jenis kelamin <span class="text-red-500">*</span></span>
          <div class="mt-2 flex items-center gap-6 text-sm">
            <label class="inline-flex items-center gap-2 cursor-pointer text-slate-700 hover:text-[#0F2F5B]">
              <input type="radio" name="jenis_kelamin" value="L" {{ old('jenis_kelamin')==='L'?'checked':'' }} required class="w-4 h-4 accent-[#174A9E] cursor-pointer">
              <span class="font-medium">Laki-laki</span>
            </label>
            <label class="inline-flex items-center gap-2 cursor-pointer text-slate-700 hover:text-[#0F2F5B]">
              <input type="radio" name="jenis_kelamin" value="P" {{ old('jenis_kelamin')==='P'?'checked':'' }} class="w-4 h-4 accent-[#174A9E] cursor-pointer">
              <span class="font-medium">Perempuan</span>
            </label>
          </div>
        </div>

        <div>
          <div class="flex items-center justify-between">
            <span class="text-sm font-bold text-[#0F2F5B]">Tanda tangan <span class="text-red-500">*</span> <span class="text-slate-400 font-normal">(gambar dengan jari)</span></span>
            <button type="button" id="btnClear" class="text-xs font-bold bg-[#EAF0FA] text-[#0F2F5B] rounded-lg px-3 py-1.5">Ulangi</button>
          </div>
          <canvas id="pad" class="mt-2 w-full border-2 border-dashed border-[#9DB6DD] rounded-2xl bg-white touch-none" height="220"></canvas>
          <input type="hidden" name="signature" id="signature">
          <p class="text-[11px] text-slate-400 mt-1">Coret langsung di kotak — bukan upload gambar.</p>
        </div>

        <button id="btnSubmit" class="btn-bnn w-full justify-center py-3">Simpan Kehadiran</button>
      </form>
    </div>
    <p class="text-center text-[11px] text-white/60 mt-3">Data hanya untuk arsip daftar hadir resmi.</p>
  </div>
</div>
<script src="{{ asset('js/signature_pad.min.js') }}"></script>
<script>
const canvas = document.getElementById('pad');
const pad = new SignaturePad(canvas, {backgroundColor: 'rgb(255,255,255)'});

function resizeCanvas() {
  const ratio = Math.max(window.devicePixelRatio || 1, 1);
  const data = pad.isEmpty() ? null : pad.toDataURL();
  canvas.width = canvas.offsetWidth * ratio;
  canvas.height = 220 * ratio;
  canvas.getContext('2d').scale(ratio, ratio);
  pad.clear();
  if (data) pad.fromDataURL(data);
}
window.addEventListener('resize', resizeCanvas);
resizeCanvas();
document.getElementById('btnClear').addEventListener('click', () => pad.clear());

// Toggle divisi/instansi
const radios = document.querySelectorAll('input[type=radio][name=kategori_instansi]');
const hiddenKat = document.getElementById('hiddenKategoriInstansi');

function getKategori() {
  if (hiddenKat) return hiddenKat.value;
  return document.querySelector('input[type=radio][name=kategori_instansi]:checked')?.value || 'internal';
}

// Autocomplete Pegawai Internal
const searchUrl = @json(route('absen.pegawai.search', $event->slug));
const inputNama = document.getElementById('inputNama');
const inputEmployeeId = document.getElementById('inputEmployeeId');
const employeeDropdown = document.getElementById('employeeDropdown');
const searchSpinner = document.getElementById('searchSpinner');
let searchDebounceTimer = null;

function clearEmployeeSelection() {
  if (inputEmployeeId) inputEmployeeId.value = '';
}

function selectEmployee(emp) {
  if (inputNama) inputNama.value = emp.nama_lengkap;
  if (inputEmployeeId) inputEmployeeId.value = emp.id;
  
  const inputJabatan = document.getElementById('inputJabatan');
  if (inputJabatan && emp.jabatan) {
    inputJabatan.value = emp.jabatan;
  }
  
  const selectDivisi = document.getElementById('selectDivisi');
  if (selectDivisi && emp.divisi) {
    selectDivisi.value = emp.divisi;
  }
  
  if (emp.jenis_kelamin) {
    const rad = document.querySelector(`input[name="jenis_kelamin"][value="${emp.jenis_kelamin}"]`);
    if (rad) rad.checked = true;
  }

  if (employeeDropdown) {
    employeeDropdown.classList.add('hidden');
    employeeDropdown.innerHTML = '';
  }
}

if (inputNama) {
  inputNama.addEventListener('input', function () {
    const query = this.value.trim();
    const isInternal = getKategori() === 'internal';

    // Jika sedang terpilih lalu nama diedit manual / dihapus, reset id pegawai
    if (inputEmployeeId) {
      inputEmployeeId.value = '';
    }

    if (!isInternal || query.length < 1) {
      if (employeeDropdown) {
        employeeDropdown.classList.add('hidden');
        employeeDropdown.innerHTML = '';
      }
      return;
    }

    clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(() => {
      if (searchSpinner) searchSpinner.classList.remove('hidden');
      fetch(`${searchUrl}?q=${encodeURIComponent(query)}`, {
        headers: { 'Accept': 'application/json' }
      })
        .then(res => res.json())
        .then(data => {
          if (searchSpinner) searchSpinner.classList.add('hidden');
          const emps = data.employees || [];
          if (emps.length === 0) {
            employeeDropdown.innerHTML = `
              <div class="p-3 text-xs text-slate-500 text-center">
                Nama tidak ditemukan di data pegawai.<br>
                <span class="text-slate-400">Silakan lanjutkan ketik manual.</span>
              </div>
            `;
            employeeDropdown.classList.remove('hidden');
            return;
          }

          function escapeHtml(str) {
            if (!str) return '';
            return String(str)
              .replace(/&/g, '&amp;')
              .replace(/</g, '&lt;')
              .replace(/>/g, '&gt;')
              .replace(/"/g, '&quot;')
              .replace(/'/g, '&#039;');
          }

          let html = '';
          emps.forEach(emp => {
            const badgeClass = emp.jenis_kelamin === 'L' ? 'bg-blue-100 text-blue-700' : 'bg-pink-100 text-pink-700';
            const genderText = emp.jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan';
            const safeEmp = JSON.stringify(emp).replace(/'/g, '&#39;');
            html += `
              <button type="button" class="emp-item w-full text-left px-3.5 py-2.5 hover:bg-blue-50 transition flex items-center justify-between gap-2 group" data-emp='${safeEmp}'>
                <div class="overflow-hidden">
                  <div class="text-sm font-semibold text-slate-800 group-hover:text-[#174A9E] truncate">${escapeHtml(emp.nama_lengkap)}</div>
                  <div class="text-xs text-slate-500 truncate">${escapeHtml(emp.jabatan) || '-'} · <span class="font-medium text-slate-600">${escapeHtml(emp.divisi) || '-'}</span></div>
                </div>
                <div class="shrink-0 text-[10px] font-semibold px-2 py-0.5 rounded-full ${badgeClass}">
                  ${genderText}
                </div>
              </button>
            `;
          });
          employeeDropdown.innerHTML = html;
          employeeDropdown.classList.remove('hidden');

          employeeDropdown.querySelectorAll('.emp-item').forEach(btn => {
            btn.addEventListener('click', function () {
              const empData = JSON.parse(this.getAttribute('data-emp'));
              selectEmployee(empData);
            });
          });
        })
        .catch(() => {
          if (searchSpinner) searchSpinner.classList.add('hidden');
        });
    }, 250);
  });
}

// Tutup dropdown saat klik di luar
document.addEventListener('click', function (e) {
  if (employeeDropdown && !employeeDropdown.contains(e.target) && e.target !== inputNama) {
    employeeDropdown.classList.add('hidden');
  }
});

function toggleFields() {
  const v = getKategori();
  const isInternal = v === 'internal';
  const wrapDivisi = document.getElementById('wrapDivisi');
  const wrapInstansi = document.getElementById('wrapInstansi');
  const wrapJabatan = document.getElementById('wrapJabatan');
  const selectDivisi = document.getElementById('selectDivisi');
  const inputInstansi = document.getElementById('inputNamaInstansi');
  const inputJabatan = document.getElementById('inputJabatan');

  if (wrapDivisi) wrapDivisi.style.display = isInternal ? '' : 'none';
  if (wrapInstansi) wrapInstansi.style.display = isInternal ? 'none' : '';
  if (wrapJabatan) wrapJabatan.style.display = '';
  if (selectDivisi) selectDivisi.required = isInternal;
  if (inputInstansi) inputInstansi.required = !isInternal;
  if (inputJabatan) {
    inputJabatan.required = true;
    inputJabatan.placeholder = isInternal
      ? 'cth. Kepala BNN / Kasubbag Umum / Katim / Staf'
      : 'cth. Kepala Dinas / Camat / Guru / Anggota';
  }

  if (!isInternal) {
    if (employeeDropdown) employeeDropdown.classList.add('hidden');
    clearEmployeeSelection();
  }
}
radios.forEach(r => r.addEventListener('change', toggleFields));
toggleFields();

// Format otomatis nomor HP lokal (prefix +62 terkunci)
const inputNoTelp = document.getElementById('inputNoTelp');

function extractLocalPhoneDigits(raw) {
  let digits = String(raw || '').replace(/\D/g, '');
  if (digits.startsWith('62')) {
    digits = digits.slice(2);
  }
  digits = digits.replace(/^0+/, '');
  return digits.slice(0, 13);
}

function formatLocalPhoneDisplay(raw) {
  const d = extractLocalPhoneDigits(raw);
  if (d.length <= 3) return d;
  if (d.length <= 7) return d.slice(0, 3) + '-' + d.slice(3);
  return d.slice(0, 3) + '-' + d.slice(3, 7) + '-' + d.slice(7);
}

if (inputNoTelp) {
  if (inputNoTelp.value) {
    inputNoTelp.value = formatLocalPhoneDisplay(inputNoTelp.value);
  }
  inputNoTelp.addEventListener('input', function () {
    this.value = formatLocalPhoneDisplay(this.value);
  });
}

document.getElementById('absenForm').addEventListener('submit', function (e) {
  if (pad.isEmpty()) {
    e.preventDefault();
    if (typeof showNotificationModal === 'function') {
      showNotificationModal({
        type: 'warning',
        title: 'Tanda Tangan Diperlukan',
        message: 'Silakan bubuhkan tanda tangan Anda terlebih dahulu sebelum mengirim kehadiran.'
      });
    } else {
      alert('Silakan gambar tanda tangan dulu.');
    }
    return;
  }
  // Perkecil ke lebar 600px agar PNG kecil (HP DPR tinggi).
  const src = pad.toDataURL('image/png');
  const img = new Image();
  e.preventDefault();
  img.onload = function () {
    const scale = Math.min(1, 600 / img.width);
    const c = document.createElement('canvas');
    c.width = Math.round(img.width * scale);
    c.height = Math.round(img.height * scale);
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, c.width, c.height);
    ctx.drawImage(img, 0, 0, c.width, c.height);
    document.getElementById('signature').value = c.toDataURL('image/png');
    if (inputNoTelp) {
      const localDigits = extractLocalPhoneDigits(inputNoTelp.value);
      inputNoTelp.value = localDigits ? ('62' + localDigits) : '';
    }
    const btn = document.getElementById('btnSubmit');
    btn.disabled = true; btn.textContent = 'Menyimpan…';
    e.target.submit();
  };
  img.src = src;
});
</script>
@endsection
