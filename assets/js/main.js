/* main.js - small enhancements; every page still works without JavaScript. */
(function () {
    // Mobile sidebar toggle
    var btn = document.getElementById('menuBtn'), side = document.getElementById('sidebar'), back = document.getElementById('backdrop');
    if (btn && side) {
        var toggle = function (open) {
            side.classList.toggle('open', open); if (back) back.classList.toggle('open', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        };
        btn.addEventListener('click', function () { toggle(!side.classList.contains('open')); });
        if (back) back.addEventListener('click', function () { toggle(false); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') toggle(false); });
    }
    // Confirm before destructive actions: <form data-confirm="Are you sure?">
    document.querySelectorAll('form[data-confirm]').forEach(function (f) {
        f.addEventListener('submit', function (e) { if (!window.confirm(f.getAttribute('data-confirm'))) e.preventDefault(); });
    });
    // Disable submit buttons after click (feedback + prevents double submit)
    document.querySelectorAll('form').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (e.defaultPrevented) return;
            var b = f.querySelector('button[type=submit]'); if (b && !b.dataset.keep) { setTimeout(function () { b.disabled = true; b.textContent = 'Please wait…'; }, 0); }
        });
    });
    // Live character counter: <textarea data-max="500">
    document.querySelectorAll('textarea[data-max]').forEach(function (t) {
        var max = parseInt(t.dataset.max, 10), c = document.createElement('div'); c.className = 'hint';
        var upd = function () { c.textContent = t.value.length + ' / ' + max + ' characters'; };
        t.insertAdjacentElement('afterend', c); t.addEventListener('input', upd); upd();
    });
    // Password strength hint on sign-up
    var pw = document.getElementById('password'), hint = document.getElementById('pwHint');
    if (pw && hint) pw.addEventListener('input', function () {
        var v = pw.value, ok = v.length >= 8 && /[A-Za-z]/.test(v) && /\d/.test(v);
        hint.textContent = v === '' ? 'At least 8 characters, with a letter and a number.' : (ok ? 'Looks good.' : 'Needs 8+ characters, a letter and a number.');
    });
    // Image preview for upload inputs: <input type=file data-preview="#id">
    document.querySelectorAll('input[type=file][data-preview]').forEach(function (inp) {
        inp.addEventListener('change', function () {
            var img = document.querySelector(inp.dataset.preview), f = inp.files && inp.files[0];
            if (img && f && f.type.indexOf('image/') === 0) { img.src = URL.createObjectURL(f); img.hidden = false; }
        });
    });
})();
