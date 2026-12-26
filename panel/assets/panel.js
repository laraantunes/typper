// panel.js - Funções comuns do painel: chamadas à API, avisos, diálogos, menu e Ctrl+K

const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
const esc = (text) => String(text ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
const plural = (n, one, many) => `${n} ${n === 1 ? one : many}`;
const normalize = (text) => String(text).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
const slugify = (text) => normalize(text).replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const encodePath = (path) => path.split('/').map(encodeURIComponent).join('/');
const siteUrl = (path) => `${PANEL.base}/${path === 'home' ? '' : encodePath(path)}`;
const fileUrl = (path) => `${PANEL.base}/files/${encodePath(path)}`;
const editorUrl = (path) => `editor.php?path=${encodeURIComponent(path)}`;
const STATUS = { published: 'Publicado', draft: 'Rascunho', scheduled: 'Agendado' };
const MOD = /Mac|iP(hone|ad)/.test(navigator.platform || '') ? '⌘' : 'Ctrl';

const ICONS = {
    file: '<path d="M14 3H6v18h12V7Z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>',
    folder: '<path d="M3 6h6l2 2h10v11H3Z"/>',
    tag: '<path d="M3 4h8l10 10-7 7L3 11Z"/><path d="M7.5 8.5h.01"/>',
    go: '<path d="M5 12h14M13 6l6 6-6 6"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    eye: '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
    copy: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15H4V4h11v1"/>',
    double: '<rect x="3" y="3" width="13" height="13" rx="2"/><path d="M20 8v12H8M9.5 6.5v6M6.5 9.5h6"/>',
    trash: '<path d="M4 6h16M9 6V4h6v2M6 6l1 14h10l1-14"/>',
    undo: '<path d="M8 5 4 9l4 4"/><path d="M4 9h10a5 5 0 0 1 0 10h-3"/>',
    edit: '<path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
    x: '<path d="M6 6l12 12M18 6 6 18"/>',
    check: '<path d="m5 12 5 5 9-10"/>',
    search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
};
const icon = (name, size = 18) => `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name]}</svg>`;

/** Chama a API do painel. Com dados é um POST; um erro vira exceção com a mensagem para a tela */
async function api(action, data = null, params = {}) {
    const url = 'api.php?' + new URLSearchParams({ action, ...params });
    const options = {};
    if (data) {
        const isForm = data instanceof FormData;
        options.method = 'POST';
        options.headers = { 'X-CSRF': PANEL.csrf, ...(isForm ? {} : { 'Content-Type': 'application/json' }) };
        options.body = isForm ? data : JSON.stringify(data);
    }
    let result;
    try {
        result = await (await fetch(url, options)).json();
    } catch (e) {
        throw new Error('Sem resposta do servidor. Verifique a conexão e tente outra vez.');
    }
    if (!result.ok) throw new Error(result.error);
    return result;
}

function toast(text, { bad = false, action = '', run = null } = {}) {
    let box = $('#toasts');
    if (!box) {
        box = document.createElement('div');
        box.id = 'toasts';
        box.setAttribute('role', 'status');
        box.popover = 'manual';
        document.body.append(box);
    }
    const item = document.createElement('div');
    item.className = 'toast' + (bad ? ' bad' : '');
    item.innerHTML = `<span>${esc(text)}</span>${action ? `<button type="button">${esc(action)}</button>` : ''}<button type="button" aria-label="Fechar aviso">${icon('x', 16)}</button>`;
    const buttons = $$('button', item);
    buttons.at(-1).onclick = () => item.remove();
    if (action) buttons[0].onclick = () => { item.remove(); run(); };
    box.append(item);
    // Reabre por cima de um diálogo que esteja aberto
    if (box.matches(':popover-open')) box.hidePopover();
    box.showPopover?.();
    setTimeout(() => item.remove(), bad || action ? 10000 : 4500);
}

/** Executa uma ação de botão: bloqueia o botão enquanto roda e mostra o erro, se houver */
async function attempt(run, button = null) {
    if (button) button.disabled = true;
    try {
        return await run();
    } catch (e) {
        toast(e.message, { bad: true });
        return null;
    } finally {
        if (button) button.disabled = false;
    }
}

/**
 * Abre um diálogo com um formulário. "submit" recebe o formulário e fecha o diálogo se não houver erro.
 * Devolve uma promessa com o resultado do submit, ou null se for cancelado
 */
function openDialog({ title, body, ok = 'Confirmar', okClass = 'primary', extra = '', wide = false, plain = false, submit = () => true, ready = null }) {
    return new Promise((resolve) => {
        const dialog = document.createElement('dialog');
        if (wide) dialog.className = 'wide';
        dialog.setAttribute('aria-label', title);
        dialog.innerHTML = `<${plain ? 'div class="plain"' : 'form method="dialog"'}><h2>${esc(title)}</h2>${body}<p class="notice bad" role="alert" hidden></p><div class="buttons">${extra}<button type="button" class="btn" data-cancel>${ok ? 'Cancelar' : 'Fechar'}</button>${ok ? `<button type="submit" class="btn ${okClass}">${esc(ok)}</button>` : ''}</div></${plain ? 'div' : 'form'}>`;
        document.body.append(dialog);
        let result = null;
        const form = dialog.firstElementChild;
        const close = (value = null) => { result = value; dialog.close(); };
        $('[data-cancel]', dialog).onclick = () => close();
        dialog.addEventListener('close', () => { dialog.remove(); resolve(result); });
        form.onsubmit = async (event) => {
            event.preventDefault();
            const button = $('[type="submit"]', form);
            const alert = $('.notice[role="alert"]', form);
            if (!button || button.disabled) return;
            button.disabled = true;
            alert.hidden = true;
            try {
                close(await submit(form) ?? true);
            } catch (e) {
                alert.textContent = e.message;
                alert.hidden = false;
            } finally {
                button.disabled = false;
            }
        };
        dialog.showModal();
        if (ready) ready(dialog, close);
    });
}

const confirmDialog = (title, text, ok, danger = true) => openDialog({ title, body: `<p>${esc(text)}</p>`, ok, okClass: danger ? 'danger' : 'primary' });

/** Pergunta e exclui uma imagem. "note" avisa de um uso que a biblioteca ainda não conhece */
async function deleteMedia(item, note = '') {
    const used = item.usedIn.map((c) => `“${c.title}”`);
    const where = used.length ? `Ela aparece em ${used.slice(0, 3).join(', ')}${used.length > 3 ? ` e mais ${used.length - 3}` : ''}, e vai ficar quebrada ${used.length === 1 ? 'nesse conteúdo' : 'nesses conteúdos'}.` : note ? '' : 'Ela não aparece em nenhum conteúdo.';
    if (!await confirmDialog(`Excluir ${item.name}?`, [where, note, 'Não dá para desfazer.'].filter(Boolean).join(' '), 'Excluir imagem')) return false;
    const done = await attempt(() => api('media-delete', { path: item.path }));
    if (done) toast('Imagem excluída.');
    return !!done;
}

const fileSize = (bytes) => bytes > 1048576 ? `${(bytes / 1048576).toFixed(1).replace('.', ',')} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;

/**
 * Detalhes de uma imagem: nome, descrição, onde aparece, copiar e excluir (página Mídia e editor).
 * changed(path) roda depois de cada mudança, com o endereço novo ou '' se foi excluída.
 * beforeRename() pode impedir a troca do nome; note(item) devolve um aviso para a exclusão
 */
function mediaDetails(box, item, { changed, beforeRename = () => true, note = () => '' }) {
    box.innerHTML = `<img src="${esc(fileUrl(item.path))}" alt="${esc(item.alt)}">
        <p class="muted">${item.width ? `${item.width} × ${item.height} px · ` : ''}${fileSize(item.bytes)} · ${fullDate(item.modified * 1000)}</p>
        <form data-rename><label for="m-name">Nome do arquivo</label><div class="inline"><input class="input mono" id="m-name" required value="${esc(item.name)}"><button class="btn">Renomear</button></div></form>
        <form data-alt><label for="m-alt">Descrição da imagem</label><div class="inline"><input class="input" id="m-alt" value="${esc(item.alt)}"><button class="btn">Salvar</button></div><p class="help">Lida por leitores de tela e buscadores. Usada quando a imagem é inserida em um texto.</p></form>
        <div><h2 class="label">Aparece em</h2>${item.usedIn.length ? `<ul>${item.usedIn.map((c) => `<li><a href="${esc(editorUrl(c.path))}">${esc(c.title)}</a></li>`).join('')}</ul>` : '<p class="muted">Nenhum conteúdo.</p>'}</div>
        <div class="buttons"><button type="button" class="btn" data-copy-url>${icon('copy')}Copiar endereço</button><button type="button" class="btn danger" data-remove>${icon('trash')}Excluir</button></div>`;
    $('[data-rename]', box).onsubmit = (event) => {
        event.preventDefault();
        attempt(async () => {
            if (!await beforeRename(item)) return;
            const { path } = await api('media-rename', { path: item.path, name: $('#m-name', box).value });
            toast('Imagem renomeada. Os textos que a usam foram atualizados.');
            await changed(path);
        }, $('[data-rename] button', box));
    };
    $('[data-alt]', box).onsubmit = (event) => {
        event.preventDefault();
        attempt(async () => {
            await api('media-alt', { path: item.path, alt: $('#m-alt', box).value });
            toast('Descrição salva.');
            await changed(item.path);
        }, $('[data-alt] button', box));
    };
    $('[data-copy-url]', box).onclick = async () => { await copyText(fileUrl(item.path)); toast('Endereço copiado.'); };
    $('[data-remove]', box).onclick = async () => { if (await deleteMedia(item, note(item))) await attempt(() => changed('')); };
}

function when(seconds) {
    const date = new Date(seconds * 1000);
    const minutes = Math.round((Date.now() - date) / 60000);
    if (minutes >= 0 && minutes < 1) return 'agora';
    if (minutes >= 0 && minutes < 60) return `há ${minutes} min`;
    if (minutes >= 0 && minutes < 1440) return `há ${Math.round(minutes / 60)} h`;
    return date.toLocaleDateString('pt-BR', { day: 'numeric', month: 'short', year: date.getFullYear() === new Date().getFullYear() ? undefined : 'numeric' });
}
const fullDate = (date) => new Date(date).toLocaleString('pt-BR', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

async function copyText(text) {
    try {
        await navigator.clipboard.writeText(text);
    } catch (e) { // Sem HTTPS o navegador não libera a área de transferência
        const field = document.createElement('textarea');
        field.value = text;
        ($$('dialog[open]').at(-1) || document.body).append(field);
        field.select();
        document.execCommand('copy');
        field.remove();
    }
}

// ===== Categorias =====

const categoryLabel = (path) => {
    const parts = path.split('/');
    return parts.map((_, i) => PANEL.categories.find((c) => c.path === parts.slice(0, i + 1).join('/'))?.title || parts[i]).join(' › ');
};
const categoryOptions = (selected = '', none = 'Sem categoria', except = '') => `<option value="">${none}</option>` + PANEL.categories
    .filter((c) => !except || (c.path !== except && !c.path.startsWith(except + '/')))
    .map((c) => `<option value="${esc(c.path)}"${c.path === selected ? ' selected' : ''}>${esc(categoryLabel(c.path))}</option>`).join('');

/** Cria ou edita uma categoria. Devolve {path} ou {deleted: true} */
function categoryDialog({ original = '', parent = '', themed = false } = {}) {
    const category = PANEL.categories.find((c) => c.path === original);
    const slug = original.split('/').pop();
    const currentParent = original ? original.split('/').slice(0, -1).join('/') : parent;
    return openDialog({
        title: original ? 'Editar categoria' : 'Nova categoria',
        ok: original ? 'Salvar' : 'Criar categoria',
        extra: original ? '<button type="button" class="btn danger" data-delete>Excluir</button>' : '',
        body: `<div><label for="c-title">Nome</label><input class="input" id="c-title" required value="${esc(category?.title || '')}"></div>
            <div><label for="c-parent">Dentro de</label><select class="input" id="c-parent">${categoryOptions(currentParent, 'Nenhuma (categoria principal)', original)}</select></div>
            <div><label for="c-slug">Endereço</label><input class="input mono" id="c-slug" value="${esc(slug)}"><p class="help" id="c-help"></p></div>
            <div><label for="c-description">Descrição</label><textarea class="input" id="c-description" rows="2">${esc(category?.description || '')}</textarea></div>
            ${themed ? '<p class="notice">O tema do site cita este endereço nos arquivos dele. Se ele mudar, os links continuam funcionando por redirecionamento, mas menus e estilos feitos para esta categoria podem deixar de valer.</p>' : ''}`,
        ready(dialog, close) {
            const [title, parentField, slugField, help] = ['#c-title', '#c-parent', '#c-slug', '#c-help'].map((s) => $(s, dialog));
            let auto = !original;
            const show = () => {
                const path = (parentField.value ? parentField.value + '/' : '') + slugField.value;
                help.textContent = !slugField.value ? '' : original && path !== original ? `De /${original} para /${path}. Os links e as imagens são atualizados e o endereço antigo redireciona.` : `/${path}`;
            };
            title.oninput = () => { if (auto) slugField.value = slugify(title.value); show(); };
            slugField.oninput = () => { auto = false; show(); };
            slugField.onchange = () => { slugField.value = slugify(slugField.value); show(); };
            parentField.onchange = show;
            show();
            title.focus();
            const remove = $('[data-delete]', dialog);
            if (remove) remove.onclick = () => attempt(async () => {
                await api('category-delete', { path: original });
                close({ deleted: true });
            }, remove);
        },
        submit: (form) => api('category', { original, title: $('#c-title', form).value, slug: $('#c-slug', form).value, parent: $('#c-parent', form).value, description: $('#c-description', form).value }),
    });
}

// ===== Menu e tema =====

function renderSideCategories(counts = null) {
    const box = $('#side-categories');
    if (!box) return;
    const current = document.body.dataset.category;
    box.innerHTML = PANEL.categories.length ? '<h2>Categorias</h2>' + PANEL.categories.map((c) =>
        `<a class="nav" href="index.php?cat=${encodeURIComponent(c.path)}" data-cat="${esc(c.path)}" style="padding-left:${10 + 20 * (c.path.split('/').length - 1)}px"${c.path === current ? ' aria-current="page"' : ''}>${icon('folder')}<span class="name">${esc(c.title)}</span>${counts ? `<span class="count">${counts[c.path] || 0}</span>` : ''}</a>`).join('') : '';
}

// Claro ou escuro só no painel: o tema do site não muda. Sem escolha salva, segue o sistema
function setTheme(theme) {
    document.documentElement.dataset.tema = theme;
    document.dispatchEvent(new Event('panel-theme'));
}
function toggleTheme() {
    const theme = document.documentElement.dataset.tema === 'escuro' ? 'claro' : 'escuro';
    localStorage.setItem('typper-tema', theme);
    setTheme(theme);
}
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (event) => {
    if (!localStorage.getItem('typper-tema')) setTheme(event.matches ? 'escuro' : 'claro');
});
window.addEventListener('storage', (event) => { // Trocou em outra aba
    if (event.key === 'typper-tema' && event.newValue) setTheme(event.newValue);
});

document.addEventListener('click', (event) => {
    if (event.target.closest('[data-palette]')) Palette.open();
    else if (event.target.closest('[data-toggle-theme]')) toggleTheme();
    else if (event.target.closest('[data-open-side]')) { document.body.classList.add('side-open'); $('#side a').focus(); }
    else if (event.target.closest('[data-close-side], #side a, #side [data-palette]')) document.body.classList.remove('side-open');
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') document.body.classList.remove('side-open');
});
$$('[data-mod-k]').forEach((el) => { el.textContent = `${MOD} K`; });
renderSideCategories();

// ===== Ctrl+K =====

const Palette = {
    commands: [],   // Desta tela: { title, run, key }
    globals: [
        { title: 'Novo conteúdo', href: 'editor.php', isNew: true },
        { title: 'Ir para Conteúdos', href: 'index.php' },
        { title: 'Ir para Mídia', href: 'media.php' },
        { title: 'Ajustar site e SEO', href: 'site.php' },
        { title: 'Ir para Sistema', href: 'system.php' },
        { title: 'Verificar atualizações', href: 'system.php#update' },
        { title: 'Trocar o tema do site', href: 'site.php#theme' },
        { title: 'Baixar backup', href: 'api.php?action=backup' },
        { title: 'Alterar senha', href: 'system.php#current' },
        { title: 'Limpar cache', run: () => attempt(async () => { await api('cache', {}); toast('Cache limpo.'); }) },
        { title: 'Nova categoria', run: async () => { const r = await categoryDialog(); if (r?.path) location.href = 'index.php?cat=' + encodeURIComponent(r.path); } },
        { title: 'Mudar tema do painel', run: toggleTheme },
        { title: 'Ver o site', href: `${PANEL.base}/`, blank: true },
        { title: 'Sair do painel', href: 'logout.php' },
    ],
    index: 0,
    rows: [],
    found: { docs: [], tags: [], categories: [] },
    request: 0,

    open(query = '') {
        if (!this.dialog) this.build();
        this.input.value = query;
        this.index = 0;
        this.found = { docs: [], tags: [], categories: [] };
        if (!this.dialog.open) this.dialog.showModal();
        this.input.focus();
        this.loading = true;
        this.render();
        this.search();
    },

    toggle() {
        if (this.dialog?.open) this.dialog.close();
        else this.open();
    },

    build() {
        const dialog = this.dialog = document.createElement('dialog');
        dialog.id = 'palette';
        dialog.setAttribute('aria-label', 'Pesquisar');
        dialog.innerHTML = `<div class="pal-box">
            <div class="pal-in">${icon('search', 20)}<input type="text" role="combobox" aria-expanded="true" aria-controls="pal-list" aria-label="Pesquisar" placeholder="Pesquisar conteúdos, categorias, tags ou comandos…" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="go"><button type="button" class="pal-x" title="Fechar (Esc)" aria-label="Fechar busca">${icon('x', 16)}</button></div>
            <div class="pal-list" id="pal-list" role="listbox" aria-label="Resultados"></div>
            <div class="pal-hint"><span><kbd>↑</kbd><kbd>↓</kbd> navegar</span><span><kbd>Enter</kbd> abrir</span><span><kbd>Tab</kbd> ações</span><span><kbd>Esc</kbd> fechar</span><span><kbd>&gt;</kbd> comandos</span><span><kbd>/</kbd> categorias</span><span><kbd>#</kbd> tags</span></div>
        </div>`;
        document.body.append(dialog);
        this.input = $('input', dialog);
        this.list = $('.pal-list', dialog);
        $('.pal-x', dialog).onclick = () => dialog.close();
        dialog.onmousedown = (event) => { if (event.target === dialog) { event.preventDefault(); dialog.close(); } };
        this.input.oninput = () => {
            this.index = 0;
            this.enter = false;
            this.loading = true;
            this.render();
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.search(), 130);
        };
        dialog.onkeydown = (event) => this.key(event);
        this.list.onmousemove = (event) => {
            const item = event.target.closest('.pal-item');
            if (item && +item.dataset.i !== this.index) this.select(+item.dataset.i, false);
        };
        this.list.onclick = (event) => {
            const copy = event.target.closest('[data-copy]');
            if (copy) {
                copyText(location.origin + siteUrl(copy.dataset.copy));
                copy.innerHTML = icon('check', 16);
                return;
            }
            const main = event.target.closest('.pal-main');
            if (!main) return;
            const row = this.rows[+main.parentElement.dataset.i];
            if (row.run) {
                dialog.close();
                row.run();
            } else if (!event.ctrlKey && !event.metaKey) {
                dialog.close();
            }
        };
    },

    parse() {
        const value = this.input.value;
        const mode = value && '>/#'.includes(value[0]) ? value[0] : '';
        return { mode, term: (mode ? value.slice(1) : value).trim() };
    },

    async search() {
        const { mode, term } = this.parse();
        const request = ++this.request;
        if (mode !== '>') {
            try {
                const found = await api('search', null, { q: term });
                if (request !== this.request) return; // Já digitou outra coisa
                this.found = found;
            } catch (e) {
                if (request === this.request) toast(e.message, { bad: true });
            }
        }
        this.loading = false;
        this.render();
        if (this.enter) $(`#pal-${this.index} .pal-main`, this.list)?.click();
        this.enter = false;
    },

    render() {
        const { mode, term } = this.parse();
        const needle = normalize(term);
        const has = (text) => normalize(text).includes(needle);
        const doc = (d) => ({ icon: 'file', title: d.title, sub: d.excerpt ? `No texto: ${d.excerpt}` : `/${d.path}`, href: editorUrl(d.path), status: d.status, path: d.path });
        const groups = [];
        if (!mode && !term) {
            const docs = Recent.list().map((path) => this.found.docs.find((d) => d.path === path)).filter(Boolean);
            groups.push(docs.length ? ['Abertos recentemente', docs.slice(0, 5).map(doc)] : ['Alterados recentemente', this.found.docs.slice(0, 5).map(doc)]);
        }
        if (!mode && term) groups.push(['Conteúdos', this.found.docs.slice(0, 8).map(doc)]);
        if (mode === '/' || (!mode && term)) {
            groups.push(['Categorias', PANEL.categories.filter((c) => has(categoryLabel(c.path)) || has(c.path)).map((c) => {
                const count = this.found.categories.find((x) => x.path === c.path)?.count;
                return { icon: 'folder', title: categoryLabel(c.path), sub: `/${c.path}` + (count === undefined ? '' : ` · ${plural(count, 'conteúdo', 'conteúdos')}`), href: `index.php?cat=${encodeURIComponent(c.path)}` };
            })]);
        }
        if (mode === '#' || (!mode && term)) groups.push(['Tags', this.found.tags.map((t) => ({ icon: 'tag', title: t.name, sub: plural(t.count, 'conteúdo', 'conteúdos'), href: `index.php?tag=${encodeURIComponent(t.name)}` }))]);
        if (!mode || mode === '>') {
            const here = this.commands.map((c) => ({ icon: 'go', title: c.title, sub: 'Nesta tela', run: c.run, key: c.key ? `${MOD} ${c.key}` : '' }));
            const names = here.map((c) => c.title);
            const all = here.concat(this.globals.filter((c) => !names.includes(c.title)).map((c) => ({ icon: c.isNew ? 'plus' : 'go', ...c }))).filter((c) => has(c.title));
            groups.push(['Comandos', all]);
        }
        if (!mode && term) groups.push(['Criar', [{ icon: 'plus', title: `Criar conteúdo “${term}”`, href: `editor.php?title=${encodeURIComponent(term)}` }]]);

        this.rows = groups.flatMap((g) => g[1]);
        this.index = Math.max(0, Math.min(this.index, this.rows.length - 1));
        let i = 0;
        this.list.innerHTML = groups.filter((g) => g[1].length).map(([name, rows]) => `<div role="group" aria-label="${name}"><div class="pal-group">${name}</div>${rows.map((r) => {
            const inner = `<span class="pal-icon">${icon(r.icon, 16)}</span><span class="pal-text"><span class="pal-title">${esc(r.title)}</span>${r.sub ? `<span class="pal-sub">${esc(r.sub)}</span>` : ''}</span>${r.status && r.status !== 'published' ? `<span class="st" data-s="${r.status}">${STATUS[r.status]}</span>` : ''}${r.key ? `<kbd>${esc(r.key)}</kbd>` : ''}`;
            const main = r.run ? `<button type="button" class="pal-main" tabindex="-1">${inner}</button>` : `<a class="pal-main" tabindex="-1" href="${esc(r.href)}"${r.blank ? ' target="_blank" rel="noopener"' : ''}>${inner}</a>`;
            const acts = r.path ? `<span class="pal-acts"><a class="pal-act" href="${esc(siteUrl(r.path))}" target="_blank" rel="noopener" title="Ver no site" aria-label="Ver no site: ${esc(r.title)}">${icon('eye', 16)}</a><button type="button" class="pal-act" data-copy="${esc(r.path)}" title="Copiar endereço" aria-label="Copiar endereço: ${esc(r.title)}">${icon('copy', 16)}</button></span>` : '';
            return `<div class="pal-item" role="option" id="pal-${i}" data-i="${i++}" aria-selected="false">${main}${acts}</div>`;
        }).join('')}</div>`).join('') || `<p class="empty">${this.loading ? 'Buscando…' : `Nada encontrado para “${esc(term)}”.`}</p>`;
        this.select(this.index, true);
    },

    select(index, scroll) {
        this.index = index;
        $$('.pal-item', this.list).forEach((item) => item.setAttribute('aria-selected', +item.dataset.i === index));
        this.input.setAttribute('aria-activedescendant', this.rows.length ? `pal-${index}` : '');
        if (scroll) $(`#pal-${index}`, this.list)?.scrollIntoView({ block: 'nearest' });
    },

    key(event) {
        const act = event.target.closest('.pal-act');
        const row = $(`#pal-${this.index}`, this.list);
        if (event.key === 'Escape') {
            event.preventDefault();
            act ? this.input.focus() : this.dialog.close();
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            this.input.focus();
            if (this.rows.length) this.select((this.index + (event.key === 'ArrowDown' ? 1 : this.rows.length - 1)) % this.rows.length, true);
        } else if (act && (event.key === 'ArrowLeft' || event.key === 'ArrowRight')) {
            event.preventDefault();
            const acts = $$('.pal-act', row);
            acts[(acts.indexOf(act) + 1) % acts.length].focus();
        } else if (event.key === 'Enter' && event.target === this.input && !event.isComposing) {
            event.preventDefault();
            if (this.loading && this.parse().mode !== '>') this.enter = true; // Abre assim que a busca responder
            else if (row) $('.pal-main', row).click();
        } else if (event.key === 'Tab') {
            event.preventDefault();
            (act ? this.input : (row && $('.pal-act', row)) || this.input).focus();
        }
    },
};

/** Conteúdos abertos neste navegador, para a busca vazia */
const Recent = {
    list() {
        try { return JSON.parse(localStorage.getItem('typper-recentes')) || []; } catch (e) { return []; }
    },
    add(path) {
        localStorage.setItem('typper-recentes', JSON.stringify([path, ...this.list().filter((p) => p !== path)].slice(0, 15)));
    },
};

/** Atalhos: vale também para o que está dentro do editor e da prévia */
function shortcuts(event) {
    if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey) return;
    const key = event.key.toLowerCase();
    if (key === 'k') {
        event.preventDefault();
        event.stopPropagation();
        if (!$('dialog[open]:not(#palette)')) Palette.toggle();
        return;
    }
    const command = Palette.commands.find((c) => c.key && c.key.toLowerCase() === key);
    if (command) {
        event.preventDefault();
        event.stopPropagation();
        if (!$('dialog[open]')) command.run();
    }
}
window.addEventListener('keydown', shortcuts, true);
