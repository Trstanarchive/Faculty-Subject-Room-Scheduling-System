// js/section.js - SECTION MANAGEMENT (Person 2)
(function () {
    const { esc, createCrud } = App;

    createCrud({
        type: 'sections',
        tbody: '#sectionData',
        addBtn: '[data-add="section"]',
        singular: 'Section',
        fields: [
            { name: 'section_name', label: 'Section Name', required: true },
            { name: 'year_level',   label: 'Year Level' },
            { name: 'program',      label: 'Program' },
        ],
        cells: function (r) { return [esc(r.section_name), esc(r.program || '—')]; },
        nameOf: function (r) { return r.section_name; },
    });
})();
