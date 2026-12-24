(function () {
    function init() {
        document.querySelectorAll('[data-backsafe-selector]').forEach(function (group) {
            const search = group.querySelector('[data-filter]');
            const rows = Array.from(group.querySelectorAll('[data-option]'));
            search.addEventListener('input', function () {
                const term = search.value.toLowerCase().trim();
                rows.forEach(function (row) {
                    row.hidden = !row.textContent.toLowerCase().includes(term);
                });
            });
            [['[data-select-visible]',true],['[data-clear-visible]',false]].forEach(function (pair) {
                group.querySelector(pair[0]).addEventListener('click', function () {
                    rows.filter(row => !row.hidden).forEach(function(row) { row.querySelector('input').checked = pair[1]; });
                });
            });
        });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); }
    else { init(); }
}());
