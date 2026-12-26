// media.js - Biblioteca de mídia

let items = PAGE.items;
let filter = new URLSearchParams(location.search).get('filtro') || '';
let current = '';
const FILTERS = [['', 'Todas', () => true], ['sem-uso', 'Sem uso', (i) => !i.usedIn.length], ['sem-descricao', 'Sem descrição', (i) => !i.alt]];

function render() {
    const term = normalize($('#filter').value.trim());
    const rows = items.filter(FILTERS.find((f) => f[0] === filter)?.[2] || (() => true)).filter((i) => normalize(i.path).includes(term));
    $('#tabs').innerHTML = FILTERS.map(([key, name, test]) => `<button type="button" class="tab" data-filter="${key}" aria-pressed="${key === filter}">${name} ${items.filter(test).length}</button>`).join('');
    $('#grid').innerHTML = rows.map((i) => `<button type="button" class="thumb" data-path="${esc(i.path)}" aria-pressed="${i.path === current}"><img src="${esc(fileUrl(i.path))}" alt="" loading="lazy"><span>${esc(i.name)}<small>${fileSize(i.bytes)}${i.usedIn.length ? '' : ' · sem uso'}</small></span></button>`).join('')
        || `<p class="empty">${items.length ? 'Nenhuma imagem com esse filtro.' : 'Nenhuma imagem ainda. Envie por aqui ou arraste para dentro de um texto.'}</p>`;
}

function renderDetail() {
    const item = items.find((i) => i.path === current);
    $('#detail').hidden = !item;
    if (item) mediaDetails($('#detail'), item, { changed: reload });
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
