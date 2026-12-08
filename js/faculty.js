// Faculty Management page
(function () {
    const { esc, createCrud } = App;

    createCrud({
        type: 'faculty',
        tbody: '#facultyData',
        // No Add button: faculty are added automatically when they sign up
        singular: 'Faculty',
        fields: [
            { name: 'full_name',  label: 'Full Name',  required: true },
            { name: 'email',      label: 'Email',      type: 'email' },
            { name: 'department', label: 'Department' },
        ],
        // One entry per table column. The Actions column is added automatically.
        cells: function (r) {
            return [esc(r.id), esc(r.full_name), esc(r.email || '—'), esc(r.assignments || '—')];
        },
        nameOf: function (r) { return r.full_name; },
        onLoaded: function (rows) {
            const assigned = rows.filter(function (r) { return r.assignments; }).length;
            document.querySelectorAll('[data-count="facultyAssigned"]').forEach(function (el) { el.textContent = assigned; });
            document.querySelectorAll('[data-count="facultyUnassigned"]').forEach(function (el) { el.textContent = rows.length - assigned; });
        },
    });
})();