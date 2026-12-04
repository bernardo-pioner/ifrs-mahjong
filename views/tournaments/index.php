<?php
/** @var list<array<string, mixed>> $eventos */
$meses = [
    1 => 'jan',
    2 => 'fev',
    3 => 'mar',
    4 => 'abr',
    5 => 'mai',
    6 => 'jun',
    7 => 'jul',
    8 => 'ago',
    9 => 'set',
    10 => 'out',
    11 => 'nov',
    12 => 'dez',
];

$partesData = static function (?string $data) use ($meses): array {
    if (!$data) {
        return ['dia' => '—', 'mes' => '', 'hora' => 'A definir', 'iso' => ''];
    }

    try {
        $quando = new DateTimeImmutable($data);
    } catch (Exception) {
        return ['dia' => '—', 'mes' => '', 'hora' => 'A definir', 'iso' => ''];
    }

    return [
        'dia' => $quando->format('d'),
        'mes' => $meses[(int) $quando->format('n')] ?? '',
        'hora' => $quando->format('H:i'),
        'iso' => $quando->format('c'),
    ];
};

$montarUrl = static function (array $mudancas) use ($busca, $inscricaoFiltro, $situacaoFiltro): string {
    $params = [
        'busca' => $busca ?? '',
        'inscricao' => $inscricaoFiltro ?? '',
        'situacao' => $situacaoFiltro ?? '',
    ];
    foreach ($mudancas as $chave => $valor) {
        $params[$chave] = $valor;
    }
    $params = array_filter(
        $params,
        static fn ($valor): bool => $valor !== '' && $valor !== null
    );
    $query = http_build_query($params);

    return '/torneios' . ($query !== '' ? '?' . $query : '');
};

$proximos = [];
$encerrados = [];
foreach ($eventos as $evento) {
    if (Event::isEncerrado($evento)) {
        $encerrados[] = $evento;
        continue;
    }
    $proximos[] = $evento;
}
$encerrados = array_reverse($encerrados);
$ehAdmin = isAdmin($user);

$renderLinha = static function (array $evento) use ($partesData): void {
    $quando = $partesData($evento['data_inicio'] ?? null);
    $codigoStatus = Event::status($evento);
    $status = [
        'label' => Event::statusLabel($codigoStatus),
        'class' => Event::statusClass($codigoStatus),
    ];
    $local = trim((string) ($evento['local'] ?? ''));
    $dias = is_array($evento['dias'] ?? null) ? $evento['dias'] : [];
    $resumoDias = [];
    foreach ($dias as $indice => $dia) {
        if (!is_array($dia)) {
            continue;
        }
        $dataDia = formatEventDayDate(isset($dia['data_inicio']) ? (string) $dia['data_inicio'] : null);
        if ($dataDia === '') {
            continue;
        }
        $resumoDias[] = 'Dia ' . ($indice + 1) . ': ' . $dataDia;
    }
    $detalhes = array_filter([
        $quando['hora'],
        count($resumoDias) > 1 ? implode(' · ', $resumoDias) : null,
        $local !== '' ? $local : null,
        eventModalidadeLabel($evento['modalidade'] ?? null),
    ]);
    ?>
    <a class="event-row" href="/torneios/<?= (int) $evento['id'] ?>/gerenciar">
        <time <?= $quando['iso'] !== '' ? 'datetime="' . e($quando['iso']) . '"' : '' ?>>
            <span class="event-date-day"><?= e($quando['dia']) ?></span>
            <?php if ($quando['mes'] !== ''): ?>
                <span class="event-date-mon"><?= e($quando['mes']) ?></span>
            <?php endif; ?>
        </time>
        <span class="event-copy">
            <span class="event-title"><?= e((string) $evento['titulo']) ?></span>
            <?php if ($detalhes !== []): ?>
                <span class="event-meta">
                    <?php foreach ($detalhes as $detalhe): ?>
                        <span><?= e($detalhe) ?></span>
                    <?php endforeach; ?>
                </span>
            <?php endif; ?>
        </span>
        <span class="status <?= e($status['class']) ?>"><?= e($status['label']) ?></span>
    </a>
    <?php
};

$renderGrupo = static function (string $titulo, array $itens) use ($renderLinha): void {
    if ($itens === []) {
        return;
    }
    ?>
    <section class="event-group">
        <h2>
            <span class="event-mark is-torneio" aria-hidden="true"></span>
            <?= e($titulo) ?>
        </h2>
        <div class="event-panel">
            <?php foreach ($itens as $evento): ?>
                <?php $renderLinha($evento); ?>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
};

$temTorneios = $proximos !== [] || $encerrados !== [];
?>

<div class="events-browse">
    <section class="page-head events-list-head">
        <h1>Torneios</h1>
        <?php if ($ehAdmin): ?>
            <a class="button button-primary" href="/torneios/novo">
                <span aria-hidden="true">＋</span>
                Criar torneio
            </a>
        <?php endif; ?>
    </section>

    <div class="events-toolbar">
        <form id="tournaments-filters" class="user-filters" method="get" action="/torneios">
            <div class="user-search">
                <label for="busca">Pesquisar</label>
                <input
                    type="search"
                    id="busca"
                    name="busca"
                    placeholder="Nome do torneio..."
                    value="<?= e($busca ?? '') ?>"
                    autocomplete="off"
                >
            </div>

            <div class="user-role-filter">
                <?php if ($ehAdmin): ?>
                    <label for="situacao">Status</label>
                    <select id="situacao" name="situacao">
                        <option value="">Todos</option>
                        <option value="aberto" <?= ($situacaoFiltro ?? '') === 'aberto' ? 'selected' : '' ?>>Aberto</option>
                        <option value="fechado" <?= ($situacaoFiltro ?? '') === 'fechado' ? 'selected' : '' ?>>Fechado</option>
                        <option value="em_andamento" <?= ($situacaoFiltro ?? '') === 'em_andamento' ? 'selected' : '' ?>>Em andamento</option>
                        <option value="encerrado" <?= ($situacaoFiltro ?? '') === 'encerrado' ? 'selected' : '' ?>>Encerrado</option>
                    </select>
                <?php else: ?>
                    <label for="inscricao">Inscrição</label>
                    <select id="inscricao" name="inscricao">
                        <option value="">Todas</option>
                        <option value="inscrito" <?= ($inscricaoFiltro ?? '') === 'inscrito' ? 'selected' : '' ?>>Inscrito</option>
                        <option value="pendente" <?= ($inscricaoFiltro ?? '') === 'pendente' ? 'selected' : '' ?>>Pendente</option>
                        <option value="nao_inscrito" <?= ($inscricaoFiltro ?? '') === 'nao_inscrito' ? 'selected' : '' ?>>Não Inscrito</option>
                    </select>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <?php if (!$temTorneios && !empty($clubeSemTorneios)): ?>
        <div class="events-empty">
            <h2 class="events-empty-title">Ainda não há nenhum torneio do clube.</h2>
            <?php if ($ehAdmin): ?>
                <p>Deseja criar um novo torneio?</p>
                <a class="button button-primary" href="/torneios/novo">Criar torneio</a>
            <?php endif; ?>
        </div>
    <?php elseif (!$temTorneios): ?>
        <h2 class="events-empty-title">
            <?php if (($busca ?? '') !== ''): ?>
                Oops! Nenhum torneio encontrado para esta busca. :(
            <?php else: ?>
                Oops! Nenhum torneio encontrado. :(
            <?php endif; ?>
        </h2>
    <?php else: ?>
        <div class="event-groups">
            <?php $renderGrupo('Torneios', $proximos); ?>
            <?php $renderGrupo('Encerrados', $encerrados); ?>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const formulario = document.getElementById('tournaments-filters');
    if (!formulario) {
        return;
    }

    const busca = document.getElementById('busca');
    const filtro = document.getElementById('inscricao') || document.getElementById('situacao');
    let temporizador;

    if (sessionStorage.getItem('torneios-busca-foco') === '1') {
        sessionStorage.removeItem('torneios-busca-foco');
        busca.focus();
        const fim = busca.value.length;
        busca.setSelectionRange(fim, fim);
    }

    function aplicarFiltros() {
        const parametros = new URLSearchParams(new FormData(formulario));
        for (const [chave, valor] of [...parametros.entries()]) {
            if (!String(valor).trim()) {
                parametros.delete(chave);
            }
        }
        const url = '/torneios' + (parametros.toString() ? '?' + parametros.toString() : '');
        window.location.href = url;
    }

    busca.addEventListener('input', function () {
        sessionStorage.setItem('torneios-busca-foco', '1');
        clearTimeout(temporizador);
        temporizador = setTimeout(aplicarFiltros, 500);
    });

    if (filtro) {
        filtro.addEventListener('change', aplicarFiltros);
    }
});
</script>
<?php if (!empty($publicarAvisos)): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const token = <?= json_encode(csrfToken(), JSON_UNESCAPED_UNICODE) ?>;

    function postar(url) {
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ _csrf: token }),
            credentials: 'same-origin',
        });
    }

    (async function () {
        try {
            await postar('/eventos/avisos');
        } catch (erro) {
            return;
        }
        try {
            await postar('/eventos/avisos-email');
        } catch (erro) {
        }
    })();
});
</script>
<?php endif; ?>
