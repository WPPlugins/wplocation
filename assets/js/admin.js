(function () {
  const form = document.getElementById('wplocation-rule-form');
  if (!form) return;

  const filter = document.getElementById('wplocation-country-filter');
  const picker = document.getElementById('wplocation-country-picker');
  const browse = document.getElementById('wplocation-browse-countries');
  const selected = document.getElementById('wplocation-selected-countries');
  const count = document.getElementById('wplocation-country-count');
  const summary = document.getElementById('wplocation-audience-summary');
  const validation = document.getElementById('wplocation-rule-validation');
  const radios = Array.from(form.querySelectorAll('input[name="rule_action"]'));
  const rows = Array.from(form.querySelectorAll('.wplocation-country-option'));
  let expanded = false;

  function currentMode() {
    return (radios.find(radio => radio.checked) || radios[0]).value;
  }

  function checkedRows() {
    return rows.filter(row => row.querySelector('input').checked);
  }

  function refresh() {
    const mode = currentMode();
    const chosen = checkedRows();
    const query = filter.value.trim().toLocaleLowerCase();
    picker.hidden = mode === 'all';
    selected.replaceChildren();
    if (!chosen.length) {
      const empty = document.createElement('span');
      empty.className = 'wplocation-selection-empty';
      empty.textContent = form.dataset.none;
      selected.appendChild(empty);
    }
    chosen.forEach(row => {
      const name = row.querySelector('input').value;
      const chip = document.createElement('button');
      chip.type = 'button';
      chip.className = 'wplocation-country-chip';
      chip.textContent = name + ' ×';
      chip.setAttribute('aria-label', form.dataset.remove.replace('%s', name));
      chip.addEventListener('click', () => {
        row.querySelector('input').checked = false;
        refresh();
        filter.focus();
      });
      selected.appendChild(chip);
    });
    let shown = 0;
    rows.forEach(row => {
      const match = !query || row.textContent.toLocaleLowerCase().includes(query);
      row.hidden = !match || (!query && !expanded && !row.querySelector('input').checked);
      if (!row.hidden) shown++;
    });
    browse.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    browse.textContent = expanded ? form.dataset.collapse : form.dataset.browse;
    count.textContent = (shown === 1 ? form.dataset.match : form.dataset.matches).replace('%s', String(shown));
    const names = chosen.map(row => row.querySelector('input').value);
    const label = names.length > 3 ? names.slice(0, 3).join(', ') + ' +' + (names.length - 3) : names.join(', ');
    summary.textContent = mode === 'all' ? form.dataset.all : !names.length ? form.dataset.empty : form.dataset[mode].replace('%s', label);
    if (chosen.length) validation.hidden = true;
  }

  radios.forEach(radio => radio.addEventListener('change', refresh));
  rows.forEach(row => row.querySelector('input').addEventListener('change', refresh));
  filter.addEventListener('input', refresh);
  filter.addEventListener('keydown', event => { if (event.key === 'Enter') event.preventDefault(); });
  browse.addEventListener('click', () => { expanded = !expanded; filter.value = ''; refresh(); });
  form.addEventListener('submit', event => {
    if (currentMode() !== 'all' && !checkedRows().length) {
      event.preventDefault();
      validation.hidden = false;
      filter.focus();
    }
  });
  refresh();
}());
