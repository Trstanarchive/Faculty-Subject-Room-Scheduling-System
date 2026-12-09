// Faculty page: the faculty member's own schedules and schedule requests
(function () {
    const { api, esc, fmtTime, toast, DAYS } = App;
    const DAY_KEYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

    const schedBody = document.getElementById('mySchedData');
    const todayBody = document.getElementById('mySchedToday');
    const reqBody = document.getElementById('myRequestData');
    const subjectSelect = document.getElementById('rqSubject');
    const roomSelect = document.getElementById('rqRoom');
    const sectionSelect = document.getElementById('rqSection');
    const message = document.getElementById('rqMessage');
    const sendBtn = document.getElementById('rqSend');
    const existingNote = document.getElementById('rqExisting') || document.createElement('p');   // spare element if faculty.html is the old one
    let mySchedules = [];   // the faculty member's current classes, used to spot a request that updates one

    const timeRange = function (r) { return fmtTime(r.start_time) + ' - ' + fmtTime(r.end_time); };
    const empty = function (cols, text) { return '<tr class="empty-row"><td colspan="' + cols + '">' + text + '</td></tr>'; };

    // Marks the calendar dates that fall on a day the faculty has a class (classes repeat weekly)
    function markCalendar(rows) {
        const now = new Date();
        const classDays = new Set(rows.map(function (r) { return r.day_of_week; }));
        document.querySelectorAll('#mySchedules .calendar-dates div:not(.empty)').forEach(function (cell) {
            const d = new Date(now.getFullYear(), now.getMonth(), Number(cell.textContent));
            cell.classList.toggle('has-class', classDays.has(DAY_KEYS[d.getDay()]));
        });
    }

    async function loadSchedules() {
        const res = await api('myschedule.php');
        const rows = res.success ? res.data : [];
        mySchedules = rows;

        if (!res.success) {
            schedBody.innerHTML = empty(5, esc(res.message || 'Could not load your schedules.'));
            todayBody.innerHTML = empty(4, esc(res.message || 'Could not load your schedules.'));
            return;
        }

        schedBody.innerHTML = rows.length ? rows.map(function (r) {
            return '<tr><td>' + esc(DAYS[r.day_of_week]) + '</td><td>' + esc(r.subject_code + ' - ' + r.subject_name) +
                '</td><td>' + esc(r.section_name) + '</td><td>' + esc(r.room_name) +
                '</td><td>' + esc(timeRange(r)) + '</td></tr>';
        }).join('') : empty(5, 'No classes assigned yet. You can send a schedule request.');

        const today = DAY_KEYS[new Date().getDay()];
        const todays = rows.filter(function (r) { return r.day_of_week === today; });   // already sorted by start time
        todayBody.innerHTML = todays.length ? todays.map(function (r) {
            return '<tr><td>' + esc(r.subject_code) + '</td><td>' + esc(r.section_name) +
                '</td><td>' + esc(r.room_name) + '</td><td>' + esc(timeRange(r)) + '</td></tr>';
        }).join('') : empty(4, 'No classes scheduled today.');

        markCalendar(rows);
        checkExisting(false);   // last, so a problem here can never stop the tables above from showing
    }

    // The subject list comes from Subject Management, so it is refreshed every time the page loads
    function fillSubjects(subjects) {
        const chosen = subjectSelect.value;
        subjectSelect.innerHTML = '<option value="">' +
            (subjects.length ? 'Select subject' : 'No subjects available yet') + '</option>' +
            subjects.map(function (s) {
                return '<option value="' + s.id + '">' + esc(s.subject_code + ' - ' + s.subject_name) + '</option>';
            }).join('');
        subjectSelect.value = chosen;
    }

    // The room list comes from Room Management, so it is refreshed together with the subjects
    function fillRooms(rooms) {
        const chosen = roomSelect.value;
        roomSelect.innerHTML = '<option value="">' +
            (rooms.length ? 'Select room' : 'No rooms available yet') + '</option>' +
            rooms.map(function (r) {
                return '<option value="' + r.id + '">' + esc(r.room_name + (r.building ? ' - ' + r.building : '')) + '</option>';
            }).join('');
        roomSelect.value = chosen;
    }

    // The section list comes from Section Management
    function fillSections(sections) {
        // An old api/myrequest.php does not send the sections at all
        if (!sections) {
            sectionSelect.innerHTML = '<option value="">Section list missing - update api/myrequest.php</option>';
            return;
        }
        const chosen = sectionSelect.value;
        sectionSelect.innerHTML = '<option value="">' +
            (sections.length ? 'Select section' : 'No sections available yet') + '</option>' +
            sections.map(function (s) {
                return '<option value="' + s.id + '">' + esc(s.section_name + (s.program ? ' - ' + s.program : '')) + '</option>';
            }).join('');
        sectionSelect.value = chosen;
    }

    // If the chosen subject and section already have a class, the request will update it, so show its current details.
    // prefill: copy the class's room, day and time into the form (done when the subject or section is changed)
    function checkExisting(prefill) {
        const matches = mySchedules.filter(function (r) {
            return subjectSelect.value && sectionSelect.value &&
                String(r.subject_id) === subjectSelect.value && String(r.section_id) === sectionSelect.value;
        });
        if (!matches.length) { existingNote.style.display = 'none'; return; }
        const dayEl = document.getElementById('rqDay');
        const m = matches.find(function (r) { return r.day_of_week === dayEl.value; }) || matches[0];
        if (prefill) {
            dayEl.value = m.day_of_week;
            roomSelect.value = String(m.room_id);
            document.getElementById('rqStart').value = m.start_time;
            document.getElementById('rqEnd').value = m.end_time;
        }
        existingNote.textContent = 'You already have this class (' + DAYS[m.day_of_week] + ' ' + timeRange(m) + ', Room ' + m.room_name +
            '). Your request will update that schedule instead of adding a new one.';
        existingNote.style.display = '';
    }
    subjectSelect.addEventListener('change', function () { checkExisting(true); });
    sectionSelect.addEventListener('change', function () { checkExisting(true); });
    const dayEl0 = document.getElementById('rqDay');
    if (dayEl0) dayEl0.addEventListener('change', function () { checkExisting(false); });

    async function loadRequests() {
        const res = await api('myrequest.php');
        if (!res.success) {
            reqBody.innerHTML = empty(9, esc(res.message || 'Could not load your requests.'));
            // Show the problem in the dropdowns too, instead of leaving them empty
            [subjectSelect, roomSelect, sectionSelect].forEach(function (select) {
                select.innerHTML = '<option value="">Could not load - ' + esc(res.message || 'server error') + '</option>';
            });
            return;
        }

        fillSubjects(res.subjects);
        fillRooms(res.rooms || []);
        fillSections(res.sections);

        if (!res.data.length) {
            reqBody.innerHTML = empty(9, 'You have not sent any requests yet.');
            return;
        }
        reqBody.innerHTML = res.data.map(function (r) {
            const cancel = '<button class="mini-btn bad" data-cancel="' + r.id + '" data-status="' + esc(r.status) + '">' +
                (r.status === 'pending' ? 'Cancel' : 'Delete') + '</button>';
            return '<tr><td>' + esc((r.created_at || '').slice(0, 10)) + '</td><td>' + esc(r.subject_code || '—') +
                '</td><td>' + esc(r.section_name || '—') + '</td><td>' + esc(r.room_name || '—') + '</td><td>' + esc(DAYS[r.day_of_week]) + '</td><td>' + esc(timeRange(r)) +
                '</td><td>' + esc(r.notes || '—') + '</td><td class="status-' + esc(r.status) + '">' + esc(r.status) +
                '</td><td class="act">' + cancel + '</td></tr>';
        }).join('');
    }

    function show(text, ok) {
        message.textContent = text;
        message.style.color = ok ? '#5ad08a' : '#ff6b6b';
    }

    sendBtn.addEventListener('click', async function () {
        const body = {
            subject_id: subjectSelect.value,
            room_id: roomSelect.value,
            section_id: sectionSelect.value,
            day_of_week: document.getElementById('rqDay').value,
            start_time: document.getElementById('rqStart').value,
            end_time: document.getElementById('rqEnd').value,
            notes: document.getElementById('rqNotes').value,
        };
        if (!body.subject_id) return show('Please choose a subject.', false);
        if (!body.room_id) return show('Please choose a room.', false);
        if (!body.section_id) return show('Please choose a section.', false);
        if (!body.start_time || !body.end_time) return show('Please choose a start and end time.', false);
        if (body.start_time >= body.end_time) return show('End time must be later than start time.', false);

        sendBtn.disabled = true;
        try {
            const res = await api('myrequest.php', { method: 'POST', body: body });
            show(res.message, res.success);
            if (res.success) {
                document.getElementById('rqStart').value = '';
                document.getElementById('rqEnd').value = '';
                document.getElementById('rqNotes').value = '';
                loadRequests();
            }
        } finally {
            sendBtn.disabled = false;
        }
    });

    reqBody.addEventListener('click', async function (e) {
        const btn = e.target.closest('button[data-cancel]');
        if (!btn) return;
        const pending = btn.dataset.status === 'pending';
        if (!confirm(pending ? 'Cancel this request?' : 'Delete this request from your list?\nYour schedule will not be changed.')) return;
        const res = await api('myrequest.php?id=' + btn.dataset.cancel, { method: 'DELETE' });
        toast(res.message, res.success);
        loadRequests();
    });

    // Reload when a page is opened, so approved requests and new lists show up without refreshing the browser
    document.querySelector('.sidebar a[data-page="myRequests"]').addEventListener('click', function () { loadSchedules(); loadRequests(); });
    document.querySelector('.sidebar a[data-page="mySchedules"]').addEventListener('click', loadSchedules);

    loadSchedules();
    loadRequests();
})();