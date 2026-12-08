// SPARKTECH CMS — small admin helpers.
(function () {
  'use strict';
  // Confirm before destructive buttons.
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-confirm]');
    if (el && !window.confirm(el.getAttribute('data-confirm'))) {
      e.preventDefault();
      e.stopPropagation();
    }
  }, true);

  // Clickable table rows.
  document.addEventListener('click', function (e) {
    var row = e.target.closest('tr[data-href]');
    if (row && !e.target.closest('a, button, form')) window.location = row.getAttribute('data-href');
  });

  // Copy-to-clipboard buttons.
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b) return;
    var text = b.getAttribute('data-copy');
    var done = function () { var t = b.textContent; b.textContent = 'Copied ✓'; setTimeout(function () { b.textContent = t; }, 1500); };
    if (navigator.clipboard) navigator.clipboard.writeText(text).then(done);
    else { var ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove(); done(); }
  });

  // Analytics charts: one tooltip for the hovered / focused column (values first, series names after).
  var tip = null;
  var showTip = function (el) {
    var data;
    try { data = JSON.parse(el.getAttribute('data-an-tip')); } catch (err) { return; }
    if (!tip) {
      tip = document.createElement('div');
      tip.className = 'an-tip';
      tip.setAttribute('role', 'tooltip');
      document.body.appendChild(tip);
    }
    tip.textContent = '';
    var head = document.createElement('div');
    head.className = 'an-tip-head';
    head.textContent = data.t;
    tip.appendChild(head);
    (data.r || []).forEach(function (row) {
      var line = document.createElement('div');
      line.className = 'an-tip-row';
      var key = document.createElement('i');
      if (row[2]) key.style.background = row[2]; else key.className = 'is-none';
      var val = document.createElement('b');
      val.textContent = row[1];
      var name = document.createElement('span');
      name.textContent = row[0];
      line.appendChild(key); line.appendChild(val); line.appendChild(name);
      tip.appendChild(line);
    });
    var r = el.getBoundingClientRect();
    tip.style.display = 'block';
    var x = r.left + r.width / 2 - tip.offsetWidth / 2;
    tip.style.left = Math.max(8, Math.min(x, window.innerWidth - tip.offsetWidth - 8)) + 'px';
    tip.style.top = Math.max(8, r.top + window.scrollY - tip.offsetHeight - 8) + 'px';
  };
  var hideTip = function () { if (tip) tip.style.display = 'none'; };
  ['pointerover', 'focusin'].forEach(function (ev) {
    document.addEventListener(ev, function (e) {
      var el = e.target.closest && e.target.closest('[data-an-tip]');
      if (el) showTip(el);
    });
  });
  ['pointerout', 'focusout'].forEach(function (ev) {
    document.addEventListener(ev, function (e) {
      if (e.target.closest && e.target.closest('[data-an-tip]')) hideTip();
    });
  });

  // Sortable rows (Pages → top menu): drag the ⠿ handle with mouse or touch,
  // or focus it and press ↑ / ↓. The row order is the order[] fields' order on save.
  document.querySelectorAll('[data-sortable]').forEach(function (body) {
    var form = body.closest('form');
    var status = form && form.querySelector('[data-sort-status]');
    var rows = function () { return Array.prototype.slice.call(body.querySelectorAll('tr[data-item]')); };
    var nameOf = function (row) { var b = row.querySelector('td:nth-child(2) b'); return b ? b.textContent : 'Row'; };
    var moved = function (row) {
      if (status) status.textContent = nameOf(row) + ' moved to position ' + (rows().indexOf(row) + 1) + ' of ' + rows().length + '.';
      body.dispatchEvent(new CustomEvent('sorted', { bubbles: true }));
    };
    body.addEventListener('pointerdown', function (e) {
      var handle = e.target.closest('[data-drag-handle]');
      if (!handle || e.button > 0) return;
      var row = handle.closest('tr');
      var start = rows().indexOf(row);
      e.preventDefault();
      try { handle.setPointerCapture(e.pointerId); } catch (err) {}
      row.classList.add('is-dragging');
      body.classList.add('is-sorting');
      var move = function (ev) {
        var target = null;
        rows().some(function (r) {
          if (r === row) return false;
          var b = r.getBoundingClientRect();
          if (ev.clientY < b.top + b.height / 2) { target = r; return true; }
          return false;
        });
        if (target) { if (row.nextElementSibling !== target) body.insertBefore(row, target); }
        else if (body.lastElementChild !== row) body.appendChild(row);
      };
      // Listen on the whole page so letting go anywhere ends the drag.
      var end = function () {
        document.removeEventListener('pointermove', move);
        document.removeEventListener('pointerup', end);
        document.removeEventListener('pointercancel', end);
        row.classList.remove('is-dragging');
        body.classList.remove('is-sorting');
        if (rows().indexOf(row) !== start) moved(row);
      };
      document.addEventListener('pointermove', move);
      document.addEventListener('pointerup', end);
      document.addEventListener('pointercancel', end);
    });
    body.addEventListener('keydown', function (e) {
      var handle = e.target.closest('[data-drag-handle]');
      if (!handle) return;
      var row = handle.closest('tr');
      if (e.key === 'ArrowUp' && row.previousElementSibling) body.insertBefore(row, row.previousElementSibling);
      else if (e.key === 'ArrowDown' && row.nextElementSibling) body.insertBefore(row.nextElementSibling, row);
      else return;
      e.preventDefault();
      handle.focus();
      moved(row);
    });
  });

  // Pages → top menu: live preview, dimmed rows when not in the menu, unsaved-changes warning.
  var menuForm = document.querySelector('[data-menu-form]');
  if (menuForm) {
    var preview = document.querySelector('[data-menu-preview]');
    var dirtyNote = menuForm.querySelector('[data-menu-dirty]');
    var dirty = false;
    var draw = function () {
      if (!preview) return;
      preview.textContent = '';
      menuForm.querySelectorAll('tbody[data-sortable] tr[data-item]').forEach(function (row) {
        var on = row.querySelector('[data-menu-show]').checked;
        row.classList.toggle('is-off', !on);
        if (!on) return;
        var key = row.querySelector('input[name="order[]"]').value;
        var chip = document.createElement('span');
        chip.textContent = row.querySelector('[data-menu-label]').value.trim() || row.querySelector('td:nth-child(2) b').textContent;
        if (key === 'services') chip.textContent += ' ▾';
        preview.appendChild(chip);
      });
    };
    var changed = function () {
      dirty = true;
      if (dirtyNote) dirtyNote.hidden = false;
      draw();
    };
    menuForm.addEventListener('sorted', changed);
    menuForm.addEventListener('input', function (e) { if (e.target.matches('[data-menu-label], [data-menu-show]')) changed(); });
    menuForm.addEventListener('change', function (e) { if (e.target.matches('[data-menu-show]')) changed(); });
    menuForm.addEventListener('submit', function () { dirty = false; });
    window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    draw();
  }

  // Drag & drop upload area: auto-submit when files are chosen.
  var dz = document.querySelector('[data-dropzone]');
  if (dz) {
    var input = dz.querySelector('input[type=file]');
    ['dragenter', 'dragover'].forEach(function (ev) { dz.addEventListener(ev, function () { dz.classList.add('is-drag'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { dz.addEventListener(ev, function () { dz.classList.remove('is-drag'); }); });
    input.addEventListener('change', function () {
      if (input.files.length) {
        dz.querySelector('label b').textContent = 'Uploading ' + input.files.length + ' file(s)…';
        dz.submit();
      }
    });
  }

  // Settings → enquiry e-mails: add / remove recipient rows.
  var emails = document.querySelector('[data-emails]');
  if (emails) {
    var list = emails.querySelector('[data-emails-list]');
    var addBtn = emails.querySelector('[data-email-add]');
    var max = parseInt(emails.getAttribute('data-max'), 10) || 10;
    var sync = function () {
      var rows = list.children;
      addBtn.hidden = rows.length >= max;
      for (var i = 0; i < rows.length; i++) {
        rows[i].querySelector('input').setAttribute('aria-label', 'Enquiry e-mail ' + (i + 1));
      }
    };
    addBtn.addEventListener('click', function () {
      var row = list.lastElementChild.cloneNode(true);
      var field = row.querySelector('input');
      field.value = '';
      field.placeholder = 'another@yourdomain.com';
      list.appendChild(row);
      sync();
      field.focus();
    });
    list.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-email-remove]');
      if (!btn) return;
      var row = btn.closest('.adm-emails-row');
      if (list.children.length > 1) {
        row.remove();
      } else {
        row.querySelector('input').value = ''; // keep one empty row
      }
      sync();
    });
    sync();
  }
})();
