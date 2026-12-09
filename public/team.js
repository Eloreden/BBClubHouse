'use strict';
const teamNameEdit = document.querySelector('.team-name-edit');
const teamNameForm = document.getElementById('team-name-form');
if (teamNameEdit && teamNameForm) {
    const toggleTeamName = (open) => {
        teamNameForm.hidden = !open;
        teamNameEdit.setAttribute('aria-expanded', String(open));
        if (open) teamNameForm.querySelector('input[name="name"]').focus();
    };
    teamNameEdit.addEventListener('click', () => toggleTeamName(teamNameForm.hidden));
    teamNameForm.querySelector('.team-name-cancel').addEventListener('click', () => toggleTeamName(false));
}
const position = document.getElementById('hire-position');
if (position) {
    const name = document.getElementById('hire-name');
    const number = document.getElementById('hire-number');
    let suggestedName = name.value;
    const describe = () => {
        const option = position.selectedOptions[0];
        document.getElementById('position-info').textContent = option?.dataset.description || '';
        const nextName = `${option?.dataset.positionName || ''} ${number.value}`;
        if (name.value === suggestedName || name.value.trim() === '') name.value = nextName;
        suggestedName = nextName;
    };
    position.addEventListener('change', describe);
    number.addEventListener('input', describe);
    describe();
}
const playerPanels = new Map();
function openPlayer(id, mode = 'advances', toggle = false) {
    const row = document.getElementById(`player-${id}`);
    if (!row) return;
    const close = toggle && !row.hidden && row.dataset.mode === mode;
    row.hidden = close;
    row.dataset.mode = mode;
    const template = row.querySelector('.player-panel-template');
    const host = row.querySelector('.player-panel-host');
    if (template && host) {
        const key = `${id}:${mode}`;
        if (!playerPanels.has(key)) {
            const panel = document.createElement('div');
            panel.className = 'grid player-controls';
            template.content.querySelectorAll('[data-player-panel]').forEach(section => {
                if (section.dataset.playerPanel === mode) panel.appendChild(section.cloneNode(true));
            });
            playerPanels.set(key, panel);
        }
        host.replaceChildren(...(close ? [] : [playerPanels.get(key)]));
    }
    for (const [attribute, panelMode] of [['data-player', 'advances'], ['data-edit-player', 'edit'], ['data-record-player', 'record']]) {
        document.querySelectorAll(`[${attribute}]`).forEach(button => {
            if (button.getAttribute(attribute) === String(id)) button.setAttribute('aria-expanded', String(!close && mode === panelMode));
        });
    }
    if (mode === 'edit' && !close) {
        const identity = document.getElementById(`identity-${id}`);
        if (identity) { identity.querySelector('input[name="name"]')?.focus(); }
    }
}
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-confirm]');
    if (button && !window.confirm(button.dataset.confirm)) event.preventDefault();
    const player = event.target.closest('[data-player]');
    if (player) openPlayer(player.dataset.player, 'advances', true);
    const edit = event.target.closest('[data-edit-player]');
    if (edit) openPlayer(edit.dataset.editPlayer, 'edit', true);
    const record = event.target.closest('[data-record-player]');
    if (record) openPlayer(record.dataset.recordPlayer, 'record', true);
});
const table = document.getElementById('roster-table');
if (table) {
    let sortKey = 'number';
    let direction = 1;
    const collator = new Intl.Collator(document.documentElement.lang || 'it', {numeric: true, sensitivity: 'base'});
    table.querySelectorAll('[data-sort]').forEach(button => button.addEventListener('click', () => {
        direction = sortKey === button.dataset.sort ? -direction : 1;
        sortKey = button.dataset.sort;
        const rows = [...table.querySelectorAll('.player-group')];
        rows.sort((a, b) => direction * (sortKey === 'position'
            ? collator.compare(a.dataset.position, b.dataset.position)
            : Number(a.dataset[sortKey]) - Number(b.dataset[sortKey])) || Number(a.dataset.number) - Number(b.dataset.number));
        rows.forEach(row => table.appendChild(row));
        table.querySelectorAll('[data-sort]').forEach(control => {
            const active = control.dataset.sort === sortKey;
            control.closest('th').setAttribute('aria-sort', active ? (direction === 1 ? 'ascending' : 'descending') : 'none');
            control.querySelector('.sort-arrow').textContent = active ? (direction === 1 ? '↑' : '↓') : '';
        });
    }));
}
function openHashPlayer() {
    const match = location.hash.match(/^#player-(\d+)$/);
    if (match) openPlayer(match[1]);
}
window.addEventListener('hashchange', openHashPlayer);
openHashPlayer();
