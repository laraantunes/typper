// editor-embed.js - Vídeos e conteúdos incorporados no editor (blocos "$$tipo ... $$")
// Usa a variável global "editor", criada em editor.js

function videoPlugin() {
    const createVideoNode = (url, isVideoTag = false) => {
        return function(node) {
            const source = node.literal.trim();
            const content = isVideoTag 
                ? `<video width="640" controls src="${source}" style="max-width: 100%;"></video>`
                : `<iframe width="640" height="450" src="${url}${source}" frameborder="0" allowfullscreen style="max-width: 100%;"></iframe>`;
            
            return [
                { type: 'openTag', tagName: 'div', style: 'text-align: center; margin: 1rem 0;' },
                { type: 'html', content: content },
                { type: 'closeTag', tagName: 'div' }
            ];
        }
    };

    return {
        toHTMLRenderers: {
            youtube: createVideoNode('https://www.youtube.com/embed/'),
            vimeo: createVideoNode('https://player.vimeo.com/video/'),
            youku: createVideoNode('https://player.youku.com/embed/'),
            bilibili: createVideoNode('https://player.bilibili.com/player.html?aid='),
            qq: createVideoNode('https://v.qq.com/txp/iframe/player.html?vid='),
            mp4: createVideoNode('', true)
        }
    };
}

// Bloco "$$embed ... $$": HTML incorporado. No editor vira um marcador
// que é trocado por um iframe isolado (sandbox) em hydrateEmbedPreviews().
function embedPlugin() {
    // Base64 (UTF-8) para o código passar intacto pelo sanitizador do editor
    const toBase64 = (s) => btoa(unescape(encodeURIComponent(s)));

    return {
        toHTMLRenderers: {
            embed(node) {
                return [
                    { type: 'openTag', tagName: 'div', classNames: ['typper-embed-preview'], attributes: { 'data-embed': toBase64(node.literal || '') } },
                    { type: 'html', content: '<div class="typper-embed-preview-label">Conteúdo incorporado</div>' },
                    { type: 'closeTag', tagName: 'div' }
                ];
            }
        }
    };
}

// Link solto vira iframe (YouTube vira o player)
function normalizeEmbedInput(raw) {
    const value = raw.trim();
    if (!/^https?:\/\/\S+$/i.test(value)) return value;

    let src = value;
    try {
        const url = new URL(value);
        const host = url.hostname.replace(/^www\.|^m\./, '');
        let videoId = null;
        if (host === 'youtu.be') {
            videoId = url.pathname.slice(1);
        } else if (host === 'youtube.com') {
            if (url.pathname === '/watch') videoId = url.searchParams.get('v');
            else if (/^\/(shorts|embed|live)\//.test(url.pathname)) videoId = url.pathname.split('/')[2];
        }
        if (videoId) {
            src = 'https://www.youtube.com/embed/' + encodeURIComponent(videoId);
            return `<iframe width="640" height="360" src="${src}" title="YouTube" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen style="max-width: 100%;"></iframe>`;
        }
    } catch (e) { /* mantém o link como está */ }

    const safeSrc = src.replace(/&/g, '&amp;').replace(/"/g, '&quot;');
    return `<iframe src="${safeSrc}" width="100%" height="450" frameborder="0" loading="lazy" style="max-width: 100%;"></iframe>`;
}

// Modo Markdown: se a linha (1-based) está dentro de um bloco de código
// (```/~~~) ou $$...$$, devolve a linha que fecha o bloco; senão, null
function closingLineOfMarkdownBlock(lines, line) {
    let open = null;
    for (let i = 0; i < lines.length; i++) {
        const t = lines[i].trim();
        if (!open) {
            if (i > line - 1) return null; // passou do cursor fora de bloco
            if (/^\$\$\S/.test(t)) open = { close: (s) => s === '$$', start: i };
            else if (/^(```|~~~)/.test(t)) { const f = t.slice(0, 3); open = { close: (s) => s.startsWith(f), start: i }; }
        } else if (open.close(t)) {
            if (i >= line - 1) return i + 1;
            open = null;
        }
    }
    return open ? lines.length : null; // bloco sem fechamento vai até o fim
}

// Insere o bloco "$$embed" (ou "$$youtube", "$$mp4"...) na posição do cursor
function insertEmbedBlock(html, info = 'embed') {
    // Uma linha "$$" sozinha encerraria o bloco antes da hora
    const body = html.replace(/^\s*\$\$\s*$/gm, '').trim();
    if (!body) return;

    if (editor.isWysiwygMode()) {
        // Insere o nó do bloco direto no documento, onde está o cursor
        const view = editor.getCurrentModeEditor().view;
        const { state } = view;
        const node = state.schema.nodes.customBlock.create({ info }, state.schema.text(body));
        const sel = state.selection;
        const $pos = sel.$to;
        const parent = $pos.parent;
        const isEmptyParagraph = (n) => n && n.type.name === 'paragraph' && n.content.size === 0;
        let tr = state.tr;
        let at;

        if (sel.node) {
            // Bloco selecionado: logo depois dele
            at = sel.to;
            tr.insert(at, node);
        } else if ($pos.depth > 1) {
            // Lista, tabela ou citação: depois da estrutura inteira
            at = $pos.after(1);
            tr.insert(at, node);
        } else if ($pos.depth === 0 || parent.type.spec.code || !parent.isTextblock) {
            at = $pos.depth === 0 ? sel.to : $pos.after();
            tr.insert(at, node);
        } else if (parent.content.size === 0) {
            // Linha vazia: o bloco ocupa o lugar dela
            at = $pos.before();
            tr.replaceWith(at, $pos.after(), node);
        } else if ($pos.parentOffset === 0) {
            at = $pos.before();
            tr.insert(at, node);
        } else if ($pos.parentOffset === parent.content.size) {
            at = $pos.after();
            tr.insert(at, node);
        } else {
            // Meio da linha: divide a linha e coloca o bloco entre as partes
            tr.split($pos.pos);
            at = $pos.pos + 1;
            tr.insert(at, node);
        }

        // No modo visual cada linha em branco é um parágrafo vazio; junto do
        // bloco ela viraria uma linha em branco a mais no markdown
        const nextNode = tr.doc.resolve(at + node.nodeSize).nodeAfter;
        if (isEmptyParagraph(nextNode)) tr.delete(at + node.nodeSize, at + node.nodeSize + nextNode.nodeSize);
        const prevNode = tr.doc.resolve(at).nodeBefore;
        if (isEmptyParagraph(prevNode)) tr.delete(at - prevNode.nodeSize, at);

        view.dispatch(tr.scrollIntoView());
        return;
    }

    // Modo Markdown: monta o texto com o bloco na posição do cursor,
    // com linhas em branco em volta (insertText do editor perde linhas vazias)
    const lines = editor.getMarkdown().split('\n');
    let line = lines.length;
    let ch = lines[line - 1].length + 1;
    try {
        [line, ch] = editor.getSelection()[1];
    } catch (e) { /* sem cursor conhecido: fim do texto */ }
    line = Math.min(Math.max(line, 1), lines.length);

    const closing = closingLineOfMarkdownBlock(lines, line);
    if (closing) {
        line = closing;
        ch = lines[line - 1].length + 1;
    }

    const lineText = lines[line - 1];
    const before = lineText.slice(0, ch - 1);
    const after = lineText.slice(ch - 1);
    const prevLine = line > 1 ? lines[line - 2] : '';
    const nextLine = line < lines.length ? lines[line] : '';

    const result = lines.slice(0, line - 1);
    if (before.trim()) result.push(before, '');
    else if (prevLine.trim()) result.push('');
    result.push('$$' + info, ...body.split('\n'), '$$');
    const closeLine = result.length;
    if (after.trim()) result.push('', after);
    else if (nextLine.trim()) result.push('');
    result.push(...lines.slice(line));

    editor.setMarkdown(result.join('\n'), false);
    try { editor.setSelection([closeLine, 3], [closeLine, 3]); } catch (e) { /* ignora */ }
}


// Troca o marcador do bloco por um iframe com o HTML incorporado.
// allow-same-origin é necessário: sem origem própria, serviços como Instagram
// e Spotify recusam ser exibidos (frame-ancestors não aceita origem "null").
// O mesmo código já roda sem restrição na página pública, no mesmo domínio.
const embedFrames = new Map();
const fromBase64 = (s) => {
    try { return decodeURIComponent(escape(atob(s || ''))); } catch (e) { return ''; }
};

function hydrateEmbedPreviews() {
    document.querySelectorAll('#editor .typper-embed-preview[data-embed]:not([data-hydrated])').forEach((el) => {
        el.setAttribute('data-hydrated', '1');
        const id = 'e' + Math.random().toString(36).slice(2);
        const iframe = document.createElement('iframe');
        iframe.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-presentation allow-forms');
        iframe.setAttribute('loading', 'lazy');
        iframe.srcdoc = '<!DOCTYPE html><html><head><meta charset="utf-8"><base target="_blank">'
            + '<style>html,body{margin:0;padding:0;}body{padding:4px;font-family:sans-serif;}iframe,img,video{max-width:100%;}</style></head><body>'
            + fromBase64(el.getAttribute('data-embed'))
            + '<script>(function(){var s=function(){parent.postMessage({typperEmbed:"' + id + '",height:document.documentElement.scrollHeight},"*");};'
            + 'window.addEventListener("load",s);if(window.ResizeObserver){new ResizeObserver(s).observe(document.body);}setTimeout(s,1500);s();})();<\/script>'
            + '</body></html>';
        embedFrames.set(id, iframe);
        el.appendChild(iframe);
    });

    // Limpa iframes que saíram do editor
    embedFrames.forEach((iframe, id) => { if (!iframe.isConnected) embedFrames.delete(id); });
}

window.addEventListener('message', (e) => {
    const data = e.data;
    if (!data || typeof data.typperEmbed !== 'string') return;
    const iframe = embedFrames.get(data.typperEmbed);
    if (!iframe || e.source !== iframe.contentWindow) return;
    const h = Math.min(Math.max(parseInt(data.height, 10) || 0, 80), 2000);
    iframe.style.height = h + 'px';
});
