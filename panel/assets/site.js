// site.js - Site e SEO: prévias e gravação

const form = $('#site-form');
const values = () => JSON.stringify([...new FormData(form)]);
let saved = values();

function render() {
    const data = Object.fromEntries(new FormData(form));
    const site = data.siteTitle || 'Título do site';
    const title = 'Título de um conteúdo' + (data.seo_append_title ? ` ${data.seo_title_separator || '|'} ${site}` : '');
    $('#serp-url').textContent = `${location.host}${PANEL.base}/titulo-de-um-conteudo`;
    $('#serp-title').textContent = title;
    $('#serp-text').textContent = data.seo_auto_description ? 'As primeiras palavras do texto aparecem aqui quando o conteúdo não tem uma descrição escrita…' : data.description || 'Sem descrição: o buscador escolhe um trecho da página.';
    $('#share').hidden = !data.seo_auto_og;
    $('#share-off').hidden = !!data.seo_auto_og;
    $('#share-host').textContent = location.host;
    $('#share-title').textContent = title;
    const dirty = values() !== saved;
    $('#site-discard').disabled = !dirty;
    $('#site-status').textContent = dirty ? 'Alterações não salvas' : '';
}

const save = () => form.requestSubmit();
form.addEventListener('input', render);
form.onsubmit = (event) => {
    event.preventDefault();
    attempt(async () => {
        const sent = values();
        await api('site', Object.fromEntries(new FormData(form)));
        saved = sent;
        render();
        toast('Alterações salvas.');
    }, $('[type="submit"]', form));
};
$('#site-discard').onclick = () => { form.reset(); JSON.parse(saved).length && restoreSaved(); render(); };

/** Volta aos últimos valores salvos, que podem não ser os do carregamento da página */
function restoreSaved() {
    const data = Object.fromEntries(JSON.parse(saved));
    [...form.elements].forEach((field) => {
        if (!field.name) return;
        if (field.type === 'checkbox') field.checked = field.name in data;
        else if (field.type === 'radio') field.checked = data[field.name] === field.value;
        else field.value = data[field.name] ?? '';
    });
}

window.addEventListener('beforeunload', (event) => { if (values() !== saved) event.preventDefault(); });
Palette.commands = [
    { title: 'Salvar alterações', run: save, key: 'S' },
    { title: 'Trocar o tema do site', run: () => $('input[name="theme"]:checked, input[name="theme"]').focus() },
];
if (location.hash === '#theme') setTimeout(() => $('input[name="theme"]:checked, input[name="theme"]')?.focus());
render();
