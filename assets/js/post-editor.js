(function () {
    'use strict';
    var box = document.querySelector('.wplocation-post-audience');
    if (!box) return;
    var mode = box.querySelector('#wplocation-post-mode');
    var picker = box.querySelector('.wplocation-post-picker');
    var search = box.querySelector('#wplocation-post-search');
    var rows = Array.from(box.querySelectorAll('.wplocation-post-countries label'));
    function refresh() {
        picker.hidden = mode.value === 'all';
        var query = search.value.trim().toLowerCase();
        var code = query.length === 2 && rows.some(function (row) { return row.dataset.iso === query; });
        rows.forEach(function (row) { row.hidden = code ? row.dataset.iso !== query : row.dataset.search.indexOf(query) === -1; });
    }
    mode.addEventListener('change', refresh);
    search.addEventListener('input', refresh);
    search.addEventListener('keydown', function (event) { if (event.key === 'Enter') event.preventDefault(); });
    refresh();
}());
