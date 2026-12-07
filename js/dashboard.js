// Dashboard page: totals, today's classes and the 5 newest schedules
(function () {
    const { api, esc, fmtTime, DAYS } = App;
    const DAY_KEYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

    function empty(cols, text) {
        return '<tr class="empty-row"><td colspan="' + cols + '">' + text + '</td></tr>';
    }
    const timeRange = function (r) { return fmtTime(r.start_time) + ' - ' + fmtTime(r.end_time); };

    async function loadStats() {
        const res = await api('stats.php');
        if (!res.success) return;
        const map = { totalFaculty: 'faculty', totalSubjects: 'subjects', totalSections: 'sections', totalRooms: 'rooms' };
        Object.keys(map).forEach(function (key) {
            document.querySelectorAll('[data-count="' + key + '"]').forEach(function (el) { el.textContent = res.counts[map[key]]; });
        });
    }

    async function loadToday() {
        const body = document.getElementById('dashboardTodayData');
        const res = await api('schedules.php?day=' + DAY_KEYS[new Date().getDay()]);
        if (!res.success || !res.data.length) { body.innerHTML = empty(5, 'No classes scheduled today.'); return; }
        body.innerHTML = res.data.map(function (r) {
            return '<tr><td>' + esc(r.full_name) + '</td><td>' + esc(r.subject_code) + '</td><td>' + esc(r.section_name) +
                '</td><td>' + esc(r.room_name) + '</td><td>' + esc(timeRange(r)) + '</td></tr>';
        }).join('');
    }

    async function loadRecent() {
        const body = document.getElementById('recentData');
        const res = await api('schedules.php?recent=5');
        if (!res.success || !res.data.length) { body.innerHTML = empty(7, 'No schedules yet.'); return; }
        body.innerHTML = res.data.map(function (r) {
            return '<tr><td>' + esc((r.created_at || '').slice(0, 10)) + '</td><td>' + esc(r.full_name) + '</td><td>' + esc(r.subject_code) +
                '</td><td>' + esc(r.section_name) + '</td><td>' + esc(r.room_name) + '</td><td>' + esc(DAYS[r.day_of_week]) +
                '</td><td>' + esc(timeRange(r)) + '</td></tr>';
        }).join('');
    }

    function loadAll() { loadStats(); loadToday(); loadRecent(); }
    document.addEventListener('app:changed', loadAll);
    loadAll();
})();