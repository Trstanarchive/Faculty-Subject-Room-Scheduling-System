// Schedule Requests page (admin): shows the requests faculty sent, and lets the admin approve, reject or delete them
(function () {
    const { api, esc, toast, fmtTime, changed, DAYS } = App;

    const body = document.getElementById('requestData');
    const COLS = 10;
    const empty = function (text) { return '<tr class="empty-row"><td colspan="' + COLS + '">' + text + '</td></tr>'; };
    const timeRange = function (r) { return fmtTime(r.start_time) + ' - ' + fmtTime(r.end_time); };

    async function load() {
        const res = await api('requests.php');
        if (!res.success) { body.innerHTML = empty(esc(res.message || 'Could not load requests.')); return; }
        if (!res.data.length) { body.innerHTML = empty('No requests from faculty yet.'); return; }

        body.innerHTML = res.data.map(function (r) {
            const buttons = (r.status !== 'approved' ? '<button class="mini-btn" data-status="approved" data-id="' + r.id + '">Approve</button>' : '') +
                (r.status !== 'rejected' ? '<button class="mini-btn bad" data-status="rejected" data-id="' + r.id + '">Reject</button>' : '') +
                '<button class="mini-btn bad" data-delete="' + r.id + '">Delete</button>';
            return '<tr><td>' + esc((r.created_at || '').slice(0, 10)) + '</td><td>' + esc(r.full_name) +
                '</td><td>' + esc(r.subject_code || '—') + (Number(r.has_existing) && r.status !== 'approved' ? ' <small title="Approving updates the existing schedule">(update)</small>' : '') + '</td><td>' + esc(r.section_name || '—') + '</td><td>' + esc(r.room_name || '—') +
                '</td><td>' + esc(DAYS[r.day_of_week]) + '</td><td>' + esc(timeRange(r)) +
                '</td><td>' + esc(r.notes || '—') + '</td><td class="status-' + esc(r.status) + '">' + esc(r.status) +
                '</td><td class="act">' + buttons + '</td></tr>';
        }).join('');
    }

    body.addEventListener('click', async function (e) {
        const setBtn = e.target.closest('button[data-status]');
        const delBtn = e.target.closest('button[data-delete]');
        if (setBtn) {
            const res = await api('requests.php?id=' + setBtn.dataset.id, { method: 'PUT', body: { status: setBtn.dataset.status } });
            toast(res.message, res.success);
            load();
            if (res.success && setBtn.dataset.status === 'approved') changed();   // approving changes the schedules, so refresh them too
        } else if (delBtn && confirm('Delete this request?')) {
            const res = await api('requests.php?id=' + delBtn.dataset.delete, { method: 'DELETE' });
            toast(res.message, res.success);
            load();
        }
    });

    // Reload when the page is opened, so new requests appear without refreshing the browser
    document.querySelector('.sidebar a[data-page="requests"]').addEventListener('click', load);
    document.addEventListener('app:changed', load);
    load();
})();