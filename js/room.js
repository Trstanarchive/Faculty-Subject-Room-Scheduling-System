// js/room.js - ROOM MANAGEMENT (Person 2)
(function () {
    const { esc, createCrud } = App;
    let roomNames = [];   // kept up to date by onLoaded, used to suggest the next room number

    // 201, 202, 203 ... = highest room number + 1 (starts at 201 when there are no rooms yet)
    function nextRoomNo() {
        const nums = roomNames.map(function (n) { return parseInt(n, 10); })
            .filter(function (n) { return !isNaN(n); });
        return String(nums.length ? Math.max.apply(null, nums) + 1 : 201);
    }

    createCrud({
        type: 'rooms',
        tbody: '#roomData',
        addBtn: '[data-add="room"]',
        singular: 'Room',
        fields: [
            { name: 'room_name', label: 'Room No.', required: true, default: nextRoomNo },
            { name: 'building',  label: 'Building' },
            { name: 'room_type', label: 'Room Type', type: 'select', options: ['Lecture', 'Laboratory'] },
            { name: 'capacity',  label: 'Capacity', type: 'number' },
        ],
        cells: function (r) { return [esc(r.room_name), esc(r.room_type || '—'), esc(r.capacity ?? '—')]; },
        nameOf: function (r) { return r.room_name; },
        onLoaded: function (rows) { roomNames = rows.map(function (r) { return r.room_name; }); },
    });
})();