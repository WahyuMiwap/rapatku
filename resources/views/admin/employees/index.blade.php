@extends('layouts.admin', ['active' => 'employees'])
@section('title', 'Data Pegawai BNN — Rapatku')

@section('breadcrumb')
  <a href="{{ route('admin.dashboard') }}" class="text-slate-400 hover:text-[#0F2F5B] transition">ADMIN</a>
  <span class="text-slate-300">/</span>
  <a href="{{ route('admin.settings.index') }}" class="text-slate-400 hover:text-[#0F2F5B] transition">PENGATURAN</a>
  <span class="text-slate-300">/</span>
  <span class="text-[#0F2F5B]">DATA PEGAWAI</span>
@endsection

@section('header_actions')
  <button type="button" onclick="document.getElementById('modalTambahPegawai').showModal()"
          class="btn-bnn !py-2 text-xs shrink-0 inline-flex items-center gap-1.5 cursor-pointer shadow-xs">
    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
    <span>Tambah Pegawai</span>
  </button>
@endsection

@section('admin')
<div class="mt-4">
  <div class="card p-5 sm:p-6 bg-white rounded-3xl border border-slate-100 shadow-sm">
    {{-- Header Card & Pencarian / Filter --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 pb-4 border-b border-slate-100">
      <div>
        <div class="flex items-center gap-2">
          <h2 class="font-bold text-base sm:text-lg text-[#0F2F5B]">Data Pegawai BNN Kota Surabaya</h2>
          <span class="text-xs px-2.5 py-0.5 rounded-full font-bold bg-[#EAF0FA] text-[#0F2F5B]">
            {{ $employees->total() }} pegawai
          </span>
        </div>
        <p class="text-xs text-slate-400 mt-0.5">Master data nama, jabatan, divisi, dan jenis kelamin untuk form presensi internal.</p>
      </div>

      {{-- Form Pencarian & Filter Divisi --}}
      <form method="GET" class="flex flex-wrap items-center gap-2">
        <div class="relative w-full sm:w-60">
          <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama atau jabatan..."
                 class="input-bnn text-xs !py-2 pl-8 w-full">
          <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
        </div>
        <select name="divisi" class="input-bnn text-xs !py-2 w-auto cursor-pointer">
          <option value="all">Semua Divisi</option>
          <option value="Pimpinan" {{ $divisi === 'Pimpinan' ? 'selected' : '' }}>Pimpinan</option>
          @foreach($categories as $cat)
            <option value="{{ $cat }}" {{ $divisi === $cat ? 'selected' : '' }}>{{ $cat }}</option>
          @endforeach
        </select>
        <button type="submit" class="btn-bnn !py-2 text-xs font-semibold">Cari</button>
        @if($q || $divisi !== 'all')
          <a href="{{ route('admin.employees.index') }}" class="btn-soft !py-2 text-xs">Reset</a>
        @endif
      </form>
    </div>

    {{-- Bulk Action Bar: muncul hanya saat ada checkbox yang dipilih --}}
    <form id="formBulkHapus" method="POST" action="{{ route('admin.employees.bulkDestroy') }}"
          data-confirm="Hapus pegawai terpilih?"
          data-confirm-title="Hapus Pegawai"
          data-confirm-btn="Ya, Hapus"
          class="hidden">
      @csrf @method('DELETE')
      <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2.5 mt-4 rounded-xl border border-red-100 bg-red-50">
        <span id="bulkBarCount" class="text-xs font-semibold text-red-600">0 pegawai dipilih</span>
        <div class="flex items-center gap-3">
          <button type="button" onclick="clearEmployeeSelection()" class="text-xs text-[#174A9E] hover:text-[#0F2F5B] font-semibold transition cursor-pointer">
            Batalkan pilihan
          </button>
          <button type="submit" id="bulkBarSubmit"
                  class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold text-red-600 bg-red-50 hover:bg-red-100 border border-red-100 transition cursor-pointer">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
            </svg>
            Hapus Terpilih
          </button>
        </div>
      </div>
    </form>

    {{-- Tabel Pegawai --}}
    <div class="mt-4 overflow-x-auto rounded-2xl border border-slate-100">
      <table class="w-full text-sm min-w-[650px]">
        <thead>
          <tr class="text-left bg-[#EDF2F9] text-[#0F2F5B] text-xs font-bold">
            <th class="px-3 py-3 w-10 text-center">
              <input type="checkbox" id="chkAllEmployee"
                     onclick="toggleAllEmployees(this.checked)"
                     aria-label="Pilih semua pegawai di halaman ini"
                     class="w-3.5 h-3.5 accent-[#174A9E] cursor-pointer align-middle">
            </th>
            <th class="px-3 py-3 w-12 text-center">No</th>
            <th class="px-3 py-3">Nama Lengkap</th>
            <th class="px-3 py-3">Jabatan</th>
            <th class="px-3 py-3">Divisi / Bidang</th>
            <th class="px-3 py-3 text-center w-20">L/P</th>
            <th class="px-3 py-3 text-center w-28">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          @forelse($employees as $i => $emp)
            <tr class="hover:bg-slate-50/70 transition has-[:checked]:bg-[#EAF0FA]">
              <td class="px-3 py-3 text-center">
                <input type="checkbox" class="emp-check w-3.5 h-3.5 accent-[#174A9E] cursor-pointer align-middle"
                       value="{{ $emp->id }}" onchange="syncBulkBar()"
                       aria-label="Pilih {{ $emp->nama_lengkap }}">
              </td>
              <td class="px-3 py-3 text-xs text-slate-400 text-center tabular">
                {{ $employees->firstItem() + $i }}
              </td>
              <td class="px-3 py-3 font-bold text-slate-800">
                {{ $emp->nama_lengkap }}
              </td>
              <td class="px-3 py-3 text-xs font-semibold text-[#174A9E]">
                {{ $emp->jabatan }}
              </td>
              <td class="px-3 py-3 text-xs text-slate-600">
                <span class="inline-block px-2.5 py-0.5 rounded-lg bg-slate-100 font-medium text-slate-700">
                  {{ $emp->divisi }}
                </span>
              </td>
              <td class="px-3 py-3 text-xs text-slate-600 text-center font-semibold">
                <span class="inline-block px-2 py-0.5 rounded-md text-[11px] font-bold {{ $emp->jenis_kelamin === 'L' ? 'bg-blue-50 text-blue-700' : 'bg-pink-50 text-pink-700' }}">
                  {{ $emp->jenis_kelamin === 'L' ? 'L' : 'P' }}
                </span>
              </td>
              <td class="px-3 py-3 text-center whitespace-nowrap text-xs">
                <button type="button"
                        data-emp="{{ json_encode($emp) }}"
                        onclick="openEditEmployeeModal(JSON.parse(this.dataset.emp))"
                        class="text-xs text-[#174A9E] hover:text-[#0F2F5B] font-semibold transition bg-[#EAF0FA] hover:bg-[#d8e3f5] px-2.5 py-1 rounded-lg cursor-pointer">
                  Edit
                </button>
                <form method="POST" action="{{ route('admin.employees.destroy', $emp) }}" class="inline ml-1"
                      data-confirm="Hapus pegawai '{{ addslashes($emp->nama_lengkap) }}'?"
                      data-confirm-title="Hapus Pegawai"
                      data-confirm-btn="Ya, Hapus">
                  @csrf @method('DELETE')
                  <button type="submit" class="text-xs text-red-500 hover:text-red-700 font-semibold transition px-2 py-1 rounded-lg hover:bg-red-50 cursor-pointer">
                    Hapus
                  </button>
                </form>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="7" class="px-3 py-8 text-center text-slate-400 text-sm">
                Belum ada data pegawai yang cocok.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
    <div class="mt-4">{{ $employees->links() }}</div>
  </div>
</div>

{{-- MODAL TAMBAH PEGAWAI --}}
<dialog id="modalTambahPegawai" class="card p-6 max-w-lg w-full backdrop:bg-slate-900/50 backdrop:backdrop-blur-sm rounded-3xl m-auto shadow-2xl border border-slate-200">
  <div class="flex items-center justify-between pb-3 border-b border-slate-100">
    <h3 class="font-bold text-base text-[#0F2F5B]">Tambah Pegawai BNN</h3>
    <button onclick="document.getElementById('modalTambahPegawai').close()" type="button" class="text-slate-400 hover:text-slate-700 text-xl font-bold leading-none p-1 cursor-pointer">&times;</button>
  </div>
  <form method="POST" action="{{ route('admin.employees.store') }}" class="mt-4 space-y-3.5"
        onsubmit="return handleSingleSubmit(this, 'Menyimpan...')">
    @csrf
    <div>
      <label class="text-xs font-bold text-[#0F2F5B]">Nama Lengkap <span class="text-red-500">*</span></label>
      <input type="text" name="nama_lengkap" required minlength="3" maxlength="150" placeholder="cth. Kombes Pol. Heru Prasetyo, S.I.K., M.Hum." class="input-bnn mt-1 text-xs">
    </div>
    <div>
      <label class="text-xs font-bold text-[#0F2F5B]">Jabatan <span class="text-red-500">*</span></label>
      <input type="text" name="jabatan" required maxlength="150" list="listJabatanPegawai" placeholder="cth. Kepala BNN Kota Surabaya / Kasubbag Umum / Katim / Staf" class="input-bnn mt-1 text-xs">
      <datalist id="listJabatanPegawai">
        <option value="Kepala BNN Kota Surabaya">
        <option value="Kasubbag Umum">
        <option value="Katim Rehabilitasi">
        <option value="Katim Pemberantasan">
        <option value="Katim Pencegahan">
        <option value="Katim Pemberdayaan">
        <option value="Staf">
      </datalist>
    </div>
    <div class="grid grid-cols-2 gap-3">
      <div>
        <label class="text-xs font-bold text-[#0F2F5B]">Divisi / Bagian <span class="text-red-500">*</span></label>
        <select name="divisi" required class="input-bnn mt-1 text-xs cursor-pointer">
          <option value="" disabled selected>-- Pilih Divisi --</option>
          <option value="Pimpinan">Pimpinan</option>
          @foreach($categories as $cat)
            <option value="{{ $cat }}">{{ $cat }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="text-xs font-bold text-[#0F2F5B]">Jenis Kelamin <span class="text-red-500">*</span></label>
        <div class="mt-2.5 flex items-center gap-4 text-xs">
          <label class="inline-flex items-center gap-1.5 cursor-pointer">
            <input type="radio" name="jenis_kelamin" value="L" checked class="accent-[#174A9E]">
            <span class="font-medium text-slate-700">Laki-laki</span>
          </label>
          <label class="inline-flex items-center gap-1.5 cursor-pointer">
            <input type="radio" name="jenis_kelamin" value="P" class="accent-[#174A9E]">
            <span class="font-medium text-slate-700">Perempuan</span>
          </label>
        </div>
      </div>
    </div>
    <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
      <button type="button" onclick="document.getElementById('modalTambahPegawai').close()" class="btn-soft text-xs py-2 px-4 cursor-pointer">Batal</button>
      <button type="submit" class="btn-bnn text-xs py-2 px-5 cursor-pointer">+ Simpan Pegawai</button>
    </div>
  </form>
</dialog>

{{-- MODAL EDIT PEGAWAI --}}
<dialog id="modalEditPegawai" class="card p-6 max-w-lg w-full backdrop:bg-slate-900/50 backdrop:backdrop-blur-sm rounded-3xl m-auto shadow-2xl border border-slate-200">
  <div class="flex items-center justify-between pb-3 border-b border-slate-100">
    <h3 class="font-bold text-base text-[#0F2F5B]">Edit Data Pegawai</h3>
    <button onclick="document.getElementById('modalEditPegawai').close()" type="button" class="text-slate-400 hover:text-slate-700 text-xl font-bold leading-none p-1 cursor-pointer">&times;</button>
  </div>
  <form id="formEditPegawai" method="POST" action="" class="mt-4 space-y-3.5"
        onsubmit="return handleSingleSubmit(this, 'Menyimpan...')">
    @csrf @method('PUT')
    <div>
      <label class="text-xs font-bold text-[#0F2F5B]">Nama Lengkap <span class="text-red-500">*</span></label>
      <input type="text" name="nama_lengkap" id="editEmpNama" required minlength="3" maxlength="150" class="input-bnn mt-1 text-xs">
    </div>
    <div>
      <label class="text-xs font-bold text-[#0F2F5B]">Jabatan <span class="text-red-500">*</span></label>
      <input type="text" name="jabatan" id="editEmpJabatan" required maxlength="150" list="listJabatanPegawai" class="input-bnn mt-1 text-xs">
    </div>
    <div class="grid grid-cols-2 gap-3">
      <div>
        <label class="text-xs font-bold text-[#0F2F5B]">Divisi / Bagian <span class="text-red-500">*</span></label>
        <select name="divisi" id="editEmpDivisi" required class="input-bnn mt-1 text-xs cursor-pointer">
          <option value="Pimpinan">Pimpinan</option>
          @foreach($categories as $cat)
            <option value="{{ $cat }}">{{ $cat }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="text-xs font-bold text-[#0F2F5B]">Jenis Kelamin <span class="text-red-500">*</span></label>
        <div class="mt-2.5 flex items-center gap-4 text-xs">
          <label class="inline-flex items-center gap-1.5 cursor-pointer">
            <input type="radio" name="jenis_kelamin" id="editEmpJkL" value="L" class="accent-[#174A9E]">
            <span class="font-medium text-slate-700">Laki-laki</span>
          </label>
          <label class="inline-flex items-center gap-1.5 cursor-pointer">
            <input type="radio" name="jenis_kelamin" id="editEmpJkP" value="P" class="accent-[#174A9E]">
            <span class="font-medium text-slate-700">Perempuan</span>
          </label>
        </div>
      </div>
    </div>
    <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
      <button type="button" onclick="document.getElementById('modalEditPegawai').close()" class="btn-soft text-xs py-2 px-4 cursor-pointer">Batal</button>
      <button type="submit" class="btn-bnn text-xs py-2 px-5 cursor-pointer">Simpan Perubahan</button>
    </div>
  </form>
</dialog>

@push('scripts')
<script>
function openEditEmployeeModal(emp) {
  const modal = document.getElementById('modalEditPegawai');
  const form = document.getElementById('formEditPegawai');
  form.action = '/admin/employees/' + emp.id;

  // Buka kunci bila sebelumnya pernah ter-submit lalu dibatalkan kembali (bfcache)
  form.dataset.submitting = 'false';
  const editBtn = form.querySelector('button[type="submit"]');
  if (editBtn) {
    editBtn.disabled = false;
    editBtn.classList.remove('opacity-75', 'cursor-not-allowed', 'pointer-events-none');
    editBtn.textContent = 'Simpan Perubahan';
  }

  modal.showModal();

  document.getElementById('editEmpNama').value = emp.nama_lengkap || '';
  document.getElementById('editEmpJabatan').value = emp.jabatan || '';
  document.getElementById('editEmpDivisi').value = emp.divisi || '';

  if (emp.jenis_kelamin === 'P') {
    document.getElementById('editEmpJkP').checked = true;
  } else {
    document.getElementById('editEmpJkL').checked = true;
  }
}

{{-- Bulk delete: seleksi checkbox + action bar --}}
function syncBulkBar() {
  const form = document.getElementById('formBulkHapus');
  const chkAll = document.getElementById('chkAllEmployee');
  const boxes = Array.from(document.querySelectorAll('.emp-check'));
  const checked = boxes.filter(c => c.checked);

  // Sinkronkan hidden input ids[] dengan checkbox yang terpilih
  form.querySelectorAll('input[name="ids[]"]').forEach(el => el.remove());
  checked.forEach(c => {
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'ids[]';
    input.value = c.value;
    form.appendChild(input);
  });

  const n = checked.length;
  if (n > 0) {
    form.classList.remove('hidden');
    document.getElementById('bulkBarCount').textContent = n + ' pegawai dipilih';
    // data-confirm dibaca saat submit, jadi aman di-update di sini
    form.setAttribute('data-confirm',
      'Hapus ' + n + ' pegawai terpilih? Riwayat presensi lama tetap aman, namun pegawai tidak dapat dipilih untuk presensi berikutnya.');
    document.getElementById('bulkBarSubmit').disabled = false;
  } else {
    form.classList.add('hidden');
    document.getElementById('bulkBarSubmit').disabled = true;
  }

  chkAll.checked = boxes.length > 0 && n === boxes.length;
  chkAll.indeterminate = n > 0 && n < boxes.length;
}

function toggleAllEmployees(checked) {
  document.querySelectorAll('.emp-check').forEach(c => { c.checked = checked; });
  syncBulkBar();
}

function clearEmployeeSelection() {
  document.querySelectorAll('.emp-check').forEach(c => { c.checked = false; });
  syncBulkBar();
}

{{-- Cegah double-tap tombol Simpan (celah duplikat baris). --}}
{{-- Sengaja tidak dipasang di form yang punya data-confirm, karena onsubmit --}}
{{-- berjalan sebelum modal konfirmasi -> tombol akan mati permanen saat Batal. --}}
function handleSingleSubmit(form, loadingText) {
  if (form.dataset.submitting === 'true') {
    return false;
  }
  form.dataset.submitting = 'true';
  const btn = form.querySelector('button[type="submit"]');
  if (btn) {
    btn.classList.add('opacity-75', 'cursor-not-allowed', 'pointer-events-none');
    if (loadingText) btn.textContent = loadingText;
    setTimeout(() => { btn.disabled = true; }, 10);
  }
  return true;
}

{{-- Kembalikan semua form ke keadaan siap setelah navigasi back (bfcache). --}}
window.addEventListener('pageshow', function (e) {
  if (!e.persisted) return;
  document.querySelectorAll('form[data-submitting]').forEach(function (form) {
    form.dataset.submitting = 'false';
    const btn = form.querySelector('button[type="submit"]');
    if (btn) {
      btn.disabled = false;
      btn.classList.remove('opacity-75', 'cursor-not-allowed', 'pointer-events-none');
    }
  });
});

</script>
@endpush
@endsection
