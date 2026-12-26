// editor.js - Tela do editor

const content = PAGE.content;
const state = { path: content.path, version: content.version, status: content.saved_status, tags: [...content.tags], pending: PAGE.pending, saving: false };
const titleField = $('#title');
const slugField = $('#slug');
const dark = () => document.documentElement.dataset.tema === 'escuro';
let slugAuto = !content.slug || (content.saved_status === 'draft' && slugify(content.title) === content.slug);
let mode = localStorage.getItem('typper-modo') === 'markdown' ? 'markdown' : 'wysiwyg';
let showing = mode;

// ===== Editor =====

const { Editor } = toastui;
const editor = new Editor({
    el: $('#editor'),
    height: '100%',
    initialEditType: mode,
    previewStyle: innerWidth > 1300 ? 'vertical' : 'tab',
    hideModeSwitch: true,
    initialValue: content.body,
    theme: dark() ? 'dark' : 'light',
    language: 'pt-BR',
    usageStatistics: false,
    autofocus: false,
    plugins: [[Editor.plugin.codeSyntaxHighlight, { highlighter: Prism }], Editor.plugin.colorSyntax, videoPlugin, embedPlugin],
    hooks: {
        addImageBlobHook: async (blob, callback) => {
            const image = await uploadImage(blob);
            if (image) callback(image.url, image.alt);
        },
    },
});
const embedButton = document.createElement('button');
embedButton.type = 'button';
embedButton.className = 'toastui-editor-toolbar-icons typper-embed-btn';
embedButton.setAttribute('aria-label', 'Incorporar Conteúdo');
embedButton.innerHTML = '<svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19.439 7.85c-.049.322.059.648.289.878l1.568 1.568c.47.47.706 1.087.706 1.704s-.235 1.233-.706 1.704l-1.611 1.611a.98.98 0 0 1-.837.276c-.47-.07-.802-.48-.968-.925a2.501 2.501 0 1 0-3.214 3.214c.446.166.855.497.925.968a.979.979 0 0 1-.276.837l-1.61 1.61a2.404 2.404 0 0 1-1.705.707 2.402 2.402 0 0 1-1.704-.706l-1.568-1.568a1.026 1.026 0 0 0-.877-.29c-.493.074-.84.504-1.02.968a2.5 2.5 0 1 1-3.237-3.237c.464-.18.894-.527.967-1.02a1.026 1.026 0 0 0-.289-.877l-1.568-1.568A2.402 2.402 0 0 1 1.998 12c0-.617.236-1.234.706-1.704L4.23 8.77c.24-.24.581-.353.917-.303.515.077.877.528 1.073 1.01a2.5 2.5 0 1 0 3.259-3.259c-.482-.196-.933-.558-1.01-1.073-.05-.336.062-.676.303-.917l1.525-1.525A2.402 2.402 0 0 1 12 1.998c.617 0 1.234.236 1.704.706l1.568 1.568c.23.23.556.338.877.29.493-.074.84-.504 1.02-.968a2.5 2.5 0 1 1 3.237 3.237c-.464.18-.894.527-.967 1.02Z"/></svg>';
embedButton.onclick = () => openEmbed();
editor.insertToolbarItem({ groupIndex: 3, itemIndex: 3 }, { name: 'embed', tooltip: 'Incorporar Conteúdo', el: embedButton });
new MutationObserver(hydrateEmbedPreviews).observe($('#editor'), { childList: true, subtree: true });
hydrateEmbedPreviews();

// O modo visual reescreve o Markdown ao abrir (espaços, marcadores). Sem edição, o texto original é o que vale
let original = content.body;
let baseline = editor.getMarkdown();
const body = () => { const text = editor.getMarkdown(); return text === baseline ? original : text; };

function openEmbed() {
    openDialog({
        title: 'Incorporar Conteúdo',
        ok: 'Incorporar',
        body: '<p class="muted">Cole o código fornecido pelo serviço (iframe, script ou HTML) ou um link do YouTube ou de qualquer página.</p><div><label for="embed-code">Código ou link</label><textarea class="input" id="embed-code" rows="7" required spellcheck="false"></textarea></div>',
        submit: (form) => normalizeEmbedInput($('#embed-code', form).value),
    }).then((html) => {
        editor.focus();
        if (html) insertEmbedBlock(html);
    });
}

// ===== Dados do formulário =====

const status = () => $('input[name="status"]:checked').value;
const setStatus = (value) => { $(`input[name="status"][value="${value}"]`).checked = true; };
const localDate = (iso) => { const d = new Date(iso); return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16); };
const isoDate = () => $('#publish-at').value ? new Date($('#publish-at').value).toISOString() : '';
const slugValue = () => slugField.value.trim() || slugify(titleField.value);
const fullPath = () => ($('#category').value ? $('#category').value + '/' : '') + slugValue();

function collect() {
    return { title: titleField.value.trim(), slug: slugValue(), category: $('#category').value, type: $('#type').value, tags: state.tags, status: status(), publishAt: status() === 'scheduled' ? isoDate() : '', description: $('#description').value.trim(), body: body() };
}
const snapshot = () => JSON.stringify(collect());
let savedSnapshot = '';
const dirty = () => snapshot() !== savedSnapshot;

function fillCategories(value) {
    const known = !value || PANEL.categories.some((c) => c.path === value);
    $('#category').innerHTML = categoryOptions(value) + (known ? '' : `<option value="${esc(value)}" selected>${esc(value)}</option>`) + '<option value="+">Nova categoria…</option>';
}

function render() {
    const current = status();
    const wasDraft = !state.path || state.status === 'draft';
    $('#path').textContent = slugValue() ? `contents/${fullPath()}.md` : 'Novo conteúdo';
    $('#schedule').hidden = current !== 'scheduled';
    $('#publish').textContent = current === 'scheduled' ? (state.status === 'scheduled' ? 'Atualizar' : 'Agendar') : wasDraft ? 'Publicar' : current === 'draft' ? 'Voltar a rascunho' : state.status === 'scheduled' ? 'Publicar agora' : 'Atualizar';
    $('#save').hidden = !(wasDraft && current === 'draft');
    $('#pending').hidden = !state.pending;
    const moves = state.path && fullPath() !== state.path;
    $('#slug-help').innerHTML = !slugValue() ? '' : moves && state.status === 'published'
        ? `O endereço muda de <code>/${esc(state.path)}</code> para <code>/${esc(fullPath())}</code>. Os links são atualizados e o antigo redireciona.${PAGE.themed ? ' <strong>O tema do site cita este endereço nos arquivos dele: confira o menu depois.</strong>' : ''}`
        : `<code>/${esc(fullPath())}</code>`;
    $('#tags').innerHTML = state.tags.map((t) => `<button type="button" class="btn" data-remove-tag="${esc(t)}" aria-label="Remover tag ${esc(t)}">${esc(t)} ${icon('x', 14)}</button>`).join('');
    renderSeo();
}

function renderSeo() {
    const site = PAGE.site;
    const description = $('#description').value.trim();
    const words = body().replace(/\$\$\w*[\s\S]*?\$\$/g, ' ').replace(/!?\[([^\]]*)\]\([^)]*\)/g, '$1').replace(/<[^>]+>|[#*_`>|]/g, ' ').split(/\s+/).filter(Boolean);
    $('#description-help').textContent = description ? `${description.length} caracteres. Buscadores costumam mostrar até 160.` : site.auto ? `Em branco, usa as primeiras ${site.words} palavras do texto.` : 'Em branco, usa a descrição do site.';
    $('#serp-url').textContent = `${location.host}${PANEL.base}/${fullPath()}`;
    $('#serp-title').textContent = (titleField.value || 'Título') + (site.append ? ` ${site.separator} ${site.title}` : '');
    $('#serp-text').textContent = description || (site.auto ? words.slice(0, site.words).join(' ') : '');
}

// ===== Salvar =====

let timer = 0;
let queue = Promise.resolve();
const say = (text) => { $('#status').textContent = text; };

function changed() {
    render();
    clearTimeout(timer);
    if (!dirty()) return;
    say('Alterações não salvas');
    timer = setTimeout(() => save(true), 2500);
}

/** Uma gravação por vez: a seguinte precisa da versão que a anterior devolveu */
function save(auto) {
    clearTimeout(timer);
    return (queue = queue.then(() => write(auto)));
}

async function write(auto) {
    const data = collect();
    if (auto) {
        if (!data.title || !dirty()) return false;
        if (data.status === 'scheduled' && !(new Date(data.publishAt) > new Date())) data.status = 'draft';
    } else if (!data.title) {
        toast('Dê um título ao conteúdo.', { bad: true });
        titleField.focus();
        return false;
    }
    const sent = snapshot();
    const sentSlug = slugField.value;
    say('Salvando…');
    try {
        const result = await api('save', { data, original: state.path, version: state.version, auto });
        const isNew = !state.path;
        const willReload = result.moved && !auto; // As imagens mudaram de pasta: o texto aberto tem os endereços antigos
        Object.assign(state, { path: result.path, version: result.version, pending: result.pending });
        if (!auto) state.status = result.content.status;
        else if (isNew) state.status = 'draft';
        savedSnapshot = sent;
        if (!result.pending && slugField.value === sentSlug) {
            const unchanged = snapshot() === sent;
            slugField.value = result.path.split('/').pop();
            if (unchanged) savedSnapshot = snapshot();
        }
        Recent.add(state.path);
        if (willReload && !dirty()) {
            location.replace(editorUrl(state.path) + '&saved=1');
            return true;
        }
        history.replaceState({}, '', editorUrl(state.path));
        const time = new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
        say(result.pending ? `Guardado às ${time}, ainda não está no site` : auto || state.status === 'draft' ? `Rascunho salvo às ${time}` : `Salvo às ${time}`);
        render();
        if (dirty()) changed();
        return true;
    } catch (e) {
        say('Não foi salvo');
        if (auto) $('#status').textContent = `Não foi salvo: ${e.message}`;
        else toast(e.message, { bad: true });
        return false;
    }
}

async function publish() {
    const before = status();
    if ($('#publish').textContent === 'Publicar') setStatus('published');
    if (status() === 'scheduled' && !$('#publish-at').value) {
        openSide('publish');
        $('#publish-at').focus();
        toast('Escolha quando publicar.', { bad: true });
        return;
    }
    $('#publish').disabled = true;
    const done = await save(false);
    $('#publish').disabled = false;
    if (!done) {
        setStatus(before);
        render();
        return;
    }
    toast({ published: 'No ar.', scheduled: `Agendado para ${fullDate(isoDate() || Date.now())}.`, draft: 'Voltou a rascunho.' }[state.status], state.status === 'published' ? { action: 'Ver no site', run: () => window.open(siteUrl(state.path), '_blank', 'noopener') } : {});
}

/** Ctrl+S: guarda o rascunho, ou atualiza o que já está no ar */
const saveNow = () => state.path && state.status !== 'draft' || status() !== 'draft' ? publish() : save(false);

// ===== Imagens =====

async function uploadImage(file) {
    return attempt(async () => {
        if (!state.path && titleField.value.trim()) await save(true); // A imagem fica na pasta do conteúdo
        const form = new FormData();
        form.append('image', file);
        form.append('folder', state.path);
        const result = await api('upload', form);
        media = null;
        if (!$('[data-panel="media"]').hidden) loadMedia();
        return { url: result.url, alt: '' };
    });
}

let media = null;
const insertImage = (item) => {
    setMode(mode);
    editor.exec('addImage', { imageUrl: fileUrl(item.path), altText: item.alt || '' });
};
const thumb = (item) => `<div class="media-box"><button type="button" class="thumb" data-image="${esc(item.path)}" title="Inserir ${esc(item.name)}"><img src="${esc(fileUrl(item.path))}" alt="" loading="lazy"><span>${esc(item.name)}<small>${item.alt ? esc(item.alt) : 'Sem descrição'}</small></span></button><div class="media-acts"><button type="button" class="ib" data-image-details="${esc(item.path)}" title="Detalhes e descrição" aria-label="Detalhes de ${esc(item.name)}">${icon('edit', 16)}</button><button type="button" class="ib remove" data-delete-image="${esc(item.path)}" title="Excluir imagem" aria-label="Excluir ${esc(item.name)}">${icon('trash', 16)}</button></div></div>`;
const imageInText = (item) => body().includes(`/files/${item.path}`) || body().includes(fileUrl(item.path));
const imageNote = (item) => imageInText(item) ? 'Ela está neste texto: remova-a daqui também.' : '';
const elsewhere = (item) => ({ ...item, usedIn: item.usedIn.filter((c) => c.path !== state.path) });

async function refreshMedia() {
    media = null;
    await loadMedia();
}

async function removeImage(path) {
    const item = media.find((i) => i.path === path);
    if (!await deleteMedia(elsewhere(item), imageNote(item))) return false;
    await refreshMedia();
    return true;
}

/** Nome, descrição e uso de uma imagem, sem sair do texto */
async function imageDetails(path) {
    const show = (dialog, close, item) => mediaDetails($('.media-info', dialog), item, {
        note: imageNote,
        // Renomear troca o endereço dentro dos textos gravados: o que está aberto precisa ser guardado antes
        async beforeRename() {
            if (!imageInText(item)) return true;
            if (dirty() || !state.path) await save(true);
            if (dirty() || !state.path) throw new Error('Salve o texto antes de renomear uma imagem que está nele.');
            return true;
        },
        async changed(next) {
            if (next && next !== item.path && (imageInText(item) || item.usedIn.some((c) => c.path === state.path))) {
                clearTimeout(timer);
                location.reload(); // Abre o texto já com o endereço novo
                return;
            }
            await refreshMedia();
            const updated = next && media?.find((i) => i.path === next);
            if (updated) show(dialog, close, updated);
            else close();
        },
    });
    await openDialog({
        title: 'Detalhes da imagem', ok: '', plain: true, body: '<div class="media-info"></div>',
        ready: (dialog, close) => show(dialog, close, media.find((i) => i.path === path)),
    });
}
async function loadMedia() {
    media = media || (await attempt(() => api('media')))?.items || null;
    const own = (media || []).filter((item) => (state.path && item.folder === state.path) || item.usedIn.some((c) => c.path === state.path) || imageInText(item));
    $('#media').innerHTML = own.length ? own.map(thumb).join('') : '<p class="muted" style="grid-column:1/-1">Nenhuma imagem neste conteúdo ainda.</p>';
}
async function openLibrary() {
    await loadMedia();
    if (!media) return;
    const item = await openDialog({
        title: 'Biblioteca de mídia', wide: true, ok: '',
        body: `<input type="search" class="input" id="lib-filter" placeholder="Nome do arquivo" aria-label="Filtrar por nome"><div class="media-grid lib-grid" id="lib-grid"></div>`,
        ready(dialog, close) {
            const show = () => { const term = normalize($('#lib-filter', dialog).value); $('#lib-grid', dialog).innerHTML = media.filter((i) => normalize(i.path).includes(term)).map(thumb).join('') || '<p class="empty">Nenhuma imagem.</p>'; };
            $('#lib-filter', dialog).oninput = show;
            $('#lib-grid', dialog).onclick = async (event) => {
                const el = event.target.closest('[data-image], [data-image-details], [data-delete-image]');
                if (el?.dataset.image) close(media.find((i) => i.path === el.dataset.image));
                else if (el?.dataset.imageDetails) { await imageDetails(el.dataset.imageDetails); if (media) show(); }
                else if (el && await removeImage(el.dataset.deleteImage) && media) show();
            };
            show();
        },
    });
    if (item) insertImage(item);
}

// ===== Histórico =====

async function loadHistory() {
    const box = $('#history');
    if (!state.path) { box.innerHTML = '<p class="muted">As versões aparecem aqui depois do primeiro salvamento.</p>'; return; }
    const result = await attempt(() => api('versions', null, { path: state.path }));
    if (!result) return;
    box.innerHTML = result.versions.map((v) => `<div class="row"><div><strong>${fullDate(v.date * 1000)}</strong><p class="muted">${esc(v.title)} · ${plural(v.words, 'palavra', 'palavras')}</p></div><button type="button" class="btn" data-version="${esc(v.id)}">Restaurar</button></div>`).join('') || '<p class="muted">Ainda não há versões anteriores.</p>';
}
async function restoreVersion(id) {
    const version = await attempt(() => api('version', null, { path: state.path, id }));
    if (!version) return;
    const before = { title: titleField.value, body: editor.getMarkdown() };
    const put = (v) => { titleField.value = v.title; editor.setMarkdown(v.body, false); changed(); };
    put(version);
    toast('Versão restaurada no editor.', { action: 'Desfazer', run: () => put(before) });
}

// ===== Modos e painel lateral =====

const MODES = [['wysiwyg', 'Visual'], ['markdown', 'Markdown'], ['preview', 'Prévia']];
async function setMode(next) {
    if (next === 'preview') {
        if (!state.path || dirty()) await save(true);
        if (!state.path) { toast('Dê um título para ver a prévia.', { bad: true }); titleField.focus(); return; }
        $('#preview').src = `${siteUrl(state.path)}?preview=${Date.now()}`;
    } else if (next !== mode) {
        const clean = editor.getMarkdown() === baseline;
        editor.changeMode(next, true);
        if (clean) baseline = editor.getMarkdown();
        mode = next;
        localStorage.setItem('typper-modo', mode);
    }
    showing = next;
    $('#editor').hidden = showing === 'preview';
    $('#preview').hidden = showing !== 'preview';
    $('#modes').innerHTML = MODES.map(([key, name]) => `<button type="button" class="tab" data-mode="${key}" aria-pressed="${key === showing}">${name}</button>`).join('');
}
$('#preview').onload = () => {
    try { $('#preview').contentWindow.addEventListener('keydown', shortcuts, true); } catch (e) { /* o tema navegou para outro site */ }
};

const SIDE = [['publish', 'Publicação'], ['seo', 'SEO'], ['media', 'Mídia'], ['history', 'Histórico']];
function openSide(tab = 'publish') {
    $('#details').hidden = false;
    $('#toggle-side').setAttribute('aria-expanded', 'true');
    $('#side-tabs').innerHTML = SIDE.map(([key, name]) => `<button type="button" class="tab" data-side="${key}" aria-pressed="${key === tab}">${name}</button>`).join('');
    $$('[data-panel]').forEach((el) => { el.hidden = el.dataset.panel !== tab; });
    if (tab === 'media') loadMedia();
    if (tab === 'history') loadHistory();
}
function closeSide() {
    $('#details').hidden = true;
    $('#toggle-side').setAttribute('aria-expanded', 'false');
}

// ===== Eventos =====

document.addEventListener('click', (event) => {
    const el = event.target.closest('[data-mode], [data-side], [data-remove-tag], [data-version], #media [data-image], #media [data-image-details], #media [data-delete-image]');
    if (!el) return;
    if (el.dataset.mode) setMode(el.dataset.mode);
    else if (el.dataset.side) openSide(el.dataset.side);
    else if (el.dataset.removeTag !== undefined) { state.tags = state.tags.filter((t) => t !== el.dataset.removeTag); changed(); }
    else if (el.dataset.version) restoreVersion(el.dataset.version);
    else if (el.dataset.imageDetails) imageDetails(el.dataset.imageDetails);
    else if (el.dataset.deleteImage) removeImage(el.dataset.deleteImage);
    else if (el.dataset.image) insertImage(media.find((i) => i.path === el.dataset.image));
});
titleField.oninput = () => { if (slugAuto) slugField.value = slugify(titleField.value); changed(); };
titleField.onkeydown = (event) => { if (event.key === 'Enter') { event.preventDefault(); editor.focus(); } };
slugField.oninput = () => { slugAuto = false; changed(); };
slugField.onchange = () => { slugField.value = slugify(slugField.value); changed(); };
$('#slug-refresh').onclick = () => { slugField.value = slugify(titleField.value); changed(); };
$('#description').oninput = changed;
$('#type').onchange = changed;
$('#publish-at').onchange = changed;
$$('input[name="status"]').forEach((el) => { el.onchange = changed; });
let lastCategory = content.category;
$('#category').onchange = async (event) => {
    if (event.target.value === '+') {
        fillCategories(lastCategory);
        const result = await categoryDialog();
        if (!result?.path) return;
        const { categories } = await api('categories');
        PANEL.categories = categories;
        fillCategories(result.path);
    }
    lastCategory = event.target.value;
    changed();
};
$('#tag-form').onsubmit = (event) => {
    event.preventDefault();
    $('#tag').value.split(',').map((t) => t.trim()).filter((t) => t && !state.tags.includes(t)).forEach((t) => state.tags.push(t));
    $('#tag').value = '';
    changed();
};
$('#upload').onchange = async (event) => {
    const files = [...event.target.files];
    event.target.value = '';
    for (const file of files) await uploadImage(file);
    if (files.length) await loadMedia();
};
$('#library').onclick = openLibrary;
$('#save').onclick = () => save(false);
$('#publish').onclick = publish;
$('#toggle-side').onclick = () => $('#details').hidden ? openSide() : closeSide();
$('#close-side').onclick = closeSide;
$('#discard').onclick = async () => {
    if (!await confirmDialog('Descartar alterações?', 'O editor volta ao texto que está no site.', 'Descartar')) return;
    clearTimeout(timer);
    await queue;
    if (await attempt(() => api('discard', { path: state.path }))) {
        savedSnapshot = snapshot();
        location.reload();
    }
};
document.addEventListener('panel-theme', () => $('.toastui-editor-defaultUI').classList.toggle('toastui-editor-dark', dark()));
window.addEventListener('beforeunload', (event) => { if (dirty()) event.preventDefault(); });

Palette.commands = [
    { title: 'Salvar', run: saveNow, key: 'S' },
    { title: 'Publicar ou atualizar', run: publish },
    { title: 'Ver prévia no tema do site', run: () => setMode('preview') },
    { title: 'Escrever em Markdown', run: () => setMode('markdown') },
    { title: 'Escrever no modo visual', run: () => setMode('wysiwyg') },
    { title: 'Inserir imagem da biblioteca', run: openLibrary },
    { title: 'Incorporar Conteúdo', run: openEmbed },
    { title: 'Ver histórico', run: () => openSide('history') },
];

setStatus(content.status);
if (content.publishAt) $('#publish-at').value = localDate(content.publishAt);
if (slugAuto && content.title && !content.slug) slugField.value = slugify(content.title);
fillCategories(content.category);
$('#all-tags').innerHTML = PAGE.tags.map((t) => `<option value="${esc(t)}">`).join('');
setMode(mode);
innerWidth > 1000 ? openSide() : closeSide();
savedSnapshot = snapshot();
editor.on('change', changed);
render();
if (state.path) Recent.add(state.path);
if (PAGE.saved) { say('Salvo'); history.replaceState({}, '', editorUrl(state.path)); }
if (!content.title) titleField.focus();
