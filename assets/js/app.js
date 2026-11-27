(function () {
  var sidebar = document.getElementById('sidebar');
  var overlay = document.getElementById('sidebarOverlay');
  var toggle = document.getElementById('menuToggle');
  if (toggle && sidebar) {
    toggle.addEventListener('click', function () {
      sidebar.classList.toggle('open');
      overlay.classList.toggle('show');
    });
    overlay.addEventListener('click', function () {
      sidebar.classList.remove('open');
      overlay.classList.remove('show');
    });
  }
  var chip = document.getElementById('userChip');
  var menu = document.getElementById('userMenu');
  if (chip && menu) {
    chip.addEventListener('click', function (ev) {
      ev.stopPropagation();
      menu.parentElement.classList.toggle('open');
    });
    document.addEventListener('click', function () {
      menu.parentElement.classList.remove('open');
    });
  }
  // Auto-submit on filter change where marked
  document.querySelectorAll('select.auto-submit').forEach(function (el) {
    el.addEventListener('change', function () { el.form.submit(); });
  });
})();
