{{-- Global Centered Confirm Dialog (Frosted Glass) & Top-Right Toast Notification --}}
<style>
  #globalModalBackdrop {
    padding: 0;
    border: none;
    background: transparent;
    max-width: 100vw;
    max-height: 100vh;
    width: 100vw;
    height: 100vh;
    margin: 0;
  }
  #globalModalBackdrop:not([open]) {
    display: none !important;
  }
  #globalModalBackdrop[open] {
    display: flex !important;
  }
  #globalModalBackdrop::backdrop {
    background: rgba(15, 23, 42, 0.65);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
  }
</style>

<dialog id="globalModalBackdrop" 
        class="fixed inset-0 z-[999] m-0 p-4 w-screen h-screen items-center justify-center">
  
  {{-- Card Dialog --}}
  <div id="globalModalCard" 
       class="relative w-full max-w-sm sm:max-w-md bg-white/95 backdrop-blur-xl rounded-[2rem] p-6 sm:p-7 shadow-2xl border border-white/60 text-center transform transition-all duration-300 scale-95 opacity-0 m-auto">
    
    {{-- Tombol Tutup Silang (X) --}}
    <button type="button" 
            onclick="closeGlobalModal()" 
            class="absolute top-4 right-4 text-slate-400 hover:text-slate-600 p-1.5 rounded-xl hover:bg-slate-100 transition cursor-pointer" 
            aria-label="Tutup">
      <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
    </button>

    {{-- Icon Badge --}}
    <div id="globalModalIconWrap" class="w-16 h-16 rounded-2xl mx-auto mb-4 flex items-center justify-center shadow-xs">
      {{-- Diisi secara dinamis via JS --}}
    </div>

    {{-- Judul Dialog --}}
    <h3 id="globalModalTitle" class="text-lg sm:text-xl font-black text-[#0F2F5B] tracking-tight"></h3>

    {{-- Pesan Deskripsi --}}
    <div id="globalModalMessage" class="text-xs sm:text-sm text-slate-600 mt-2.5 leading-relaxed font-normal"></div>

    {{-- Tombol Aksi --}}
    <div id="globalModalActions" class="mt-6 flex items-center justify-center gap-2.5">
      <button type="button" 
              id="globalModalCancelBtn" 
              onclick="closeGlobalModal()" 
              class="flex-1 py-2.5 px-4 rounded-xl text-xs sm:text-sm font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
        Batal
      </button>
      <button type="button" 
              id="globalModalConfirmBtn" 
              class="flex-1 py-2.5 px-4 rounded-xl text-xs sm:text-sm font-bold text-white transition cursor-pointer shadow-md">
        Ya, Lanjutkan
      </button>
    </div>
  </div>
</dialog>

{{-- Container Toast Notifikasi di Pojok Kanan Atas (Non-blocking, Drop + Fade + Timer) --}}
<div id="globalToastContainer"
     role="region"
     aria-live="polite"
     aria-label="Notifikasi"
     class="fixed top-3 inset-x-3 sm:inset-x-auto sm:top-5 sm:right-5 sm:w-96 z-[9999] flex flex-col gap-2.5 pointer-events-none print:hidden">
</div>

<script>
(function() {
  let pendingConfirmCallback = null;

  const TOAST_VARIANTS = {
    success: {
      defaultTitle: 'Berhasil!',
      defaultDuration: 3500,
      iconClass: 'bg-emerald-50 text-emerald-600 border-emerald-100',
      barClass: 'bg-emerald-500',
      iconSvg: '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>'
    },
    error: {
      defaultTitle: 'Perhatian',
      defaultDuration: 4500,
      iconClass: 'bg-rose-50 text-rose-600 border-rose-100',
      barClass: 'bg-rose-500',
      iconSvg: '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>'
    },
    warning: {
      defaultTitle: 'Perhatian',
      defaultDuration: 4500,
      iconClass: 'bg-amber-50 text-amber-600 border-amber-100',
      barClass: 'bg-amber-500',
      iconSvg: '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>'
    },
    info: {
      defaultTitle: 'Pemberitahuan',
      defaultDuration: 3500,
      iconClass: 'bg-blue-50 text-[#0F2F5B] border-blue-100',
      barClass: 'bg-[#174A9E]',
      iconSvg: '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>'
    }
  };

  window.showConfirmModal = function({ 
    title = 'Konfirmasi Tindakan', 
    message = 'Apakah Anda yakin ingin melanjutkan tindakan ini?', 
    confirmText = 'Ya, Lanjutkan', 
    cancelText = 'Batal', 
    type = 'danger', 
    onConfirm = null 
  }) {
    const backdrop = document.getElementById('globalModalBackdrop');
    const card = document.getElementById('globalModalCard');
    const iconWrap = document.getElementById('globalModalIconWrap');
    const titleEl = document.getElementById('globalModalTitle');
    const msgEl = document.getElementById('globalModalMessage');
    const cancelBtn = document.getElementById('globalModalCancelBtn');
    const confirmBtn = document.getElementById('globalModalConfirmBtn');

    if (!backdrop || !card) return;

    pendingConfirmCallback = onConfirm;

    titleEl.textContent = title;
    msgEl.innerHTML = message;
    cancelBtn.textContent = cancelText;
    confirmBtn.textContent = confirmText;
    cancelBtn.classList.remove('hidden');

    if (type === 'danger') {
      iconWrap.className = 'w-16 h-16 rounded-2xl mx-auto mb-4 flex items-center justify-center bg-rose-50 text-rose-600 border border-rose-100 shadow-xs';
      iconWrap.innerHTML = '<svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>';
      confirmBtn.className = 'flex-1 py-2.5 px-4 rounded-xl text-xs sm:text-sm font-bold text-white bg-rose-600 hover:bg-rose-700 shadow-md shadow-rose-600/25 transition cursor-pointer';
    } else if (type === 'warning') {
      iconWrap.className = 'w-16 h-16 rounded-2xl mx-auto mb-4 flex items-center justify-center bg-amber-50 text-amber-600 border border-amber-100 shadow-xs';
      iconWrap.innerHTML = '<svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
      confirmBtn.className = 'flex-1 py-2.5 px-4 rounded-xl text-xs sm:text-sm font-bold text-white bg-amber-600 hover:bg-amber-700 shadow-md shadow-amber-600/25 transition cursor-pointer';
    } else {
      iconWrap.className = 'w-16 h-16 rounded-2xl mx-auto mb-4 flex items-center justify-center bg-blue-50 text-[#0F2F5B] border border-blue-100 shadow-xs';
      iconWrap.innerHTML = '<svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>';
      confirmBtn.className = 'flex-1 py-2.5 px-4 rounded-xl text-xs sm:text-sm font-bold text-white bg-[#0F2F5B] hover:bg-[#174A9E] shadow-md shadow-[#0F2F5B]/25 transition cursor-pointer';
    }

    confirmBtn.onclick = function() {
      const cb = pendingConfirmCallback;
      pendingConfirmCallback = null;
      closeGlobalModal();
      if (typeof cb === 'function') {
        cb();
      }
    };

    if (!backdrop.open) {
      backdrop.showModal();
    }
    requestAnimationFrame(() => {
      card.classList.remove('scale-95', 'opacity-0');
      card.classList.add('scale-100', 'opacity-100');
    });
  };

  window.showToastNotification = function({
    type = 'success',
    title = '',
    message = '',
    autoClose = null
  }) {
    const container = document.getElementById('globalToastContainer');
    if (!container) return;

    const variant = TOAST_VARIANTS[type] || TOAST_VARIANTS.info;
    const duration = autoClose === 0 ? 0 : (typeof autoClose === 'number' && autoClose > 0 ? autoClose : variant.defaultDuration);

    const toast = document.createElement('div');
    toast.setAttribute('role', 'status');
    toast.className = 'toast-item relative overflow-hidden bg-white/95 backdrop-blur-md rounded-2xl shadow-xl shadow-slate-900/10 border border-slate-200/80 p-3.5 pr-9 flex items-start gap-3 transform transition-all duration-300 ease-out -translate-y-3 opacity-0 pointer-events-auto';

    const iconWrap = document.createElement('div');
    iconWrap.className = 'w-9 h-9 rounded-xl border shrink-0 flex items-center justify-center ' + variant.iconClass;
    iconWrap.innerHTML = variant.iconSvg;

    const textWrap = document.createElement('div');
    textWrap.className = 'min-w-0 flex-1';

    const titleEl = document.createElement('div');
    titleEl.className = 'text-xs sm:text-sm font-extrabold text-[#0F2F5B] leading-snug';
    titleEl.textContent = title || variant.defaultTitle;

    const msgEl = document.createElement('div');
    msgEl.className = 'text-xs text-slate-600 mt-0.5 leading-relaxed break-words';
    msgEl.textContent = message || '';

    textWrap.appendChild(titleEl);
    if (message) {
      textWrap.appendChild(msgEl);
    }

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.setAttribute('aria-label', 'Tutup notifikasi');
    closeBtn.className = 'absolute top-2.5 right-2.5 text-slate-400 hover:text-slate-600 hover:bg-slate-100 rounded-lg p-1 transition cursor-pointer';
    closeBtn.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>';

    toast.appendChild(iconWrap);
    toast.appendChild(textWrap);
    toast.appendChild(closeBtn);

    let progressBar = null;
    if (duration > 0) {
      const progressTrack = document.createElement('div');
      progressTrack.className = 'absolute bottom-0 left-0 right-0 h-1 bg-slate-100';

      progressBar = document.createElement('div');
      progressBar.className = 'h-full ' + variant.barClass;
      progressBar.style.width = '100%';

      progressTrack.appendChild(progressBar);
      toast.appendChild(progressTrack);
    }

    container.appendChild(toast);

    let remaining = duration;
    let startedAt = Date.now();
    let timerId = null;
    let isClosed = false;
    let isHovered = false;

    function dismissToast() {
      if (isClosed) return;
      isClosed = true;
      if (timerId) clearTimeout(timerId);
      toast.classList.remove('translate-y-0', 'opacity-100');
      toast.classList.add('-translate-y-2', 'opacity-0');
      setTimeout(() => {
        toast.remove();
      }, 250);
    }

    function startTimer() {
      if (duration <= 0 || isClosed || isHovered) return;
      if (timerId) clearTimeout(timerId);
      startedAt = Date.now();
      if (progressBar) {
        void progressBar.offsetWidth;
        progressBar.style.transition = 'width ' + remaining + 'ms linear';
        progressBar.style.width = '0%';
      }
      timerId = setTimeout(dismissToast, remaining);
    }

    function pauseTimer() {
      if (duration <= 0 || isClosed || !timerId) return;
      clearTimeout(timerId);
      timerId = null;
      remaining = Math.max(0, remaining - (Date.now() - startedAt));
      if (progressBar) {
        progressBar.style.transition = 'none';
        progressBar.style.width = ((remaining / duration) * 100) + '%';
      }
    }

    closeBtn.addEventListener('click', dismissToast);
    if (duration > 0) {
      toast.addEventListener('mouseenter', function() {
        isHovered = true;
        pauseTimer();
      });
      toast.addEventListener('mouseleave', function() {
        isHovered = false;
        startTimer();
      });
    }

    // Force reflow lalu jalankan animasi drop + fade + progress timer
    void toast.offsetWidth;
    requestAnimationFrame(() => {
      toast.classList.remove('-translate-y-3', 'opacity-0');
      toast.classList.add('translate-y-0', 'opacity-100');
      startTimer();
    });
  };

  // Alias kompatibel agar pemanggil lama showNotificationModal otomatis tampil sebagai toast
  window.showNotificationModal = window.showToastNotification;

  window.closeGlobalModal = function() {
    pendingConfirmCallback = null;
    const backdrop = document.getElementById('globalModalBackdrop');
    const card = document.getElementById('globalModalCard');
    if (!backdrop || !card) return;
    card.classList.remove('scale-100', 'opacity-100');
    card.classList.add('scale-95', 'opacity-0');
    setTimeout(() => {
      if (backdrop.open) {
        backdrop.close();
      }
    }, 200);
  };

  // Tutup jika klik area backdrop (di luar kartu)
  document.addEventListener('DOMContentLoaded', function() {
    const backdrop = document.getElementById('globalModalBackdrop');
    if (backdrop) {
      backdrop.addEventListener('click', function(e) {
        if (e.target === backdrop) {
          closeGlobalModal();
        }
      });
      backdrop.addEventListener('cancel', function(e) {
        e.preventDefault();
        closeGlobalModal();
      });
    }
  });

  // Intercept otomatis form yang memiliki atribut data-confirm
  document.addEventListener('submit', function(e) {
    const form = e.target;
    if (!form || form.tagName !== 'FORM') return;

    const confirmMsg = form.getAttribute('data-confirm');
    if (confirmMsg && !form.dataset.confirmed) {
      e.preventDefault();
      const title = form.getAttribute('data-confirm-title') || 'Konfirmasi Tindakan';
      const btnText = form.getAttribute('data-confirm-btn') || 'Ya, Hapus';
      const type = form.getAttribute('data-confirm-type') || 'danger';
      
      // Jika form berada di dalam modal preview foto, tutup dulu modal preview foto agar modal konfirmasi tampil jelas di depan
      const previewModal = document.getElementById('modalPreviewPhoto');
      if (previewModal && previewModal.open) {
        previewModal.close();
      }

      showConfirmModal({
        title: title,
        message: confirmMsg,
        confirmText: btnText,
        cancelText: 'Batal',
        type: type,
        onConfirm: function() {
          form.dataset.confirmed = 'true';
          HTMLFormElement.prototype.submit.call(form);
        }
      });
    }
  }, true);

  // Auto-convert sematan onsubmit="return confirm(...)" agar otomatis beralih ke modal blur
  document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('form[onsubmit*="confirm("]').forEach(function(form) {
      const onsubmitStr = form.getAttribute('onsubmit') || '';
      const match = onsubmitStr.match(/confirm\(\s*['"](.*?)['"]\s*\)/);
      if (match && match[1]) {
        form.removeAttribute('onsubmit');
        form.setAttribute('data-confirm', match[1].replace(/\\'/g, "'").replace(/\\"/g, '"'));
      }
    });
  });
})();
</script>

{{-- Trigger otomatis pesan flash sesi Laravel ke Toast Pojok Kanan Atas --}}
@if(session('ok'))
<script>
  document.addEventListener('DOMContentLoaded', function() {
    showToastNotification({
      type: 'success',
      title: 'Berhasil!',
      message: @json(session('ok')),
      autoClose: 3500
    });
  });
</script>
@endif

@if(session('error'))
<script>
  document.addEventListener('DOMContentLoaded', function() {
    showToastNotification({
      type: 'error',
      title: 'Perhatian',
      message: @json(session('error')),
      autoClose: 4500
    });
  });
</script>
@endif

@if(isset($errors) && $errors->any())
<script>
  document.addEventListener('DOMContentLoaded', function() {
    showToastNotification({
      type: 'error',
      title: 'Periksa Kembali',
      message: @json($errors->first()),
      autoClose: 4500
    });
  });
</script>
@endif
