// Shared helpers used by every page script. This file loads before the others.
// Tell the team before changing it.
//
//   App.api(url, options)    Calls a PHP file in api/ and returns its JSON reply
//   App.esc(text)            Makes text safe to put inside HTML
//   App.toast(message, ok)   Shows a small message at the bottom of the screen
//   App.openForm({...})      Opens the add / edit popup
//   App.createCrud({...})    Builds a management page: list, add, edit and delete
//   App.changed()            Tells every page to reload its data
//   App.fmtTime('13:30')     Turns a 24-hour time into '1:30 PM'
const App = (function () {
    const DAYS = { Mon: 'Monday', Tue: 'Tuesday', Wed: 'Wednesday', Thu: 'Thursday', Fri: 'Friday', Sat: 'Saturday', Sun: 'Sunday' };

    function esc(value) {
        return String(value ?? '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    async function api(url, opts) {
        opts = opts || {};
        const init = { method: opts.method || 'GET', credentials: 'same-origin', headers: {} };
        if (opts.body) {
            init.headers['Content-Type'] = 'application/json';
            init.body = JSON.stringify(opts.body);
        }
        const res = await fetch('api/' + url, init);
        if (res.status === 401) {
            window.location.href = 'logIn.html';
            throw new Error('Not logged in');
        }
        try {
            return await res.json();
        } catch (e) {
            // The server sent an error page instead of JSON. 404 = the PHP file is missing, 500 = a PHP error.
            return { success: false, message: 'Server error (' + res.status + '). Please try again.' };
        }
    }

    function fmtTime(t) {
        if (!t) return '';
        const parts = t.split(':');
        const h = Number(parts[0]);
        return ((h + 11) % 12 + 1) + ':' + parts[1] + ' ' + (h >= 12 ? 'PM' : 'AM');
    }

    function toast(message, ok) {
        const el = document.createElement('div');
        el.className = 'toast' + (ok === false ? ' bad' : '');
        el.textContent = message;
        document.body.appendChild(el);
        requestAnimationFrame(function () { el.classList.add('show'); });
        setTimeout(function () {
            el.classList.remove('show');
            setTimeout(function () { el.remove(); }, 300);
        }, ok === false ? 5000 : 2500);   // Errors stay longer so they can be read
    }

    function changed() {
        document.dispatchEvent(new CustomEvent('app:changed'));
    }

    // Opens the add / edit popup. It looks the same as the Create New Schedule popup.
    // fields: [{ name, label, type ('text', 'email', 'number', 'time' or 'select'), required, options, default }]
    // onSave(values) must return the server reply: { success, message }
    function openForm(cfg) {
        const values = cfg.values || {};
        const wrap = document.createElement('div');
        wrap.className = 'schedule-form';

        const rows = cfg.fields.map(function (f) {
            const id = 'field_' + f.name;
            // default is used when the field has no saved value (it can be a value or a function)
            const val = values[f.name] ?? (typeof f.default === 'function' ? f.default() : f.default) ?? '';
            let input;
            if (f.type === 'select') {
                // each option is either plain text or { value, label }
                const opts = f.options.map(function (o) { return typeof o === 'object' ? o : { value: o, label: o }; });
                if (val !== '' && !opts.some(function (o) { return String(o.value) === String(val); })) {
                    opts.unshift({ value: val, label: val });
                }
                input = '<select id="' + id + '">' + opts.map(function (o) {
                    return '<option value="' + esc(o.value) + '"' + (String(o.value) === String(val) ? ' selected' : '') + '>' + esc(o.label) + '</option>';
                }).join('') + '</select>';
            } else {
                input = '<input id="' + id + '" type="' + (f.type || 'text') + '" value="' + esc(val) + '"' +
                    (f.type === 'number' ? ' min="0"' : '') + '>';
            }
            return '<div class="schedule-form-row single-column"><div><label for="' + id + '">' +
                esc(f.label) + (f.required ? ' *' : '') + '</label>' + input + '</div></div>';
        }).join('');

        wrap.innerHTML =
            '<div class="schedule-form-cards" role="dialog" aria-modal="true">' +
            '<h2>' + esc(cfg.title) + '</h2><p>' + esc(cfg.subtitle || '') + '</p><hr>' +
            '<div class="schedule-form-body">' + rows + '</div>' +
            '<p class="form-error"></p>' +
            '<div class="actions"><button type="button" data-cancel>Go back</button>' +
            '<button type="button" data-save>Save</button></div></div>';
        document.body.appendChild(wrap);
        requestAnimationFrame(function () { wrap.classList.add('active'); });

        const errorEl = wrap.querySelector('.form-error');
        const saveBtn = wrap.querySelector('[data-save]');

        function close() {
            document.removeEventListener('keydown', onKey);
            wrap.classList.remove('active');
            setTimeout(function () { wrap.remove(); }, 250);
        }
        function onKey(e) { if (e.key === 'Escape') close(); }
        document.addEventListener('keydown', onKey);

        wrap.querySelector('[data-cancel]').addEventListener('click', close);
        saveBtn.addEventListener('click', async function () {
            const out = {};
            cfg.fields.forEach(function (f) {
                out[f.name] = wrap.querySelector('#field_' + f.name).value.trim();
            });
            for (const f of cfg.fields) {
                if (f.required && out[f.name] === '') {
                    errorEl.textContent = f.label + ' is required.';
                    return;
                }
            }
            errorEl.textContent = '';
            saveBtn.disabled = true;
            try {
                const result = await cfg.onSave(out);
                if (result.success) close();
                else errorEl.textContent = result.message || 'Something went wrong.';
            } catch (e) {
                errorEl.textContent = 'Unable to connect. Please try again.';
            } finally {
                saveBtn.disabled = false;
            }
        });
        const first = wrap.querySelector('input, select');
        if (first) first.focus();
    }

    // Builds a full management page: the table, the Add button, and Edit / Delete for each row.
    // cfg: { type, tbody, addBtn, singular, fields, cells(row), nameOf(row), onLoaded(rows) }
    function createCrud(cfg) {
        const tbody = document.querySelector(cfg.tbody);
        const addBtn = cfg.addBtn ? document.querySelector(cfg.addBtn) : null;   // some pages have no Add button
        let rows = [];

        function render() {
            if (!rows.length) {
                tbody.innerHTML = '<tr class="empty-row"><td colspan="' + (cfg.cells({}).length + 1) +
                    '">No ' + esc(cfg.singular.toLowerCase()) + ' records yet.</td></tr>';
                return;
            }
            tbody.innerHTML = rows.map(function (row) {
                const tds = cfg.cells(row).map(function (c) { return '<td>' + c + '</td>'; }).join('');
                return '<tr>' + tds + '<td class="act">' +
                    '<button class="icon-btn" data-edit="' + row.id + '" title="Edit"><img src="images/edit.png" alt="Edit"></button>' +
                    '<button class="icon-btn" data-del="' + row.id + '" title="Delete"><img src="images/delete.png" alt="Delete"></button>' +
                    '</td></tr>';
            }).join('');
        }

        async function load() {
            const res = await api('manage.php?type=' + cfg.type);
            if (!res.success) {
                tbody.innerHTML = '<tr class="empty-row"><td colspan="' + (cfg.cells({}).length + 1) + '">' +
                    esc(res.message || 'Could not load data.') + '</td></tr>';
                return;
            }
            rows = res.data;
            render();
            if (cfg.onLoaded) cfg.onLoaded(rows);
        }

        function openEditor(row) {
            const editing = !!row;
            openForm({
                title: (editing ? 'Edit ' : 'Add New ') + cfg.singular,
                subtitle: editing ? 'Update the details below.' : 'Fill in the details below.',
                fields: cfg.fields,
                values: row || {},
                onSave: async function (values) {
                    const url = 'manage.php?type=' + cfg.type + (editing ? '&id=' + row.id : '');
                    const res = await api(url, { method: editing ? 'PUT' : 'POST', body: values });
                    if (res.success) { toast(res.message || 'Saved.'); changed(); }
                    return res;
                },
            });
        }

        if (addBtn) addBtn.addEventListener('click', function () { openEditor(null); });

        tbody.addEventListener('click', async function (e) {
            const btn = e.target.closest('button');
            if (!btn) return;
            if (btn.dataset.edit) {
                openEditor(rows.find(function (r) { return String(r.id) === btn.dataset.edit; }));
            } else if (btn.dataset.del) {
                const row = rows.find(function (r) { return String(r.id) === btn.dataset.del; });
                const name = cfg.nameOf ? cfg.nameOf(row) : 'this record';
                if (!confirm('Delete "' + name + '"?\nAny schedules that use it will be deleted too.')) return;
                const res = await api('manage.php?type=' + cfg.type + '&id=' + row.id, { method: 'DELETE' });
                toast(res.message || (res.success ? 'Deleted.' : 'Could not delete.'), res.success);
                if (res.success) changed();
            }
        });

        document.addEventListener('app:changed', load);
        load();
        return { reload: load };
    }

    // Sends the visitor to the login page if they are not logged in, and shows the admin's name
    (async function guard() {
        try {
            const res = await fetch('api/session.php', { credentials: 'same-origin' });
            if (res.status === 401) { window.location.href = 'logIn.html'; return; }
            const data = await res.json();

            // Each page says who it is for (<body data-role="admin"> or "faculty")
            const wanted = document.body.dataset.role;
            if (wanted && data.user && data.user.role !== wanted) {
                window.location.href = data.user.role === 'admin' ? 'main.html' : 'faculty.html';
                return;
            }

            const name = document.querySelector('.admin p');
            if (name && data.user) name.textContent = data.user.name;
        } catch (e) { /* Server not reachable: leave the page as it is */ }
    })();

    // Log out button: ends the session, then goes to the login page
    document.querySelectorAll('.sidebar a[href="logIn.html"]').forEach(function (a) {
        a.addEventListener('click', async function (e) {
            e.preventDefault();
            try { await fetch('api/logout.php', { credentials: 'same-origin' }); } catch (err) { }
            window.location.href = 'logIn.html';
        });
    });

    return { api: api, esc: esc, toast: toast, openForm: openForm, createCrud: createCrud, changed: changed, fmtTime: fmtTime, DAYS: DAYS };
})();