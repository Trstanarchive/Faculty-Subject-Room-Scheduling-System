// Subject Management page
(function () {
    const { esc, createCrud } = App;

    createCrud({
        type: 'subjects',
        tbody: '#subjectData',
        addBtn: '[data-add="subject"]',
        singular: 'Subject',
        fields: [
            { name: 'subject_code', label: 'Subject Code', required: true },
            { name: 'subject_name', label: 'Subject Name', required: true },
            { name: 'units',        label: 'Units', type: 'number' },
        ],
        cells: function (r) { return [esc(r.subject_code ? r.subject_code + ' - ' + r.subject_name : ''), esc(r.units ?? '—'), esc(r.faculty_count ?? 0)]; },
        nameOf: function (r) { return r.subject_code; },
        onLoaded: function (rows) {
            const assigned = rows.filter(function (r) { return Number(r.faculty_count) > 0; }).length;
            document.getElementById('subjectAssigned').textContent = assigned;
            document.getElementById('subjectUnassigned').textContent = rows.length - assigned;
        },
    });
})();