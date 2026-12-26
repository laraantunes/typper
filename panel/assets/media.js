// media.js - Biblioteca de mídia

let items = PAGE.items;
let filter = new URLSearchParams(location.search).get('filtro') || '';
let current = '';
const FILTERS = [['', 'Todas', () => true], ['sem-uso', 'Sem uso', (i) => !i.usedIn.length], ['sem-descricao', 'Sem descrição', (i) => !i.alt]];
const size = (bytes) => bytes > 1048576 ? `${(bytes / 1048576).toFixed(1).replace('.', ',')} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;

function render() {
    const term = normalize($('#filter').value.trim());
    const rows = items.filter(FILTERS.find((f) => f[0] === filter)?.[2] || (() => true)).filter((i) => normalize(i.path).includes(term));
    $('#tabs').innerHTML = FILTERS.map(([key, name, test]) => `<button type="button" class="tab" data-filter="${key}" aria-pressed="${key === filter}">${name} ${items.filter(test).length}</button>`).join('');
    $('#grid').innerHTML = rows.map((i) => `<button type="button" class="thumb" data-path="${esc(i.path)}" aria-pressed="${i.path === current}"><img src="${esc(fileUrl(i.path))}" alt="" loading="lazy"><span>${esc(i.name)}<small>${size(i.bytes)}${i.usedIn.length ? '' : ' · sem uso'}</small></span></button>`).join('')
        || `<p class="empty">${items.length ? 'Nenhuma imagem com esse filtro.' : 'Nenhuma imagem ainda. Envie por aqui ou arraste para dentro de um texto.'}</p>`;
}

function renderDetail() {
    const item = items.find((i) => i.path === current);
    $('#detail').hidden = !item;
    if (!item) return;
    $('#detail').innerHTML = `<img src="${esc(fileUrl(item.path))}" alt="${esc(item.alt)}">
        <p class="muted">${item.width ? `${item.width} × ${item.height} px · ` : ''}${size(item.bytes)} · ${fullDate(item.modified * 1000)}</p>
        <form id="rename"><label for="name">Nome do arquivo</label><div class="inline"><input class="input mono" id="name" required value="${esc(item.name)}"><button class="btn">Renomear</button></div></form>
        <form id="alt-form"><label for="alt">Descrição da imagem</label><div class="inline"><input class="input" id="alt" value="${esc(item.alt)}"><button class="btn">Salvar</button></div><p class="help">Lida por leitores de tela e buscadores. Usada quando a imagem é inserida em um texto.</p></form>
        <div><h2 class="label">Aparece em</h2>${item.usedIn.length ? `<ul>${item.usedIn.map((p) => `<li><a href="${esc(editorUrl(p.path))}">${esc(p.title)}</a></li>`).join('')}</ul>` : '<p class="muted">Nenhum conteúdo.</p>'}</div>
        <div class="buttons"><button type="button" class="btn" id="copy">${icon('copy')}Copiar endereço</button><button type="button" class="btn danger" id="delete">${icon('trash')}Excluir</button></div>`;
    $('#rename').onsubmit = (event) => {
        event.preventDefault();
        attempt(async () => {
            const { path } = await api('media-rename', { path: item.path, name: $('#name').value });
            await reload(path);
            toast('Imagem renomeada. Os textos que a usam foram atualizados.');
        }, $('#rename button'));
    };
    $('#alt-form').onsubmit = (event) => {
        event.preventDefault();
        attempt(async () => {
            await api('media-alt', { path: item.path, alt: $('#alt').value });
            await reload(item.path);
            toast('Descrição salva.');
        }, $('#alt-form button'));
    };
    $('#copy').onclick = async () => { await copyText(fileUrl(item.path)); toast('Endereço copiado.'); };
    $('#delete').onclick = async () => {
        const text = item.usedIn.length ? `Ela aparece em ${plural(item.usedIn.length, 'conteúdo', 'conteúdos')}, que ${item.usedIn.length === 1 ? 'ficará' : 'ficarão'} com a imagem quebrada.` : 'Ela não aparece em nenhum conteúdo.';
        if (!await confirmDialog(`Excluir ${item.name}?`, `${text} Não dá para desfazer.`, 'Excluir imagem')) return;
        attempt(async () => { await api('media-delete', { path: item.path }); await reload(''); toast('Imagem excluída.'); });
    };
}

async function reload(path) {
    ({ items } = await api('media'));
    current = path;
    render();
    renderDetail();
}

async function upload(files) {
    let last = '';
    let sent = 0;
    for (const file of files) {
        const form = new FormData();
        form.append('image', file);
        try {
            last = (await api('upload', form)).path;
            sent++;
        } catch (e) {
            toast(`${file.name}: ${e.message}`, { bad: true });
        }
    }
    if (sent) {
        await attempt(() => reload(last));
        toast(`${plural(sent, 'imagem enviada', 'imagens enviadas')}.`);
    }
}

$('#upload').onchange = async (event) => { await upload([...event.target.files]); event.target.value = ''; };
$('#upload-label').onkeydown = (event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); $('#upload').click(); } };
document.addEventListener('dragover', (event) => event.preventDefault());
document.addEventListener('drop', (event) => { event.preventDefault(); if (event.dataTransfer.files.length) upload([...event.dataTransfer.files]); });
document.addEventListener('click', (event) => {
    const tab = event.target.closest('[data-filter]');
    const thumb = event.target.closest('#grid [data-path]');
    if (tab) { filter = tab.dataset.filter; render(); }
    if (thumb) {
        current = thumb.dataset.path;
        $$('#grid .thumb').forEach((t) => t.setAttribute('aria-pressed', t === thumb));
        renderDetail();
        if (matchMedia('(max-width: 860px)').matches) $('#detail').scrollIntoView({ behavior: 'smooth' });
    }
});
$('#filter').oninput = render;
Palette.commands = [{ title: 'Enviar imagens', run: () => $('#upload').click() }];
render();
