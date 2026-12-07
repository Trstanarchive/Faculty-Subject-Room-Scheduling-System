// Schedules page and the Create New Schedule popup
(function () {
    const { api, esc, toast, fmtTime, changed, DAYS } = App;
    const DAY_KEYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

    // Tables on the Schedules page
    const timeRange = function (r) { return fmtTime(r.start_time) + ' - ' + fmtTime(r.end_time); };
    const empty = function (cols, text) { return '<tr class="empty-row"><td colspan="' + cols + '">' + text + '</td></tr>'; };

    async function loadTables() {
        const all = await api('schedules.php');
        const today = DAY_KEYS[new Date().getDay()];
        const rows = all.success ? all.data : [];

        document.getElementById('completeData').innerHTML = rows.length ? rows.map(function (r) {
            return '<tr><td>' + esc((r.created_at || '').slice(0, 10)) + '</td><td>' + esc(DAYS[r.day_of_week]) +
                '</td><td>' + esc(r.full_name) + '</td><td>' + esc(r.subject_code) + '</td><td>' + esc(r.section_name) +
                '</td><td>' + esc(r.room_name) + '</td><td>' + esc(timeRange(r)) + '</td></tr>';
        }).join('') : empty(7, 'No schedules yet.');

        const todays = rows.filter(function (r) { return r.day_of_week === today; })
            .sort(function (a, b) { return a.start_time.localeCompare(b.start_time); });
        document.getElementById('schedToday').innerHTML = todays.length ? todays.map(function (r) {
            return '<tr><td>' + esc(r.full_name) + '</td><td>' + esc(r.subject_code) + '</td><td>' + esc(r.section_name) +
                '</td><td>' + esc(r.room_name) + '</td><td>' + esc(timeRange(r)) + '</td></tr>';
        }).join('') : empty(5, 'No classes scheduled today.');
    }

    // Create New Schedule popup
    const form = document.getElementById('createScheduleForm');
    const openBtns = document.querySelectorAll('#createScheduleBtn');
    let lastOpener = null;
    const errorEl = document.getElementById('createScheduleError');
    const saveBtn = document.getElementById('createScheduleSave');

    async function fillSelect(id, type, label, text) {
        const sel = document.getElementById(id);
        const res = await api('manage.php?type=' + type);
        const rows = res.success ? res.data : [];
        sel.innerHTML = '<option value="" disabled selected>' + text + '</option>' +
            rows.map(function (r) { return '<option value="' + r.id + '">' + esc(label(r)) + '</option>'; }).join('');
    }

    async function openForm(e) {
        lastOpener = e ? e.currentTarget : null;
        errorEl.textContent = '';
        ['formDay', 'formStartTime', 'formEndTime'].forEach(function (id) {
            const el = document.getElementById(id);
            el.value = '';
        });
        await Promise.all([
            fillSelect('formFaculty', 'faculty', function (r) { return r.full_name; }, 'Select faculty'),
            fillSelect('formSubject', 'subjects', function (r) { return r.subject_code + ' - ' + r.subject_name; }, 'Select subject'),
            fillSelect('formSection', 'sections', function (r) { return r.section_name; }, 'Select section'),
            fillSelect('formRoom', 'rooms', function (r) { return r.room_name; }, 'Select room'),
        ]);
        form.classList.add('active');
        form.setAttribute('aria-hidden', 'false');
        document.body.classList.add('no-scroll');
        document.getElementById('formFaculty').focus();
    }

    function closeForm() {
        form.classList.remove('active');
        form.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('no-scroll');
        if (lastOpener) lastOpener.focus();
    }

    async function save() {
        const body = {
            faculty_id: document.getElementById('formFaculty').value,
            subject_id: document.getElementById('formSubject').value,
            section_id: document.getElementById('formSection').value,
            room_id: document.getElementById('formRoom').value,
            day_of_week: document.getElementById('formDay').value,
            start_time: document.getElementById('formStartTime').value,
            end_time: document.getElementById('formEndTime').value,
        };
        for (const key in body) {
            if (!body[key]) { errorEl.textContent = 'Please fill in every field.'; return; }
        }
        if (body.start_time >= body.end_time) { errorEl.textContent = 'End time must be after start time.'; return; }

        errorEl.textContent = '';
        saveBtn.disabled = true;
        try {
            const res = await api('schedules.php', { method: 'POST', body: body });
            if (res.success) { toast('Schedule created.'); closeForm(); changed(); }
            else errorEl.textContent = res.message || 'Could not save.';   // Shows the reason, for example a room conflict
        } finally {
            saveBtn.disabled = false;
        }
    }

    openBtns.forEach(function (b) { b.addEventListener('click', openForm); });
    document.getElementById('createScheduleCancel').addEventListener('click', closeForm);
    saveBtn.addEventListener('click', save);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && form.classList.contains('active')) closeForm();
    });

    document.addEventListener('app:changed', loadTables);
    loadTables();
})();