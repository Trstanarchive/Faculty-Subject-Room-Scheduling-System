// Schedule Reports page: every schedule that was added, newest first, with a delete button
(function () {
    const { api, esc, fmtTime, toast, changed, DAYS } = App;
    const body = document.getElementById('reportData');
    const search = document.getElementById('reportSearch');
    const title = document.getElementById('reportTitle');
    let rows = [];

    function render() {
        const q = search.value.trim().toLowerCase();
        const list = rows.filter(function (r) {
            if (!q) return true;
            return [r.full_name, r.subject_code, r.subject_name, r.section_name, r.room_name, DAYS[r.day_of_week]]
                .join(' ').toLowerCase().indexOf(q) !== -1;
        });

        title.textContent = 'All Added Schedules (' + list.length + ')';

        if (!list.length) {
            body.innerHTML = '<tr class="empty-row"><td colspan="8">' +
                (rows.length ? 'No schedules match your search.' : 'No schedules yet.') + '</td></tr>';
            return;
        }
        body.innerHTML = list.map(function (r) {
            return '<tr><td>' + esc((r.created_at || '').slice(0, 10)) + '</td><td>' + esc(r.full_name) +
                '</td><td>' + esc(r.subject_code) + '</td><td>' + esc(r.section_name) +
                '</td><td>' + esc(r.room_name) + '</td><td>' + esc(DAYS[r.day_of_week]) +
                '</td><td>' + esc(fmtTime(r.start_time) + ' - ' + fmtTime(r.end_time)) +
                '</td><td class="act"><button class="icon-btn" data-del="' + r.id + '" title="Remove schedule">' +
                '<img src="images/delete.png" alt="Remove"></button></td></tr>';
        }).join('');
    }

    async function load() {
        const res = await api('schedules.php');
        rows = res.success ? res.data : [];
        rows.sort(function (a, b) { return b.id - a.id; });
        render();
    }

    // Delete a schedule when its trash icon is clicked
    body.addEventListener('click', async function (e) {
        const btn = e.target.closest('button[data-del]');
        if (!btn) return;
        const r = rows.find(function (x) { return String(x.id) === btn.dataset.del; });
        if (!r) return;
        const label = r.subject_code + ' - ' + r.full_name + ' (' + DAYS[r.day_of_week] + ' ' +
            fmtTime(r.start_time) + ' - ' + fmtTime(r.end_time) + ')';
        if (!confirm('Remove this schedule?\n' + label)) return;

        const res = await api('schedules.php?id=' + r.id, { method: 'DELETE' });
        toast(res.success ? 'Schedule removed.' : (res.message || 'Could not remove.'), res.success);
        if (res.success) changed();   // Reloads every page that shows schedules
    });

    search.addEventListener('input', render);
    document.addEventListener('app:changed', load);
    load();
})();