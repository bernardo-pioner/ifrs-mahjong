document.addEventListener('DOMContentLoaded', function () {
    const campo = document.getElementById('descricao');
    const editor = document.getElementById('descricao-editor');
    if (!campo || !editor) {
        return;
    }

    const barra = editor.parentElement ? editor.parentElement.querySelector('.rich-text-toolbar') : null;
    const painelEmojis = document.getElementById('emoji-picker');
    const botaoEmojis = barra ? barra.querySelector('[data-emoji-toggle]') : null;
    const marcas = { bold: 'STRONG', italic: 'EM', underline: 'U' };
    let ultimaSelecao = null;

    function textoVisivel() {
        return editor.textContent.replace(/\u00a0/g, ' ').replace(/\u200b/g, '').trim();
    }

    function sincronizar() {
        const texto = textoVisivel();
        campo.value = texto === '' ? '' : editor.innerHTML.replace(/\u200b/g, '');
        editor.setAttribute('data-empty', texto === '' ? '1' : '0');
    }

    function selecaoNoEditor() {
        const selecao = window.getSelection();
        if (!selecao || selecao.rangeCount === 0) {
            return null;
        }
        const range = selecao.getRangeAt(0);
        if (!editor.contains(range.commonAncestorContainer)) {
            return null;
        }
        return { selecao: selecao, range: range };
    }

    function colocarCursor(range) {
        const selecao = window.getSelection();
        if (!selecao) {
            return;
        }
        selecao.removeAllRanges();
        selecao.addRange(range);
    }

    function ancestral(node, tag) {
        let atual = node && node.nodeType === 1 ? node : (node ? node.parentElement : null);
        while (atual && atual !== editor) {
            if (atual.tagName === tag) {
                return atual;
            }
            atual = atual.parentElement;
        }
        return null;
    }

    function desembrulhar(elemento) {
        const pai = elemento.parentNode;
        if (!pai) {
            return;
        }
        while (elemento.firstChild) {
            pai.insertBefore(elemento.firstChild, elemento);
        }
        pai.removeChild(elemento);
    }

    function aplicarBloco(tag) {
        if (textoVisivel() === '') {
            editor.innerHTML = '<' + tag + '><br></' + tag + '>';
            const bloco = editor.firstChild;
            if (!bloco) {
                return;
            }
            const range = document.createRange();
            range.selectNodeContents(bloco);
            range.collapse(true);
            colocarCursor(range);
            return;
        }
        document.execCommand('formatBlock', false, '<' + tag + '>');
    }

    function aplicarMarca(formato) {
        const atual = selecaoNoEditor();
        if (!atual) {
            return;
        }
        const tag = marcas[formato];
        const range = atual.range;
        const existente = ancestral(range.startContainer, tag);

        if (range.collapsed) {
            if (existente) {
                const depois = range.cloneRange();
                depois.selectNodeContents(existente);
                depois.setStart(range.startContainer, range.startOffset);
                const resto = depois.extractContents();
                if (resto.textContent && resto.textContent.replace(/\u200b/g, '') !== '') {
                    existente.parentNode.insertBefore(resto, existente.nextSibling);
                }
                const cursor = document.createRange();
                cursor.setStartAfter(existente);
                cursor.collapse(true);
                colocarCursor(cursor);
                return;
            }

            const marca = document.createElement(tag);
            marca.appendChild(document.createTextNode('\u200b'));
            range.insertNode(marca);
            const cursor = document.createRange();
            cursor.setStart(marca.firstChild, 1);
            cursor.collapse(true);
            colocarCursor(cursor);
            return;
        }

        if (existente && existente.contains(range.endContainer)) {
            desembrulhar(existente);
            return;
        }

        const marca = document.createElement(tag);
        try {
            range.surroundContents(marca);
        } catch (erro) {
            marca.appendChild(range.extractContents());
            range.insertNode(marca);
        }
    }

    function blocoAtual() {
        const valor = String(document.queryCommandValue('formatBlock') || '').toLowerCase();
        const tag = valor.replace(/[<>]/g, '');
        if (tag === 'h1' || tag === 'h2' || tag === 'h3') {
            return tag;
        }
        return 'p';
    }

    function atualizarEstado() {
        if (!barra) {
            return;
        }
        const selecao = document.getSelection();
        const ancora = selecao ? selecao.anchorNode : null;
        const dentro = !!(ancora && editor.contains(ancora));
        barra.querySelectorAll('[data-format]').forEach(function (botao) {
            const formato = botao.getAttribute('data-format');
            let ativo = false;
            if (dentro && marcas[formato]) {
                ativo = !!ancestral(ancora, marcas[formato]);
            } else if (dentro && (formato === 'h1' || formato === 'h2' || formato === 'h3' || formato === 'p')) {
                ativo = blocoAtual() === formato;
            }
            botao.setAttribute('aria-pressed', ativo ? 'true' : 'false');
        });
    }

    try {
        document.execCommand('defaultParagraphSeparator', false, 'p');
    } catch (erro) {
        // Alguns navegadores não implementam o comando.
    }

    editor.setAttribute('data-empty', textoVisivel() === '' ? '1' : '0');
    sincronizar();

    function guardarSelecao() {
        const atual = selecaoNoEditor();
        if (atual) {
            ultimaSelecao = atual.range.cloneRange();
        }
    }

    function fecharEmojis() {
        if (!painelEmojis || !botaoEmojis) {
            return;
        }
        painelEmojis.hidden = true;
        botaoEmojis.setAttribute('aria-expanded', 'false');
        if (typeof limparBuscaEmoji === 'function') {
            limparBuscaEmoji();
        }
    }

    function inserirEmoji(emoji) {
        editor.focus();
        let range = selecaoNoEditor();
        if (!range && ultimaSelecao && editor.contains(ultimaSelecao.startContainer)) {
            colocarCursor(ultimaSelecao);
            range = selecaoNoEditor();
        }
        const node = document.createTextNode(emoji);
        if (!range) {
            editor.appendChild(node);
        } else {
            range.range.deleteContents();
            range.range.insertNode(node);
            const cursor = document.createRange();
            cursor.setStartAfter(node);
            cursor.collapse(true);
            colocarCursor(cursor);
            ultimaSelecao = cursor.cloneRange();
        }
        sincronizar();
        atualizarEstado();
    }

    editor.addEventListener('input', function () {
        sincronizar();
        atualizarEstado();
    });
    editor.addEventListener('keyup', function () {
        guardarSelecao();
        atualizarEstado();
    });
    editor.addEventListener('mouseup', function () {
        guardarSelecao();
        atualizarEstado();
    });
    document.addEventListener('selectionchange', function () {
        guardarSelecao();
        atualizarEstado();
    });

    editor.addEventListener('paste', function (event) {
        const texto = event.clipboardData ? event.clipboardData.getData('text/plain') : '';
        event.preventDefault();
        document.execCommand('insertText', false, texto);
        sincronizar();
    });

    const formulario = editor.closest('form');
    if (formulario) {
        formulario.addEventListener('submit', sincronizar, true);
    }

    if (!barra) {
        return;
    }

    barra.querySelectorAll('[data-format]').forEach(function (botao) {
        botao.addEventListener('mousedown', function (event) {
            event.preventDefault();
        });
        botao.addEventListener('click', function () {
            editor.focus();
            const formato = botao.getAttribute('data-format');
            if (formato === 'h1' || formato === 'h2' || formato === 'h3' || formato === 'p') {
                aplicarBloco(formato);
            } else if (formato && marcas[formato]) {
                aplicarMarca(formato);
            }
            sincronizar();
            atualizarEstado();
        });
    });

    if (!painelEmojis || !botaoEmojis) {
        return;
    }

    const listaEmojis = document.getElementById('emoji-picker-results') || painelEmojis;
    const campoBuscaEmoji = document.getElementById('emoji-search');
    const vazioBuscaEmoji = document.getElementById('emoji-picker-empty');
    let painelMontado = false;
    let painelMontando = false;
    let buscaEmoji = '';
    const glifoDisponivel = criarTesteDeGlifo();

    function normalizarBusca(texto) {
        return String(texto || '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .trim();
    }

    function criarBotaoEmoji(item) {
        const botao = document.createElement('button');
        const nome = item.n || item.c;
        botao.type = 'button';
        botao.textContent = item.c;
        botao.setAttribute('aria-label', nome);
        botao.title = nome;
        botao.dataset.emojiName = normalizarBusca(nome);
        if (item.c === '\u{1F004}') {
            botao.className = 'emoji-picker-color';
        }
        botao.addEventListener('mousedown', function (event) {
            event.preventDefault();
        });
        botao.addEventListener('click', function () {
            inserirEmoji(item.c);
        });
        return botao;
    }

    function filtrarEmojis() {
        const termo = normalizarBusca(buscaEmoji);
        const titulos = listaEmojis.querySelectorAll('.emoji-picker-title');
        const grades = listaEmojis.querySelectorAll('.emoji-picker-grid');
        let visiveis = 0;

        for (let i = 0; i < grades.length; i++) {
            const grade = grades[i];
            const titulo = titulos[i] || null;
            let grupoVisivel = 0;
            const botoes = grade.querySelectorAll('button');
            for (let j = 0; j < botoes.length; j++) {
                const botao = botoes[j];
                const nome = botao.dataset.emojiName || normalizarBusca(botao.getAttribute('aria-label') || '');
                const mostra = termo === '' || nome.indexOf(termo) !== -1;
                botao.hidden = !mostra;
                if (mostra) {
                    grupoVisivel += 1;
                    visiveis += 1;
                }
            }
            grade.hidden = grupoVisivel === 0;
            if (titulo) {
                titulo.hidden = grupoVisivel === 0;
            }
        }

        const semResultados = termo !== '' && visiveis === 0 && painelMontado;
        listaEmojis.hidden = semResultados;
        if (vazioBuscaEmoji) {
            vazioBuscaEmoji.hidden = !semResultados;
        }
    }

    function montarPainel() {
        if (painelMontado || painelMontando) {
            return;
        }
        painelMontando = true;

        const catalogo = window.EMOJI_CATALOG || [];
        let grupoIndice = 0;
        let itemIndice = 0;
        let grade = null;
        let fontes = null;
        let filtrarGlifo = true;
        let tituloPendente = null;

        function concluirGrupo() {
            if (!grade) {
                return;
            }
            if (grade.childElementCount && tituloPendente) {
                listaEmojis.appendChild(tituloPendente);
                listaEmojis.appendChild(grade);
                if (buscaEmoji) {
                    filtrarEmojis();
                }
            }
            grade = null;
            fontes = null;
            filtrarGlifo = true;
            tituloPendente = null;
        }

        function abrirGrupo(grupo) {
            const mahjong = grupo.titulo === 'Mahjong';
            filtrarGlifo = !mahjong;
            fontes = mahjong
                ? ['"Segoe UI Symbol"']
                : ['"Segoe UI Emoji"', '"Segoe UI Symbol"'];
            grade = document.createElement('div');
            grade.className = 'emoji-picker-grid' + (mahjong ? ' emoji-picker-grid--mahjong' : '');
            tituloPendente = document.createElement('p');
            tituloPendente.className = 'emoji-picker-title';
            tituloPendente.textContent = grupo.titulo;
            itemIndice = 0;
        }

        function passo() {
            const limite = performance.now() + 6;
            while (performance.now() < limite) {
                if (grupoIndice >= catalogo.length) {
                    concluirGrupo();
                    painelMontado = true;
                    painelMontando = false;
                    filtrarEmojis();
                    return;
                }

                const grupo = catalogo[grupoIndice];
                if (!grade) {
                    abrirGrupo(grupo);
                }

                const itens = grupo.itens || [];
                if (itemIndice >= itens.length) {
                    concluirGrupo();
                    grupoIndice += 1;
                    continue;
                }

                const item = itens[itemIndice];
                itemIndice += 1;
                if (!filtrarGlifo || glifoDisponivel(item.c, fontes)) {
                    grade.appendChild(criarBotaoEmoji(item));
                }
            }
            window.setTimeout(passo, 0);
        }

        window.setTimeout(passo, 0);
    }

    function criarTesteDeGlifo() {
        const canvas = document.createElement('canvas');
        canvas.width = 18;
        canvas.height = 18;
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        if (!ctx) {
            return function () {
                return true;
            };
        }
        ctx.textBaseline = 'top';
        ctx.fillStyle = '#000';

        function assinatura(fonte, texto) {
            ctx.clearRect(0, 0, 18, 18);
            ctx.font = '16px ' + fonte + ', sans-serif';
            ctx.fillText(texto, 0, 1);
            const dados = ctx.getImageData(0, 0, 18, 18).data;
            let hash = 2166136261;
            for (let i = 3; i < dados.length; i += 4) {
                hash ^= dados[i];
                hash = Math.imul(hash, 16777619);
            }
            return hash;
        }

        const vazio = {
            '"Segoe UI Emoji"': assinatura('"Segoe UI Emoji"', '\u{10FFFE}'),
            '"Segoe UI Symbol"': assinatura('"Segoe UI Symbol"', '\u{10FFFE}'),
        };

        return function (texto, fontes) {
            for (let i = 0; i < fontes.length; i++) {
                const fonte = fontes[i];
                if (assinatura(fonte, texto) !== vazio[fonte]) {
                    return true;
                }
            }
            return false;
        };
    }

    function limparBuscaEmoji() {
        buscaEmoji = '';
        if (campoBuscaEmoji) {
            campoBuscaEmoji.value = '';
        }
        filtrarEmojis();
    }

    botaoEmojis.addEventListener('mousedown', function (event) {
        event.preventDefault();
    });
    botaoEmojis.addEventListener('click', function () {
        const aberto = painelEmojis.hidden;
        montarPainel();
        painelEmojis.hidden = !aberto;
        botaoEmojis.setAttribute('aria-expanded', aberto ? 'true' : 'false');
        if (aberto) {
            guardarSelecao();
            if (campoBuscaEmoji) {
                campoBuscaEmoji.focus();
                campoBuscaEmoji.select();
            } else {
                editor.focus();
            }
        }
    });

    if (campoBuscaEmoji) {
        campoBuscaEmoji.addEventListener('mousedown', function (event) {
            event.stopPropagation();
        });
        campoBuscaEmoji.addEventListener('input', function () {
            buscaEmoji = campoBuscaEmoji.value;
            filtrarEmojis();
        });
        campoBuscaEmoji.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
            }
            if (event.key === 'Escape') {
                if (campoBuscaEmoji.value !== '') {
                    event.preventDefault();
                    event.stopPropagation();
                    limparBuscaEmoji();
                    return;
                }
                fecharEmojis();
            }
        });
    }

    document.addEventListener('click', function (event) {
        if (!painelEmojis.hidden && !painelEmojis.contains(event.target) && event.target !== botaoEmojis) {
            fecharEmojis();
        }
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !painelEmojis.hidden) {
            if (campoBuscaEmoji && document.activeElement === campoBuscaEmoji && campoBuscaEmoji.value !== '') {
                return;
            }
            fecharEmojis();
        }
    });

    if (typeof window.requestIdleCallback === 'function') {
        window.requestIdleCallback(function () {
            montarPainel();
        }, { timeout: 800 });
    } else {
        window.setTimeout(montarPainel, 0);
    }
});
