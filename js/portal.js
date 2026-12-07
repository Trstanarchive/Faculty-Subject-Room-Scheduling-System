// Faculty page: the faculty member's own schedules and schedule requests
(function () {
    const { api, esc, fmtTime, toast, DAYS } = App;

    const schedBody = document.getElementById('mySchedData');
    const reqBody = document.getElementById('myRequestData');
    const subjectSelect = document.getElementById('rqSubject');
    const message = document.getElementById('rqMessage');
    const sendBtn = document.getElementById('rqSend');

    const timeRange = function (r) { return fmtTime(r.start_time) + ' - ' + fmtTime(r.end_time); };
    const empty = function (cols, text) { return '<tr class="empty-row"><td colspan="' + cols + '">' + text + '</td></tr>'; };

    async function loadSchedules() {
        const res = await api('my_schedules.php');
        if (!res.success || !res.data.length) {
            schedBody.innerHTML = empty(5, 'No classes assigned yet. You can send a schedule request.');
            return;
        }
        schedBody.innerHTML = res.data.map(function (r) {
            return '<tr><td>' + esc(DAYS[r.day_of_week]) + '</td><td>' + esc(r.subject_code + ' - ' + r.subject_name) +
                '</td><td>' + esc(r.section_name) + '</td><td>' + esc(r.room_name) +
                '</td><td>' + esc(timeRange(r)) + '</td></tr>';
        }).join('');
    }

    async function loadRequests() {
        const res = await api('my_requests.php');
        if (!res.success) {
            reqBody.innerHTML = empty(7, esc(res.message || 'Could not load your requests.'));
            return;
        }

        // Fill the subject list once
        if (subjectSelect.options.length <= 1) {
            res.subjects.forEach(function (s) {
                const option = document.createElement('option');
                option.value = s.id;
                option.textContent = s.subject_code + ' - ' + s.subject_name;
                subjectSelect.appendChild(option);
            });
        }

        if (!res.data.length) {
            reqBody.innerHTML = empty(7, 'You have not sent any requests yet.');
            return;
        }
        reqBody.innerHTML = res.data.map(function (r) {
            const cancel = r.status === 'pending'
                ? '<button class="mini-btn bad" data-cancel="' + r.id + '">Cancel</button>' : '';
            return '<tr><td>' + esc((r.created_at || '').slice(0, 10)) + '</td><td>' + esc(r.subject_code || '—') +
                '</td><td>' + esc(DAYS[r.day_of_week]) + '</td><td>' + esc(timeRange(r)) +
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
            day_of_week: document.getElementById('rqDay').value,
            start_time: document.getElementById('rqStart').value,
            end_time: document.getElementById('rqEnd').value,
            notes: document.getElementById('rqNotes').value,
        };
        if (!body.start_time || !body.end_time) return show('Please choose a start and end time.', false);
        if (body.start_time >= body.end_time) return show('End time must be later than start time.', false);

        sendBtn.disabled = true;
        try {
            const res = await api('my_requests.php', { method: 'POST', body: body });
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
        if (!btn || !confirm('Cancel this request?')) return;
        const res = await api('my_requests.php?id=' + btn.dataset.cancel, { method: 'DELETE' });
        toast(res.message, res.success);
        loadRequests();
    });

    loadSchedules();
    loadRequests();
})();