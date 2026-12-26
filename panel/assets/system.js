// system.js - Sistema

async function checkUpdate() {
    const button = $('#check-update');
    const text = $('#version-text');
    const release = await attempt(() => api('latest'), button);
    if (!release) return;
    text.hidden = false;
    if (!release.newer) {
        text.textContent = 'Você já usa a versão mais recente.';
        return;
    }
    text.textContent = `A versão ${release.tag} está disponível.`;
    const done = await openDialog({
        title: `Atualizar para ${release.tag}`,
        ok: 'Atualizar agora',
        body: `<div class="notes">${release.notes}</div><label class="check"><input type="checkbox" id="u-backup" checked><span><strong>Guardar um backup antes</strong><small>Fica em panel/data/backups</small></span></label><p class="muted">Seus conteúdos, imagens, temas e configurações não são alterados.</p>`,
        submit: (form) => api('update', { backup: $('#u-backup', form).checked ? '1' : '' }),
    });
    if (done) location.reload();
}

function renderMaintenance() {
    const on = $('#maintenance').dataset.on === '1';
    $('#maintenance').textContent = on ? 'Reabrir o site' : 'Ativar';
    $('#maintenance-text').innerHTML = on ? '<span class="st" data-s="draft">Ativo</span> Só quem entrou no painel vê o site' : 'Os visitantes veem um aviso; você continua vendo o site';
}
$('#maintenance').onclick = () => attempt(async () => {
    const on = $('#maintenance').dataset.on !== '1';
    await api('maintenance', { on: on ? '1' : '' });
    $('#maintenance').dataset.on = on ? '1' : '0';
    renderMaintenance();
    toast(on ? 'Modo manutenção ativado.' : 'O site está no ar de novo.');
}, $('#maintenance'));

const clearCache = () => attempt(async () => { await api('cache', {}); $('#cache-text').textContent = 'Limpo agora'; toast('Cache limpo.'); }, $('#clear-cache'));
$('#clear-cache').onclick = clearCache;
$('#check-update').onclick = checkUpdate;

$('#restore').onclick = () => $('#restore-file').click();
$('#restore-file').onchange = async (event) => {
    const file = event.target.files[0];
    event.target.value = '';
    if (!file) return;
    const send = (action) => { const form = new FormData(); form.append('backup', file); return api(action, form); };
    const counts = await attempt(() => send('backup-inspect'), $('#restore'));
    if (!counts) return;
    const done = await openDialog({
        title: 'Restaurar este backup?',
        ok: 'Restaurar',
        body: `<p><strong>${esc(file.name)}</strong></p><p>${plural(counts.contents, 'conteúdo', 'conteúdos')}, ${plural(counts.files, 'imagem', 'imagens')} e ${plural(counts.config, 'arquivo', 'arquivos')} de configuração.</p><p class="muted">O que tiver o mesmo nome é substituído; o resto do site fica como está. Temas do backup não são restaurados. Uma cópia do site atual é guardada antes.</p>`,
        submit: () => send('backup-restore'),
    });
    if (done) toast('Backup restaurado.');
};

async function renderChecks() {
    const box = $('#checks');
    try {
        const result = await api('checks');
        const row = (ok, title, text) => `<div class="row"><div><strong>${title}</strong><div class="muted">${text}</div></div><span class="st" data-s="${ok ? 'published' : 'draft'}">${ok ? 'Tudo certo' : 'Atenção'}</span></div>`;
        const ignored = result.ignored.length ? `<details class="ignored"${$('.ignored', box)?.open ? ' open' : ''}><summary>${plural(result.ignored.length, 'endereço ignorado', 'endereços ignorados')}</summary>${result.ignored.map((t) => `<div><code>/${esc(t)}</code> <button type="button" class="tag" data-unignore="${esc(t)}" aria-label="Voltar a verificar /${esc(t)}">Voltar a verificar</button></div>`).join('')}</details>` : '';
        box.innerHTML = row(!result.blocked.length, 'Permissão de escrita', result.blocked.length ? `O PHP não consegue gravar em: <code>${result.blocked.map(esc).join(', ')}</code>` : 'Conteúdos, imagens, cache e configurações')
            + row(!result.links.length, 'Links entre conteúdos', (result.links.length ? result.links.slice(0, 20).map((l) => `<a href="${esc(editorUrl(l.path))}">${esc(l.path)}</a> aponta para <code>/${esc(l.target)}</code>, que não existe <button type="button" class="tag" data-ignore="${esc(l.target)}" aria-label="Ignorar /${esc(l.target)}">Ignorar</button>`).join('<br>') + (result.links.length > 20 ? `<br>e mais ${result.links.length - 20}` : '') : 'Nenhum link quebrado') + ignored)
            + row(!result.alt, 'Descrição das imagens', result.alt ? `<a href="media.php?filtro=sem-descricao">${plural(result.alt, 'imagem sem descrição', 'imagens sem descrição')}</a>` : 'Todas têm descrição')
            + row(result.gd, 'Redimensionar imagens', result.gd ? 'Extensão gd ativa' : 'Sem a extensão gd do PHP, <code>?resize</code> não funciona');
    } catch (e) {
        box.innerHTML = `<p class="notice bad">${esc(e.message)}</p>`;
    }
}

function renderRedirects() {
    const list = Object.entries(PAGE.redirects);
    $('#redirects').innerHTML = list.map(([from, to]) => `<div class="row"><div class="mono">/${esc(from)} → /${esc(to)}</div><button type="button" class="ib" data-redirect="${esc(from)}" title="Remover" aria-label="Remover redirecionamento de ${esc(from)}">${icon('trash')}</button></div>`).join('') || '<p class="muted">Nenhum por enquanto.</p>';
}
function renderSessions() {
    $('#sessions').innerHTML = PAGE.sessions.map((s) => `<div class="row"><div><strong>${esc(s.name)}</strong><p class="muted">${s.current ? 'Este dispositivo' : `Usado ${when(s.last)}`}</p></div>${s.current ? '' : `<button type="button" class="btn" data-session="${s.id}">Encerrar</button>`}</div>`).join('');
}
document.addEventListener('click', (event) => {
    const redirect = event.target.closest('[data-redirect]');
    const session = event.target.closest('[data-session]');
    const link = event.target.closest('[data-ignore], [data-unignore]');
    if (link) attempt(async () => {
        const on = link.dataset.ignore !== undefined;
        await api('link-ignore', { target: on ? link.dataset.ignore : link.dataset.unignore, on: on ? '1' : '' });
        await renderChecks();
        toast(on ? 'Endereço ignorado nas verificações.' : 'O endereço volta a ser verificado.');
    }, link);
    if (redirect) attempt(async () => {
        await api('redirect-delete', { from: redirect.dataset.redirect });
        delete PAGE.redirects[redirect.dataset.redirect];
        renderRedirects();
        toast('Redirecionamento removido.');
    }, redirect);
    if (session) attempt(async () => {
        await api('session-end', { id: session.dataset.session });
        PAGE.sessions = PAGE.sessions.filter((s) => s.id !== session.dataset.session);
        renderSessions();
        toast('Sessão encerrada.');
    }, session);
});

$('#show-password').onclick = (event) => {
    const show = $('#new').type === 'password';
    [$('#new'), $('#current')].forEach((field) => { field.type = show ? 'text' : 'password'; });
    event.target.textContent = show ? 'Ocultar senha' : 'Mostrar senha';
};
$('#password-form').onsubmit = (event) => {
    event.preventDefault();
    attempt(async () => {
        await api('password', { current: $('#current').value, new: $('#new').value });
        event.target.reset();
        PAGE.sessions = PAGE.sessions.filter((s) => s.current);
        renderSessions();
        toast('Senha alterada. Os outros dispositivos saíram.');
    }, $('[type="submit"]', event.target));
};

Palette.commands = [
    { title: 'Limpar cache', run: clearCache },
    { title: 'Verificar atualizações', run: checkUpdate },
    { title: 'Restaurar backup', run: () => $('#restore').click() },
];
renderMaintenance();
renderChecks();
renderRedirects();
renderSessions();
if (location.hash === '#current') $('#current').focus();
if (location.hash === '#update') { // Vem do Ctrl+K; sem o hash, recarregar não verifica de novo
    history.replaceState(null, '', location.pathname);
    checkUpdate();
}
