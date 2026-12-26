// contents.js - Tela Conteúdos. Categoria, tag e aba ficam no endereço da página

let { items, trash } = PAGE;
const selected = new Set();
const TABS = [['', 'Todos'], ['published', 'Publicados'], ['draft', 'Rascunhos'], ['scheduled', 'Agendados'], ['trash', 'Lixeira']];
const query = () => Object.fromEntries(new URLSearchParams(location.search));
const inCategory = (item, category) => !category || item.path.startsWith(category + '/');

function go(params) {
    const next = Object.fromEntries(Object.entries({ ...query(), ...params }).filter(([, value]) => value));
    history.pushState({}, '', 'index.php' + (Object.keys(next).length ? '?' + new URLSearchParams(next) : ''));
    selected.clear();
    render();
}

function visible() {
    const { cat = '', tag = '', tab = '' } = query();
    const term = normalize($('#filter').value.trim());
    const matches = (item) => !term || normalize([item.title, item.path, ...(item.tags || [])].join(' ')).includes(term);
    if (tab === 'trash') return trash.filter(matches);
    return items.filter((item) => inCategory(item, cat) && (!tag || item.tags.includes(tag)) && (!tab || item.status === tab) && matches(item));
}

function render() {
    const { cat = '', tag = '', tab = '' } = query();
    const isTrash = tab === 'trash';
    const scope = items.filter((item) => inCategory(item, cat) && (!tag || item.tags.includes(tag)));
    const rows = visible();
    const shown = new Set(rows.map((row) => row.id || row.path));
    [...selected].forEach((key) => shown.has(key) || selected.delete(key));

    const category = PANEL.categories.find((c) => c.path === cat);
    $('#heading').textContent = isTrash ? 'Lixeira' : cat ? categoryLabel(cat) : 'Conteúdos';
    $('#subheading').innerHTML = isTrash ? 'Os conteúdos excluídos ficam aqui até você apagá-los de vez.' : [cat && `<span class="mono">/${esc(cat)}</span>`, esc(category?.description || ''), tag && `Tag “${esc(tag)}” <button type="button" class="tag" data-clear-tag>limpar</button>`].filter(Boolean).join(' · ') || plural(items.length, 'conteúdo', 'conteúdos');
    $('#edit-category').hidden = !category || isTrash;
    document.body.dataset.category = cat;
    renderSideCategories(Object.fromEntries(PANEL.categories.map((c) => [c.path, items.filter((item) => inCategory(item, c.path)).length])));

    $('#tabs').innerHTML = TABS.map(([key, name]) => `<button type="button" class="tab" data-tab="${key}" aria-pressed="${key === tab}">${name} ${key === 'trash' ? trash.length : key ? scope.filter((item) => item.status === key).length : scope.length}</button>`).join('');
    $('#table').hidden = !rows.length;
    $('#rows').innerHTML = rows.map((item) => {
        const key = item.id || item.path;
        const check = `<td class="col-check"><input type="checkbox" data-check="${esc(key)}" aria-label="Selecionar ${esc(item.title)}"${selected.has(key) ? ' checked' : ''}></td>`;
        if (isTrash) {
            return `<tr>${check}<td class="doc"><strong>${esc(item.title)}</strong><span class="path mono">/${esc(item.path)}</span></td><td class="state"></td><td class="when">Excluído ${when(item.deleted)}</td>
                <td class="acts"><button type="button" class="btn" data-restore="${esc(key)}">${icon('undo')}Restaurar</button></td></tr>`;
        }
        return `<tr>${check}<td class="doc"><a class="title" href="${esc(editorUrl(item.path))}">${esc(item.title)}</a><span class="path mono">/${esc(item.path)}</span>${item.tags.map((t) => `<button type="button" class="tag" data-tag="${esc(t)}">#${esc(t)}</button>`).join(' ')}</td>
            <td class="state"><span class="st" data-s="${item.status}">${STATUS[item.status]}</span>${item.status === 'scheduled' ? `<div class="help">${fullDate(item.publishAt)}</div>` : ''}</td>
            <td class="when" title="${fullDate(item.modified * 1000)}">${when(item.modified)}</td>
            <td class="acts"><a class="ib" href="${esc(siteUrl(item.path))}" target="_blank" rel="noopener" title="Ver no site" aria-label="Ver no site: ${esc(item.title)}">${icon('eye')}</a><button type="button" class="ib" data-duplicate="${esc(key)}" title="Duplicar" aria-label="Duplicar ${esc(item.title)}">${icon('double')}</button><button type="button" class="ib" data-trash="${esc(key)}" title="Excluir" aria-label="Excluir ${esc(item.title)}">${icon('trash')}</button></td></tr>`;
    }).join('');

    const term = $('#filter').value.trim();
    $('#empty').hidden = rows.length > 0;
    $('#empty').innerHTML = isTrash ? 'A lixeira está vazia.' : term
        ? `Nenhum título, endereço ou tag com “${esc(term)}”.<br><button type="button" class="btn" data-search-text>${icon('search')}Buscar também no texto</button>`
        : tab || tag || cat ? `Nenhum conteúdo aqui.<br><a class="btn" href="editor.php?category=${encodeURIComponent(cat)}">${icon('plus')}Novo conteúdo</a>`
            : `Seu site ainda não tem conteúdos.<br><a class="btn primary" href="editor.php">${icon('plus')}Criar o primeiro</a>`;
    renderBulk();
}

function renderBulk() {
    const isTrash = query().tab === 'trash';
    const rows = visible();
    $('#check-all').checked = rows.length > 0 && selected.size === rows.length;
    $('#check-all').indeterminate = selected.size > 0 && selected.size < rows.length;
    $('#bulk').hidden = !selected.size;
    if (!selected.size) return;
    $('#bulk').innerHTML = `<strong>${plural(selected.size, 'selecionado', 'selecionados')}</strong>` + (isTrash
        ? '<button type="button" class="btn" data-bulk="restore">Restaurar</button><button type="button" class="btn danger" data-bulk="purge">Apagar de vez</button>'
        : `<button type="button" class="btn" data-bulk="published">Publicar</button><button type="button" class="btn" data-bulk="draft">Voltar a rascunho</button><select class="input" id="bulk-move" aria-label="Mover para a categoria"><option value="-" selected>Mover para…</option>${categoryOptions('-')}</select><button type="button" class="btn danger" data-bulk="trash">Excluir</button>`);
}

/** Chama a API para vários conteúdos e atualiza a lista com o que voltou */
async function run(action, keys, message, extra = {}, options = null) {
    const result = await attempt(() => api(action, { items: keys, ...extra }));
    if (!result) return;
    ({ items, trash } = result);
    selected.clear();
    render();
    const done = Object.keys(result.done).length;
    if (done) toast(message(done), options ? options(result) : {});
    if (result.errors.length) toast(result.errors.join(' '), { bad: true });
}
const sendToTrash = (keys) => run('trash', keys, (n) => n === 1 ? 'Conteúdo movido para a lixeira.' : `${n} conteúdos movidos para a lixeira.`, {}, (result) => ({ action: 'Desfazer', run: () => restore(Object.values(result.done)) }));
const restore = (ids) => run('restore', ids, (n) => `${plural(n, 'conteúdo restaurado', 'conteúdos restaurados')}.`);

document.addEventListener('click', async (event) => {
    const el = event.target.closest('[data-tab], [data-tag], [data-clear-tag], [data-search-text], [data-duplicate], [data-trash], [data-restore], [data-bulk], a[data-cat]');
    if (!el || event.ctrlKey || event.metaKey) return;
    const data = el.dataset;
    if (data.tab !== undefined) go({ tab: data.tab });
    else if (data.tag !== undefined) go({ tag: data.tag, tab: '' });
    else if (data.clearTag !== undefined) go({ tag: '' });
    else if (data.searchText !== undefined) Palette.open($('#filter').value.trim());
    else if (data.cat !== undefined) { event.preventDefault(); go({ cat: data.cat, tag: '', tab: '' }); }
    else if (data.trash !== undefined) sendToTrash([data.trash]);
    else if (data.restore !== undefined) restore([data.restore]);
    else if (data.duplicate !== undefined) {
        const result = await attempt(() => api('duplicate', { path: data.duplicate }), el);
        if (!result) return;
        ({ items, trash } = result);
        render();
        toast('Cópia criada como rascunho.', { action: 'Abrir', run: () => { location.href = editorUrl(result.path); } });
    } else if (data.bulk) {
        const keys = [...selected];
        if (data.bulk === 'trash') sendToTrash(keys);
        else if (data.bulk === 'restore') restore(keys);
        else if (data.bulk === 'purge') {
            if (await confirmDialog('Apagar de vez?', `${plural(keys.length, 'conteúdo será apagado', 'conteúdos serão apagados')}. Não dá para desfazer.`, 'Apagar de vez')) run('purge', keys, (n) => `${plural(n, 'conteúdo apagado', 'conteúdos apagados')}.`);
        } else run('status', keys, (n) => data.bulk === 'published' ? `${plural(n, 'conteúdo publicado', 'conteúdos publicados')}.` : `${plural(n, 'conteúdo voltou', 'conteúdos voltaram')} a rascunho.`, { status: data.bulk });
    }
});

document.addEventListener('change', (event) => {
    if (event.target.dataset.check !== undefined) {
        event.target.checked ? selected.add(event.target.dataset.check) : selected.delete(event.target.dataset.check);
        renderBulk();
    } else if (event.target.id === 'check-all') {
        visible().forEach((row) => event.target.checked ? selected.add(row.id || row.path) : selected.delete(row.id || row.path));
        render();
    } else if (event.target.id === 'bulk-move' && event.target.value !== '-') {
        const category = event.target.value;
        run('move', [...selected], (n) => `${plural(n, 'conteúdo movido', 'conteúdos movidos')}. Os endereços antigos redirecionam.`, { category });
    }
});
$('#filter').oninput = render;

async function category(original) {
    const result = await categoryDialog({ original, parent: original ? '' : query().cat, themed: PAGE.themed.includes(original) });
    if (result) location.href = 'index.php' + (result.path ? '?cat=' + encodeURIComponent(result.path) : '');
}
$('#new-category').onclick = () => category('');
$('#edit-category').onclick = () => category(query().cat);

Palette.commands = [
    { title: 'Nova categoria', run: () => category('') },
    { title: 'Ver rascunhos', run: () => go({ tab: 'draft', cat: '', tag: '' }) },
    { title: 'Ver lixeira', run: () => go({ tab: 'trash', cat: '', tag: '' }) },
];
window.addEventListener('popstate', () => { selected.clear(); render(); });
render();
