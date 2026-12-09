/**
 * JavaScript Utama Aplikasi Catatan Keuangan
 */

document.addEventListener('DOMContentLoaded', function () {
  // 1. Mobile Sidebar Toggle
  const sidebar = document.querySelector('.sidebar');
  const toggleBtn = document.querySelector('#sidebarToggle');
  const overlay = document.querySelector('#sidebarOverlay');

  if (toggleBtn && sidebar) {
    toggleBtn.addEventListener('click', function () {
      sidebar.classList.toggle('show');
      if (overlay) overlay.classList.toggle('d-none');
    });
  }

  if (overlay) {
    overlay.addEventListener('click', function () {
      if (sidebar) sidebar.classList.remove('show');
      overlay.classList.add('d-none');
    });
  }

  // 2. Format Input Nominal Transaksi secara Real-time (Auto formatting)
  const amountInputs = document.querySelectorAll('.input-rupiah');
  amountInputs.forEach(function (input) {
    input.addEventListener('keyup', function (e) {
      let val = this.value.replace(/[^0-9]/g, '');
      if (val) {
        this.value = new Intl.NumberFormat('id-ID').format(val);
      } else {
        this.value = '';
      }
    });
  });

  // 3. Konfirmasi Hapus Data
  const deleteForms = document.querySelectorAll('.form-delete-confirm');
  deleteForms.forEach(function (form) {
    form.addEventListener('submit', function (e) {
      const confirmMsg = form.getAttribute('data-confirm') || 'Apakah Anda yakin ingin menghapus data ini? Tindakan ini tidak dapat dibatalkan.';
      if (!confirm(confirmMsg)) {
        e.preventDefault();
      }
    });
  });

  // 4. Inisialisasi Tooltip Bootstrap jika tersedia
  if (typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function (el) {
      return new bootstrap.Tooltip(el);
    });
  }
});

document.addEventListener('DOMContentLoaded', function () {

    const desktopToggle = document.getElementById('desktopSidebarToggle');
    const storageKey = 'catatankeuangan_sidebar_collapsed';

    if (localStorage.getItem(storageKey) === '1') {
        document.documentElement.classList.add('sidebar-collapsed');
        document.body.classList.add('sidebar-collapsed');
    }

    document.querySelectorAll('.sidebar-nav .nav-link').forEach(function (link) {
        const label = link.querySelector('span');
        if (label && !link.getAttribute('title')) {
            link.setAttribute('title', label.textContent.trim());
        }
    });

    if (desktopToggle) {
        desktopToggle.addEventListener('click', function () {
            const isCollapsed = !document.documentElement.classList.contains('sidebar-collapsed');
            document.documentElement.classList.toggle('sidebar-collapsed', isCollapsed);
            document.body.classList.toggle('sidebar-collapsed', isCollapsed);
            localStorage.setItem(storageKey, isCollapsed ? '1' : '0');
        });
    }
});

document.addEventListener('DOMContentLoaded', function () {
    const sidebarNav = document.querySelector('.sidebar-nav');
    const scrollStorageKey = 'catatankeuangan_sidebar_scroll';

    if (sidebarNav) {
        const savedScroll = localStorage.getItem(scrollStorageKey);
        if (savedScroll !== null) {
            sidebarNav.scrollTop = parseInt(savedScroll, 10);
        }

        sidebarNav.addEventListener('scroll', function () {
            localStorage.setItem(scrollStorageKey, sidebarNav.scrollTop);
        });
    }
});