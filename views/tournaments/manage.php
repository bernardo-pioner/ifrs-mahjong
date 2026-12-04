<?php
/** @var array<string, mixed> $evento */
/** @var array<string, mixed> $regras */
/** @var list<array<string, mixed>> $participantes */
/** @var array<string, mixed> $indicadores */
/** @var list<array<string, mixed>> $rodadas */
/** @var array<string, mixed>|null $rodada */
/** @var array<string, mixed>|null $mesa */
/** @var list<array<string, mixed>> $classificacao */
$podeGerenciar = !empty($podeGerenciar);
$eventoId = (int) $evento['id'];
$base = '/torneios/' . $eventoId . '/gerenciar';
$secaoAtual = (string) ($secao ?? 'dashboard');
$rodadaId = (int) ($rodada['id'] ?? 0);
$assentos = TournamentOps::assentos((int) $regras['jogadores_por_mesa']);
$rotulos = TournamentOps::rotulosAssento();
$statusMesa = static fn (string $status): string => match ($status) {
    'em_andamento' => 'Em andamento',
    'aguardando_resultado' => 'Aguardando resultado',
    'finalizada' => 'Finalizada',
    default => 'Aguardando início',
};
$statusRodada = static fn (string $status): string => match ($status) {
    'em_andamento' => 'Em andamento',
    'finalizada' => 'Finalizada',
    default => 'Rascunho',
};
$rotuloRepeticoes = static function (int $quantidade): string {
    if ($quantidade === 1) {
        return '1 repetição de oponente';
    }

    return $quantidade . ' repetições de oponentes';
};
$linhaRepeticoes = static function (array $item) use ($rotuloRepeticoes): void {
    $encontros = is_array($item['encontros'] ?? null) ? array_values($item['encontros']) : [];
    $json = json_encode($encontros, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
    ?>
    <p class="ops-repeats">
        <span><?= e($rotuloRepeticoes((int) ($item['repeticoes'] ?? 0))) ?></span>
        <button
            type="button"
            class="ops-repeats-help"
            data-mesa="<?= (int) $item['numero'] ?>"
            data-encontros="<?= e((string) $json) ?>"
            aria-label="Ver quais oponentes se repetiram na mesa <?= (int) $item['numero'] ?>"
        >?</button>
    </p>
    <?php
};
$link = static function (string $destino, array $extra = []) use ($base): string {
    $params = ['secao' => $destino];
    foreach ($extra as $chave => $valor) {
        if ($valor !== '' && $valor !== null) {
            $params[$chave] = $valor;
        }
    }

    return $base . '?' . http_build_query($params);
};
$secoes = [
    'dashboard' => 'Dashboard',
    'participantes' => 'Participantes',
    'rodadas' => 'Rodadas e mesas',
    'classificacao' => 'Classificação',
    'regras' => 'Regras',
];
?>

<section class="ops-page">
    <header class="ops-head">
        <p class="ops-kicker">Gerenciamento do torneio</p>
        <h1><?= e((string) $evento['titulo']) ?></h1>
        <p class="ops-meta">
            <span class="status <?= e(Event::statusClass(Event::status($evento))) ?>"><?= e(Event::statusLabel(Event::status($evento))) ?></span>
            <?php if (!empty($evento['local'])): ?><span><?= e((string) $evento['local']) ?></span><?php endif; ?>
            <span><?= (int) $regras['jogadores_por_mesa'] ?> jogadores por mesa</span>
        </p>
    </header>

    <nav class="ops-nav" aria-label="Seções do gerenciamento">
        <?php foreach ($secoes as $chave => $rotulo): ?>
            <a class="<?= $secaoAtual === $chave ? 'is-active' : '' ?>" href="<?= e($link($chave)) ?>"><?= e($rotulo) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($secaoAtual === 'dashboard'): ?>
        <?php
        $rotuloQuantidade = static function (int $quantidade, string $singular, string $plural): string {
            return $quantidade . ' ' . ($quantidade === 1 ? $singular : $plural);
        };
        $concluidas = (int) $indicadores['rodadas_realizadas'];
        $criadas = count($rodadas);
        $textoRodadas = $criadas === 0
            ? 'Nenhuma rodada criada.'
            : $rotuloQuantidade($concluidas, 'concluída', 'concluídas') . ' de ' . $rotuloQuantidade($criadas, 'criada', 'criadas') . '.';
        $lider = is_array($indicadores['lider'] ?? null) ? $indicadores['lider'] : null;
        $linkLider = $link('classificacao', $lider !== null ? ['jogador' => (string) ($lider['chave'] ?? '')] : []);
        ?>
        <div class="cards">
            <a class="card" href="<?= e($link('participantes')) ?>">
                <span class="card-kicker">Pessoas</span>
                <strong><?= (int) $indicadores['total'] ?></strong>
                <h2>Participantes</h2>
                <p>
                    <?= e($rotuloQuantidade((int) $indicadores['inscritos'], 'inscrito', 'inscritos')) ?><br>
                    <?= e($rotuloQuantidade((int) $indicadores['convidados'], 'convidado', 'convidados')) ?>
                </p>
            </a>
            <a class="card" href="<?= e($link('rodadas')) ?>">
                <span class="card-kicker">Rodadas</span>
                <strong><?= $concluidas ?>/<?= $criadas ?></strong>
                <h2>Rodadas concluídas</h2>
                <p><?= e($textoRodadas) ?></p>
            </a>
            <a class="card" href="<?= e($linkLider) ?>">
                <span class="card-kicker">Classificação</span>
                <strong><?= e((string) ($lider['nome'] ?? '—')) ?></strong>
                <h2>Líder atual</h2>
                <p><?= $lider === null ? 'Ainda não há resultados.' : e(formatarPontuacaoMilhar((int) ($lider['competitiva'] ?? 0))) ?></p>
            </a>
        </div>

        <section class="ops-block">
            <h2><?= $rodada ? 'Rodada ' . (int) $rodada['numero'] : 'Rodada atual' ?></h2>
            <?php if (!$rodada || $rodada['mesas'] === []): ?>
                <p class="event-participants-empty">Nenhuma mesa formada ainda.</p>
                <?php if ($podeGerenciar): ?>
                    <a class="button button-primary" href="<?= e($link('rodadas')) ?>">Montar mesas</a>
                <?php endif; ?>
            <?php else: ?>
                <div class="ops-tables">
                    <?php foreach ($rodada['mesas'] as $item): ?>
                        <article class="ops-table">
                            <?php $linhaRepeticoes($item); ?>
                            <header>
                                <strong>Mesa <?= (int) $item['numero'] ?></strong>
                                <span class="ops-pill is-<?= e((string) $item['status']) ?>"><?= e($statusMesa((string) $item['status'])) ?></span>
                            </header>
                            <ul>
                                <?php foreach ($item['lugares'] as $lugar): ?>
                                    <li>
                                        <span><?= e($rotulos[$lugar['assento']] ?? '') ?></span>
                                        <span>
                                            <?= $lugar['nome'] !== '' ? e((string) $lugar['nome']) : 'Livre' ?>
                                            <?php if ($lugar['origem'] === 'convidado'): ?><em class="ops-guest">Convidado</em><?php endif; ?>
                                        </span>
                                        <span><?= $lugar['pontuacao'] === null ? '' : e(formatarPontuacao((int) $lugar['pontuacao'])) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if ($podeGerenciar && $rodada['status'] === 'em_andamento' && $item['status'] !== 'finalizada'): ?>
                                <a class="button button-primary" href="<?= e($link('rodadas', ['rodada' => $rodadaId, 'mesa' => (int) $item['id']])) ?>">Registrar resultado</a>
                            <?php elseif ($podeGerenciar && $rodada['status'] === 'em_andamento' && $item['status'] === 'finalizada'): ?>
                                <a class="button button-secondary" href="<?= e($link('rodadas', ['rodada' => $rodadaId, 'mesa' => (int) $item['id']])) ?>">Editar resultado</a>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($secaoAtual === 'participantes'): ?>
        <?php
        $jaIncluidos = [];
        foreach ($participantes as $pessoa) {
            if (!empty($pessoa['usuario_id'])) {
                $jaIncluidos[(int) $pessoa['usuario_id']] = true;
            }
        }
        $escolhasDisponiveis = array_values(array_filter(
            is_array($escolhas ?? null) ? $escolhas : [],
            static fn (array $escolha): bool => !isset($jaIncluidos[(int) $escolha['id']])
        ));
        ?>
        <section class="ops-block">
            <?php if ($podeGerenciar): ?>
                <form id="form-adicionar-participante" method="post" action="<?= e($base) ?>" class="ops-add-player">
                    <?= csrfField() ?>
                    <input type="hidden" name="acao" value="adicionar_pessoa">
                    <input type="hidden" name="secao" value="participantes">
                    <h2>Adicionar participante</h2>
                    <div class="match-player-search" data-search>
                        <label data-query-wrap>
                            Apelido ou nome
                            <input
                                type="text"
                                data-query
                                autocomplete="off"
                                placeholder="Buscar por apelido ou nome"
                                aria-autocomplete="list"
                            >
                        </label>
                        <div class="match-player-picked" data-picked hidden>
                            <span data-picked-label></span>
                            <button type="button" class="match-player-clear" data-clear>Trocar</button>
                        </div>
                        <input type="hidden" name="jogador" value="" data-player>
                        <ul class="match-player-results" data-results hidden></ul>
                    </div>
                    <label class="match-guest" data-guest hidden>
                        Nome do convidado
                        <input type="text" name="convidado" maxlength="40" data-guest-name>
                    </label>
                    <p class="ops-note" data-add-error hidden></p>
                    <div class="ops-add-actions">
                        <button type="button" class="match-guest-toggle" data-use-guest>Convidado</button>
                        <button class="button button-primary" type="submit">Adicionar</button>
                    </div>
                </form>
                <script type="application/json" id="participantes-escolhas"><?= json_encode($escolhasDisponiveis, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
            <?php endif; ?>

            <h2><?= count($participantes) ?> participantes</h2>
            <?php if ($participantes === []): ?>
                <p class="event-participants-empty">Nenhum participante neste torneio.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Jogador</th>
                                <th>Origem</th>
                                <th>Status</th>
                                <th>Partidas</th>
                                <th>Competitiva</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($participantes as $pessoa): ?>
                                <tr>
                                    <td>
                                        <span class="ops-person">
                                            <?php if ($pessoa['photo_url'] !== ''): ?>
                                                <img src="<?= e((string) $pessoa['photo_url']) ?>" alt="">
                                            <?php else: ?>
                                                <span class="ops-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $pessoa['nome'], 0, 1))) ?></span>
                                            <?php endif; ?>
                                            <span>
                                                <strong><?= e((string) $pessoa['nome']) ?></strong>
                                                <small><?= e((string) $pessoa['identificacao']) ?></small>
                                            </span>
                                        </span>
                                    </td>
                                    <td><?= $pessoa['origem'] === 'convidado' ? 'Convidado' : 'Participante' ?></td>
                                    <td><?= e((string) $pessoa['status']) ?></td>
                                    <td><?= (int) $pessoa['partidas'] ?></td>
                                    <td><?= e(formatarPontuacaoMilhar((int) $pessoa['competitiva'])) ?></td>
                                    <td>
                                        <?php if ($podeGerenciar): ?>
                                            <button
                                                type="button"
                                                class="user-actions-trigger ops-person-actions"
                                                aria-haspopup="menu"
                                                aria-expanded="false"
                                                aria-label="Ações de <?= e((string) $pessoa['nome']) ?>"
                                                data-chave="<?= e((string) $pessoa['chave']) ?>"
                                                data-ausente="<?= !empty($pessoa['ausente']) ? '1' : '0' ?>"
                                                data-suplente="<?= !empty($pessoa['suplente']) ? '1' : '0' ?>"
                                                data-partidas="<?= (int) $pessoa['partidas'] ?>"
                                                data-em-jogo="<?= !empty($pessoa['em_jogo']) ? '1' : '0' ?>"
                                                data-substitui="<?= e((string) ($pessoa['substitui'] ?? '')) ?>"
                                                data-substitui-nome="<?= e((string) ($pessoa['substitui_nome'] ?? '')) ?>"
                                            >
                                                <span class="user-actions-dots" aria-hidden="true"></span>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($podeGerenciar): ?>
                    <div
                        id="ops-participant-menu"
                        class="user-actions-menu"
                        role="menu"
                        hidden
                        data-vaga="<?= Event::hasCapacity($evento) ? '1' : '0' ?>"
                    >
                        <form method="post" action="<?= e($base) ?>" class="user-actions-form" id="ops-presenca-form">
                            <?= csrfField() ?>
                            <input type="hidden" name="acao" value="ausente">
                            <input type="hidden" name="secao" value="participantes">
                            <input type="hidden" name="chave" value="">
                            <button type="submit" class="user-actions-item" role="menuitem">Registrar ausência</button>
                        </form>
                        <form method="post" action="<?= e($base) ?>" class="user-actions-form" id="ops-suplente-form">
                            <?= csrfField() ?>
                            <input type="hidden" name="acao" value="suplente">
                            <input type="hidden" name="secao" value="participantes">
                            <input type="hidden" name="chave" value="">
                            <button type="submit" class="user-actions-item" role="menuitem">Tornar suplente</button>
                        </form>
                        <button type="button" class="user-actions-item" role="menuitem" id="ops-substituir-botao" hidden>Substituindo</button>
                        <form method="post" action="<?= e($base) ?>" class="user-actions-form" id="ops-remover-form">
                            <?= csrfField() ?>
                            <input type="hidden" name="acao" value="remover">
                            <input type="hidden" name="secao" value="participantes">
                            <input type="hidden" name="chave" value="">
                            <button type="submit" class="user-actions-item" role="menuitem">Remover</button>
                        </form>
                    </div>
                    <?php
                    $ausentesEscolha = [];
                    $substitutoDe = [];
                    foreach ($participantes as $pessoaEscolha) {
                        if (($pessoaEscolha['substitui'] ?? '') !== '') {
                            $substitutoDe[(string) $pessoaEscolha['substitui']] = (string) $pessoaEscolha['chave'];
                        }
                    }
                    foreach ($participantes as $pessoaEscolha) {
                        if (empty($pessoaEscolha['ausente'])) {
                            continue;
                        }
                        $ausentesEscolha[] = [
                            'chave' => (string) $pessoaEscolha['chave'],
                            'nome' => (string) $pessoaEscolha['nome'],
                            'substituto' => $substitutoDe[(string) $pessoaEscolha['chave']] ?? '',
                        ];
                    }
                    ?>
                    <script type="application/json" id="ops-ausentes"><?= json_encode($ausentesEscolha, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
                    <div id="ops-substituir-modal" class="series-choice-modal" hidden aria-hidden="true">
                        <div class="series-choice-backdrop" data-close-substituir></div>
                        <div class="series-choice-dialog" role="dialog" aria-modal="true" aria-labelledby="ops-substituir-titulo">
                            <button type="button" class="user-details-close" data-close-substituir aria-label="Fechar">×</button>
                            <h2 id="ops-substituir-titulo">Quem está substituindo?</h2>
                            <p id="ops-substituir-texto"></p>
                            <form method="post" action="<?= e($base) ?>" id="ops-substituir-form">
                                <?= csrfField() ?>
                                <input type="hidden" name="acao" value="substituir">
                                <input type="hidden" name="secao" value="participantes">
                                <input type="hidden" name="chave" value="">
                                <div class="ops-sub-list" id="ops-substituir-opcoes"></div>
                                <p class="ops-note" id="ops-substituir-vazio" hidden>Nenhum jogador ausente neste torneio.</p>
                                <div class="series-choice-actions">
                                    <button type="button" class="button button-secondary" data-close-substituir>Cancelar</button>
                                    <button type="submit" class="button button-primary">Confirmar</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($secaoAtual === 'rodadas'): ?>
        <section class="ops-block">
            <div class="ops-roundbar">
                <?php foreach ($rodadas as $item): ?>
                    <a class="<?= (int) $item['id'] === $rodadaId ? 'is-active' : '' ?>" href="<?= e($link('rodadas', ['rodada' => (int) $item['id']])) ?>">
                        Rodada <?= (int) $item['numero'] ?>
                        <small><?= e($statusRodada((string) $item['status'])) ?></small>
                    </a>
                <?php endforeach; ?>
                <?php if ($podeGerenciar): ?>
                <form method="post" action="<?= e($base) ?>" class="ops-round-add">
                    <?= csrfField() ?>
                    <input type="hidden" name="acao" value="rodada">
                    <input type="hidden" name="secao" value="rodadas">
                    <button type="submit" aria-label="Criar rodada">+</button>
                </form>
                <?php endif; ?>
            </div>

            <?php if ($rodada): ?>
                <?php
                $podeIniciar = $rodada['status'] === 'rascunho' && $rodada['mesas'] !== [];
                if ($podeIniciar) {
                    foreach ($rodada['mesas'] as $itemMesa) {
                        $ocupados = 0;
                        foreach ($itemMesa['lugares'] as $lugarMesa) {
                            if ($lugarMesa['nome'] !== '') {
                                $ocupados++;
                            }
                        }
                        if ($ocupados !== (int) $regras['jogadores_por_mesa']) {
                            $podeIniciar = false;
                            break;
                        }
                    }
                }
                $podeFinalizar = $rodada['status'] === 'em_andamento'
                    && $rodada['mesas'] !== []
                    && (int) $rodada['pendentes'] === 0;
                ?>
                <?php if ($podeGerenciar): ?>
                <div class="ops-actions">
                    <?php if ($rodada['status'] === 'rascunho'): ?>
                        <?php if ($rodada['mesas'] === []): ?>
                            <p class="ops-note">Distribua os jogadores para formar as mesas.</p>
                        <?php elseif (!$podeIniciar): ?>
                            <p class="ops-note">Complete as mesas para iniciar a rodada.</p>
                        <?php else: ?>
                            <form method="post" action="<?= e($base) ?>">
                                <?= csrfField() ?>
                                <input type="hidden" name="acao" value="iniciar">
                                <input type="hidden" name="secao" value="rodadas">
                                <input type="hidden" name="rodada_id" value="<?= $rodadaId ?>">
                                <button class="button button-primary" type="submit">Iniciar rodada</button>
                            </form>
                        <?php endif; ?>
                        <button type="button" class="button button-secondary" id="abrir-distribuicao">Distribuir automaticamente</button>
                        <form method="post" action="<?= e($base) ?>">
                            <?= csrfField() ?>
                            <input type="hidden" name="acao" value="distribuir">
                            <input type="hidden" name="modo" value="ranking">
                            <input type="hidden" name="secao" value="rodadas">
                            <input type="hidden" name="rodada_id" value="<?= $rodadaId ?>">
                            <button class="button button-secondary" type="submit">Distribuir por ranking</button>
                        </form>
                        <form method="post" action="<?= e($base) ?>">
                            <?= csrfField() ?>
                            <input type="hidden" name="acao" value="mesa">
                            <input type="hidden" name="secao" value="rodadas">
                            <input type="hidden" name="rodada_id" value="<?= $rodadaId ?>">
                            <button class="button button-secondary" type="submit">Criar mesa</button>
                        </form>
                    <?php elseif ($rodada['status'] === 'em_andamento'): ?>
                        <?php if ($podeFinalizar): ?>
                            <form method="post" action="<?= e($base) ?>">
                                <?= csrfField() ?>
                                <input type="hidden" name="acao" value="finalizar">
                                <input type="hidden" name="secao" value="rodadas">
                                <input type="hidden" name="rodada_id" value="<?= $rodadaId ?>">
                                <button class="button button-primary" type="submit">Finalizar rodada</button>
                            </form>
                        <?php else: ?>
                            <p class="ops-note">Registre a pontuação de todas as mesas para finalizar a rodada.</p>
                        <?php endif; ?>
                    <?php else: ?>
                        <form method="post" action="<?= e($base) ?>">
                            <?= csrfField() ?>
                            <input type="hidden" name="acao" value="reabrir">
                            <input type="hidden" name="secao" value="rodadas">
                            <input type="hidden" name="rodada_id" value="<?= $rodadaId ?>">
                            <label class="ops-check"><input type="checkbox" name="confirmar" value="1" required> Confirmo reabrir esta rodada</label>
                            <button class="button button-secondary" type="submit">Reabrir rodada</button>
                        </form>
                    <?php endif; ?>
                    <form id="form-excluir-rodada" method="post" action="<?= e($base) ?>">
                        <?= csrfField() ?>
                        <input type="hidden" name="acao" value="excluir_rodada">
                        <input type="hidden" name="secao" value="rodadas">
                        <input type="hidden" name="rodada_id" value="<?= $rodadaId ?>">
                        <button class="button button-secondary" type="submit">Excluir rodada</button>
                    </form>
                </div>
                <div
                    id="round-delete-modal"
                    class="series-choice-modal"
                    hidden
                    aria-hidden="true"
                >
                    <div class="series-choice-backdrop" data-close-round-delete></div>
                    <div
                        class="series-choice-dialog"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="round-delete-title"
                    >
                        <button type="button" class="user-details-close" data-close-round-delete aria-label="Fechar">×</button>
                        <h2 id="round-delete-title">Excluir rodada</h2>
                        <p>As mesas e os resultados da rodada <?= (int) $rodada['numero'] ?> serão apagados. Esta ação não poderá ser desfeita.</p>
                        <div class="series-choice-actions">
                            <button type="button" class="button button-secondary" data-close-round-delete>Cancelar</button>
                            <button type="button" class="button button-primary" id="round-delete-confirm">Excluir</button>
                        </div>
                    </div>
                </div>
                <div
                    id="shuffle-modal"
                    class="series-choice-modal"
                    hidden
                    aria-hidden="true"
                >
                    <div class="series-choice-backdrop" data-close-shuffle></div>
                    <div
                        class="series-choice-dialog"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="shuffle-title"
                    >
                        <button type="button" class="user-details-close" data-close-shuffle aria-label="Fechar">×</button>
                        <h2 id="shuffle-title">Distribuir automaticamente</h2>
                        <p>Os participantes serão embaralhados. Deseja adicionar uma seed à aleatorização?</p>
                        <form id="form-distribuir" method="post" action="<?= e($base) ?>">
                            <?= csrfField() ?>
                            <input type="hidden" name="acao" value="distribuir">
                            <input type="hidden" name="modo" value="automatica">
                            <input type="hidden" name="secao" value="rodadas">
                            <input type="hidden" name="rodada_id" value="<?= $rodadaId ?>">
                            <label class="ops-seed">Seed
                                <input name="seed" maxlength="40" placeholder="Opcional" autocomplete="off">
                            </label>
                            <div class="series-choice-actions">
                                <button type="button" class="button button-secondary" data-close-shuffle>Cancelar</button>
                                <button type="submit" class="button button-secondary" name="usar_seed" value="0" formnovalidate>Sem seed</button>
                                <button type="submit" class="button button-primary" name="usar_seed" value="1">Usar seed</button>
                            </div>
                        </form>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($podeGerenciar && $mesa && $rodada['status'] === 'em_andamento'): ?>
                    <?php
                    $pontosInformados = is_array($pontuacaoInformada['pontuacao'] ?? null)
                        ? $pontuacaoInformada['pontuacao']
                        : null;
                    $palitosInformados = $pontosInformados !== null
                        ? (int) ($pontuacaoInformada['palitos'] ?? 0)
                        : (int) $mesa['palitos_riichi'];
                    ?>
                    <form method="post" action="<?= e($base) ?>" class="ops-result" id="ops-result">
                        <?= csrfField() ?>
                        <input type="hidden" name="acao" value="resultado">
                        <input type="hidden" name="secao" value="rodadas">
                        <input type="hidden" name="rodada_id" value="<?= $rodadaId ?>">
                        <input type="hidden" name="mesa_id" value="<?= (int) $mesa['id'] ?>">
                        <h2><?= $mesa['status'] === 'finalizada' ? 'Editar' : 'Registrar' ?> resultado · Mesa <?= (int) $mesa['numero'] ?></h2>
                        <p class="ops-note" data-esperada="<?= (int) $regras['pontuacao_inicial'] * count($assentos) ?>">
                            Esperado: <?= e(formatarPontuacao((int) $regras['pontuacao_inicial'] * count($assentos))) ?>
                            · Calculado: <span data-calculado>0</span>
                        </p>
                        <?php foreach ($mesa['lugares'] as $lugar): ?>
                            <?php
                            $valorPontuacao = $pontosInformados !== null
                                ? (string) ($pontosInformados[$lugar['assento']] ?? '')
                                : ($lugar['pontuacao'] === null ? '' : (string) (int) $lugar['pontuacao']);
                            ?>
                            <label>
                                <?= e($rotulos[$lugar['assento']] ?? '') ?>
                                · <?= $lugar['nome'] !== '' ? e((string) $lugar['nome']) : 'Livre' ?>
                                <input name="pontuacao[<?= e((string) $lugar['assento']) ?>]" inputmode="numeric" value="<?= e($valorPontuacao) ?>" required>
                            </label>
                        <?php endforeach; ?>
                        <label>Palitos de riichi restantes
                            <select name="palitos_riichi">
                                <?php for ($i = 0; $i <= count($assentos); $i++): ?>
                                    <option value="<?= $i ?>" <?= $palitosInformados === $i ? 'selected' : '' ?>><?= $i ?></option>
                                <?php endfor; ?>
                            </select>
                        </label>
                        <button class="button button-primary" type="submit">Salvar resultado</button>
                    </form>
                <?php endif; ?>

                <?php if ($rodada['sem_mesa'] !== []): ?>
                    <p class="ops-note"><?= count($rodada['sem_mesa']) ?> jogador(es) ainda sem mesa.</p>
                <?php endif; ?>

                <div class="ops-tables">
                    <?php foreach ($rodada['mesas'] as $item): ?>
                        <article class="ops-table">
                            <?php $linhaRepeticoes($item); ?>
                            <header>
                                <strong>Mesa <?= (int) $item['numero'] ?></strong>
                                <span class="ops-pill is-<?= e((string) $item['status']) ?>"><?= e($statusMesa((string) $item['status'])) ?></span>
                            </header>
                            <ul>
                                <?php foreach ($item['lugares'] as $lugar): ?>
                                    <li class="is-seat">
                                        <span class="ops-seat-wind"><?= e($rotulos[$lugar['assento']] ?? '') ?></span>
                                        <?php if ($lugar['nome'] !== ''): ?>
                                            <span class="ops-seat-player">
                                                <strong><?= e((string) $lugar['nome']) ?></strong>
                                                <?php if ($lugar['origem'] === 'convidado'): ?><em class="ops-guest">Convidado</em><?php endif; ?>
                                                <?php if ($lugar['pontuacao'] !== null): ?>
                                                    <small><?= (int) $lugar['colocacao'] ?>º · <?= e(formatarPontuacao((int) $lugar['pontuacao'])) ?></small>
                                                <?php endif; ?>
                                            </span>
                                            <?php if ($podeGerenciar && $rodada['status'] === 'rascunho'): ?>
                                                <?php
                                                $destinos = [];
                                                foreach ($rodada['mesas'] as $outra) {
                                                    if ($outra['partida_id'] !== null) {
                                                        continue;
                                                    }
                                                    $vagas = [];
                                                    foreach ($outra['lugares'] as $vaga) {
                                                        if ((int) ($vaga['id'] ?? 0) === (int) $lugar['id']) {
                                                            continue;
                                                        }
                                                        $vagas[] = $vaga;
                                                    }
                                                    if ($vagas !== []) {
                                                        $destinos[] = ['mesa' => $outra, 'vagas' => $vagas];
                                                    }
                                                }
                                                ?>
                                                <div class="ops-seat-menu">
                                                    <button type="button" class="user-actions-trigger" aria-expanded="false" aria-haspopup="menu" aria-label="Ações de <?= e((string) $lugar['nome']) ?>">
                                                        <span class="user-actions-dots" aria-hidden="true"></span>
                                                    </button>
                                                    <div class="ops-kebab-panel" role="menu" hidden>
                                                        <form method="post" action="<?= e($base) ?>">
                                                            <?= csrfField() ?>
                                                            <input type="hidden" name="acao" value="remover_lugar">
                                                            <input type="hidden" name="secao" value="rodadas">
                                                            <input type="hidden" name="rodada_id" value="<?= $rodadaId ?>">
                                                            <input type="hidden" name="lugar_id" value="<?= (int) $lugar['id'] ?>">
                                                            <button class="user-actions-item" type="submit" role="menuitem">Tirar</button>
                                                        </form>
                                                        <?php if ($destinos !== []): ?>
                                                            <div class="ops-flyout">
                                                                <button type="button" class="user-actions-item ops-flyout-trigger" aria-expanded="false">
                                                                    Mover para
                                                                    <span aria-hidden="true">›</span>
                                                                </button>
                                                                <div class="ops-flyout-panel" hidden>
                                                                    <?php foreach ($destinos as $destino): ?>
                                                                        <div class="ops-flyout">
                                                                            <button type="button" class="user-actions-item ops-flyout-trigger" aria-expanded="false">
                                                                                Mesa <?= (int) $destino['mesa']['numero'] ?>
                                                                                <span aria-hidden="true">›</span>
                                                                            </button>
                                                                            <div class="ops-flyout-panel" hidden>
                                                                                <?php foreach ($destino['vagas'] as $vaga): ?>
                                                                                    <form method="post" action="<?= e($base) ?>">
                                                                                        <?= csrfField() ?>
                                                                                        <input type="hidden" name="acao" value="mover">
                                                                                        <input type="hidden" name="secao" value="rodadas">
                                                                                        <input type="hidden" name="rodada_id" value="<?= $rodadaId ?>">
                                                                                        <input type="hidden" name="lugar_id" value="<?= (int) $lugar['id'] ?>">
                                                                                        <input type="hidden" name="mesa_id" value="<?= (int) $destino['mesa']['id'] ?>">
                                                                                        <input type="hidden" name="assento" value="<?= e((string) $vaga['assento']) ?>">
                                                                                        <button class="user-actions-item" type="submit" role="menuitem">
                                                                                            <?= e($rotulos[$vaga['assento']] ?? '') ?><?= $vaga['nome'] !== '' ? ' · ' . e((string) $vaga['nome']) : '' ?>
                                                                                        </button>
                                                                                    </form>
                                                                                <?php endforeach; ?>
                                                                            </div>
                                                                        </div>
                                                                    <?php endforeach; ?>
                                                                </div>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        <?php elseif ($podeGerenciar && $rodada['status'] === 'rascunho'): ?>
                                            <form method="post" action="<?= e($base) ?>" class="ops-move">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="acao" value="lugar">
                                                <input type="hidden" name="secao" value="rodadas">
                                                <input type="hidden" name="rodada_id" value="<?= $rodadaId ?>">
                                                <input type="hidden" name="mesa_id" value="<?= (int) $item['id'] ?>">
                                                <input type="hidden" name="assento" value="<?= e((string) $lugar['assento']) ?>">
                                                <select name="jogador" required>
                                                    <option value="">Adicionar jogador</option>
                                                    <?php foreach ($rodada['sem_mesa'] as $pessoa): ?>
                                                        <option value="<?= e((string) $pessoa['chave']) ?>"><?= e((string) $pessoa['nome']) ?><?= $pessoa['origem'] === 'convidado' ? ' (convidado)' : '' ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="submit">Colocar</button>
                                            </form>
                                        <?php else: ?>
                                            <span>Livre</span>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if ($podeGerenciar && ($rodada['status'] === 'em_andamento' || $rodada['status'] === 'rascunho')): ?>
                            <div class="ops-actions">
                                <?php if ($rodada['status'] === 'em_andamento'): ?>
                                    <a class="button button-primary" href="<?= e($link('rodadas', ['rodada' => $rodadaId, 'mesa' => (int) $item['id']])) ?>"><?= $item['status'] === 'finalizada' ? 'Editar resultado' : 'Registrar resultado' ?></a>
                                <?php endif; ?>
                                <?php if ($rodada['status'] === 'rascunho'): ?>
                                    <form method="post" action="<?= e($base) ?>">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="acao" value="remover_mesa">
                                        <input type="hidden" name="secao" value="rodadas">
                                        <input type="hidden" name="rodada_id" value="<?= $rodadaId ?>">
                                        <input type="hidden" name="mesa_id" value="<?= (int) $item['id'] ?>">
                                        <button class="button button-secondary" type="submit">Remover mesa</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="event-participants-empty">Crie a primeira rodada para montar as mesas.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($secaoAtual === 'classificacao'): ?>
        <section class="ops-block">
            <form method="get" action="<?= e($base) ?>" class="ops-inline">
                <input type="hidden" name="secao" value="classificacao">
                <label>Rodada
                    <select name="rodada_classificacao" onchange="this.form.submit()">
                        <option value="0">Classificação geral</option>
                        <?php foreach ($rodadas as $item): ?>
                            <option value="<?= (int) $item['id'] ?>" <?= (int) ($rodadaFiltro ?? 0) === (int) $item['id'] ? 'selected' : '' ?>>Rodada <?= (int) $item['numero'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </form>
            <div class="table-wrap">
                <table class="data-table ops-standings">
                    <thead>
                        <tr>
                            <th>Pos.</th>
                            <th>Jogador</th>
                            <th>Jogos</th>
                            <th>1º</th>
                            <th>2º</th>
                            <th>3º</th>
                            <th>4º</th>
                            <th>Bruta</th>
                            <th>UMA</th>
                            <th>OKA</th>
                            <th>Competitiva</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($classificacao as $linha): ?>
                            <?php if ((int) ($rodadaFiltro ?? 0) > 0 && (int) $linha['partidas'] === 0) continue; ?>
                            <tr>
                                <td><?= (int) $linha['posicao'] ?>º</td>
                                <td>
                                    <a href="<?= e($link('classificacao', ['jogador' => $linha['chave'], 'rodada_classificacao' => (int) ($rodadaFiltro ?? 0) ?: null])) ?>"><?= e((string) $linha['nome']) ?></a>
                                    <?php if ($linha['origem'] === 'convidado'): ?><em class="ops-guest">Convidado</em><?php else: ?><em class="ops-member">Membro</em><?php endif; ?>
                                </td>
                                <td><?= (int) $linha['partidas'] ?></td>
                                <td><?= (int) $linha['primeiros'] ?></td>
                                <td><?= (int) $linha['segundos'] ?></td>
                                <td><?= (int) $linha['terceiros'] ?></td>
                                <td><?= (int) $regras['jogadores_por_mesa'] === 4 ? (int) $linha['quartos'] : '—' ?></td>
                                <td><?= e(formatarPontuacaoMilhar((int) $linha['bruta'])) ?></td>
                                <td><?= e(formatarPontuacaoMilhar((int) $linha['uma'])) ?></td>
                                <td><?= e(formatarPontuacaoMilhar((int) $linha['oka'])) ?></td>
                                <td><?= e(formatarPontuacaoMilhar((int) $linha['competitiva'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (($jogador ?? '') !== ''): ?>
                <h2>Histórico do jogador</h2>
                <?php if ($historicoJogador === []): ?>
                    <p class="event-participants-empty">Este jogador ainda não tem resultados.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table ops-history">
                            <thead>
                                <tr><th>Rodada</th><th>Mesa</th><th>Posição</th><th>Lugar</th><th>Bruta</th><th>UMA</th><th>OKA</th><th>Competitiva</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($historicoJogador as $linha): ?>
                                    <tr>
                                        <td><?= (int) $linha['rodada'] ?></td>
                                        <td><?= (int) $linha['mesa'] ?></td>
                                        <td><?= e((string) $linha['assento_rotulo']) ?></td>
                                        <td><?= (int) $linha['colocacao'] ?>º</td>
                                        <td><?= e(formatarPontuacaoMilhar((int) $linha['pontuacao'])) ?></td>
                                        <td><?= e(formatarPontuacaoMilhar((int) $linha['uma'])) ?></td>
                                        <td><?= e(formatarPontuacaoMilhar((int) $linha['oka'])) ?></td>
                                        <td><?= e(formatarPontuacaoMilhar((int) $linha['pontuacao_competitiva'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($secaoAtual === 'regras'): ?>
        <section class="ops-block">
            <?php if ($podeGerenciar): ?>
            <p class="ops-note">Ao salvar, as partidas já registradas e a classificação passam a usar estas regras.</p>
            <?php endif; ?>
            <?php if (!empty($regras['usando_padrao'])): ?>
                <p class="ops-note">Ainda não há uma configuração salva. Os valores abaixo são o padrão Riichi do clube<?= $podeGerenciar ? ' e podem ser alterados' : '' ?>.</p>
            <?php endif; ?>
            <?php if ($podeGerenciar): ?>
            <form method="post" action="<?= e($base) ?>" class="ops-rules">
                <?= csrfField() ?>
                <input type="hidden" name="acao" value="regras">
                <input type="hidden" name="secao" value="regras">
                <label>Pontuação inicial<input name="pontuacao_inicial" inputmode="numeric" value="<?= (int) $regras['pontuacao_inicial'] ?>" required></label>
                <label>Pontuação de retorno<input name="pontuacao_retorno" inputmode="numeric" value="<?= (int) $regras['pontuacao_retorno'] ?>" required></label>
                <label>OKA do 1º lugar<input name="oka" inputmode="numeric" value="<?= (int) $regras['oka'] ?>" required></label>
                <?php if (empty($regras['modalidade_fixa'])): ?>
                    <label>Jogadores por mesa
                        <select name="jogadores_por_mesa">
                            <option value="4" <?= (int) $regras['jogadores_por_mesa'] === 4 ? 'selected' : '' ?>>4</option>
                            <option value="3" <?= (int) $regras['jogadores_por_mesa'] === 3 ? 'selected' : '' ?>>3</option>
                        </select>
                    </label>
                <?php else: ?>
                    <p>Jogadores por mesa: <?= (int) $regras['jogadores_por_mesa'] ?>, conforme a modalidade do torneio.</p>
                <?php endif; ?>
                <fieldset>
                    <legend>UMA por colocação</legend>
                    <?php for ($i = 0; $i < 4; $i++): ?>
                        <label <?= $i >= (int) $regras['jogadores_por_mesa'] ? 'hidden' : '' ?>>
                            <?= $i + 1 ?>º lugar
                            <input name="uma[<?= $i ?>]" inputmode="numeric" value="<?= (int) ($regras['uma'][$i] ?? 0) ?>">
                        </label>
                    <?php endfor; ?>
                </fieldset>
                <p>Desempate: maior pontuação. Empate divide a UMA das posições e a OKA entre os primeiros.</p>
                <label class="ops-check"><input type="checkbox" name="confirmar" value="1"> Confirmo recalcular os resultados já registrados</label>
                <button class="button button-primary" type="submit">Salvar regras</button>
            </form>
            <?php else: ?>
                <dl class="ops-rules">
                    <div><dt>Pontuação inicial</dt><dd><?= e(formatarPontuacao((int) $regras['pontuacao_inicial'])) ?></dd></div>
                    <div><dt>Pontuação de retorno</dt><dd><?= e(formatarPontuacao((int) $regras['pontuacao_retorno'])) ?></dd></div>
                    <div><dt>OKA do 1º lugar</dt><dd><?= e(formatarPontuacao((int) $regras['oka'])) ?></dd></div>
                    <div><dt>Jogadores por mesa</dt><dd><?= (int) $regras['jogadores_por_mesa'] ?></dd></div>
                    <div><dt>UMA</dt><dd><?php
                        $umas = [];
                        for ($i = 0; $i < (int) $regras['jogadores_por_mesa']; $i++) {
                            $umas[] = ($i + 1) . 'º ' . formatarPontuacao((int) ($regras['uma'][$i] ?? 0));
                        }
                        echo e(implode(' · ', $umas));
                    ?></dd></div>
                </dl>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</section>

<div
    id="repeats-modal"
    class="series-choice-modal"
    hidden
    aria-hidden="true"
>
    <div class="series-choice-backdrop" data-close-repeats></div>
    <div
        class="series-choice-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="repeats-title"
    >
        <button type="button" class="user-details-close" data-close-repeats aria-label="Fechar">×</button>
        <h2 id="repeats-title">Repetições de oponentes</h2>
        <p id="repeats-mesa"></p>
        <p id="repeats-empty" hidden>Nenhum oponente se repetiu nesta mesa.</p>
        <ul id="repeats-list" class="ops-repeat-list"></ul>
        <div class="series-choice-actions">
            <button type="button" class="button button-secondary" data-close-repeats>Fechar</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const formAdicionar = document.getElementById('form-adicionar-participante');
    const dadosEscolhas = document.getElementById('participantes-escolhas');
    if (formAdicionar && dadosEscolhas) {
        let escolhas = [];
        try {
            escolhas = JSON.parse(dadosEscolhas.textContent || '[]');
        } catch (erro) {
            escolhas = [];
        }
        const busca = formAdicionar.querySelector('[data-search]');
        const consulta = busca.querySelector('[data-query]');
        const campo = busca.querySelector('[data-query-wrap]');
        const escolhido = busca.querySelector('[data-picked]');
        const rotuloEscolhido = busca.querySelector('[data-picked-label]');
        const jogador = busca.querySelector('[data-player]');
        const resultados = busca.querySelector('[data-results]');
        const convidado = formAdicionar.querySelector('[data-guest]');
        const nomeConvidado = formAdicionar.querySelector('[data-guest-name]');
        const botaoConvidado = formAdicionar.querySelector('[data-use-guest]');
        const erroAdicionar = formAdicionar.querySelector('[data-add-error]');

        function dobrar(valor) {
            return (valor || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        }

        function rotulo(pessoa) {
            return pessoa.name ? pessoa.username + ' (' + pessoa.name + ')' : pessoa.username;
        }

        function fecharResultados() {
            resultados.hidden = true;
            resultados.innerHTML = '';
        }

        function mostrarErro(texto) {
            erroAdicionar.hidden = texto === '';
            erroAdicionar.textContent = texto;
        }

        function escolher(valor, texto, ehConvidado) {
            jogador.value = valor;
            rotuloEscolhido.textContent = texto;
            escolhido.hidden = false;
            campo.hidden = true;
            consulta.value = '';
            botaoConvidado.hidden = true;
            convidado.hidden = !ehConvidado;
            nomeConvidado.required = ehConvidado;
            if (!ehConvidado) {
                nomeConvidado.value = '';
            }
            mostrarErro('');
            fecharResultados();
            if (ehConvidado) {
                nomeConvidado.focus();
            }
        }

        function limparEscolha() {
            jogador.value = '';
            escolhido.hidden = true;
            campo.hidden = false;
            botaoConvidado.hidden = false;
            convidado.hidden = true;
            nomeConvidado.required = false;
            nomeConvidado.value = '';
            mostrarErro('');
            consulta.focus();
        }

        function pintar() {
            const termo = dobrar(consulta.value.trim());
            resultados.innerHTML = '';
            if (termo === '') {
                resultados.hidden = true;
                return;
            }
            const encontrados = escolhas.filter(function (pessoa) {
                return dobrar(pessoa.username).indexOf(termo) !== -1 || dobrar(pessoa.name).indexOf(termo) !== -1;
            }).sort(function (a, b) {
                function peso(pessoa) {
                    const apelido = dobrar(pessoa.username);
                    const nome = dobrar(pessoa.name);
                    if (apelido === termo || nome === termo) {
                        return 0;
                    }
                    if (apelido.indexOf(termo) === 0 || nome.indexOf(termo) === 0) {
                        return 1;
                    }
                    return 2;
                }
                return peso(a) - peso(b);
            });
            if (encontrados.length === 0) {
                const vazio = document.createElement('li');
                vazio.className = 'match-player-empty';
                vazio.textContent = 'Nenhum jogador encontrado.';
                resultados.appendChild(vazio);
            } else {
                encontrados.forEach(function (pessoa, indice) {
                    const item = document.createElement('li');
                    const botao = document.createElement('button');
                    botao.type = 'button';
                    botao.textContent = rotulo(pessoa);
                    botao.dataset.playerId = String(pessoa.id);
                    if (indice === 0) {
                        botao.className = 'is-active';
                    }
                    botao.addEventListener('click', function () {
                        escolher(String(pessoa.id), rotulo(pessoa), false);
                    });
                    item.appendChild(botao);
                    resultados.appendChild(item);
                });
            }
            resultados.hidden = false;
        }

        consulta.addEventListener('input', function () {
            mostrarErro('');
            pintar();
        });
        consulta.addEventListener('focus', pintar);
        consulta.addEventListener('keydown', function (evento) {
            const botoes = Array.prototype.slice.call(resultados.querySelectorAll('button'));
            if (evento.key === 'ArrowDown' || evento.key === 'ArrowUp') {
                if (botoes.length === 0) {
                    return;
                }
                evento.preventDefault();
                const atual = resultados.querySelector('button.is-active');
                let indice = botoes.indexOf(atual) + (evento.key === 'ArrowDown' ? 1 : -1);
                if (indice < 0) {
                    indice = botoes.length - 1;
                }
                if (indice >= botoes.length) {
                    indice = 0;
                }
                botoes.forEach(function (botao) {
                    botao.classList.remove('is-active');
                });
                botoes[indice].classList.add('is-active');
                botoes[indice].scrollIntoView({ block: 'nearest' });
                return;
            }
            if (evento.key === 'Escape') {
                fecharResultados();
                return;
            }
            if (evento.key !== 'Enter' || dobrar(consulta.value.trim()) === '') {
                return;
            }
            const ativo = resultados.querySelector('button.is-active');
            if (!ativo) {
                return;
            }
            evento.preventDefault();
            const pessoa = escolhas.filter(function (item) {
                return String(item.id) === ativo.dataset.playerId;
            })[0];
            if (pessoa) {
                escolher(String(pessoa.id), rotulo(pessoa), false);
            }
        });
        busca.querySelector('[data-clear]').addEventListener('click', limparEscolha);
        botaoConvidado.addEventListener('click', function () {
            escolher('convidado', 'Convidado', true);
        });
        document.addEventListener('click', function (evento) {
            if (!busca.contains(evento.target)) {
                fecharResultados();
            }
        });
        formAdicionar.addEventListener('submit', function (evento) {
            if (jogador.value === '') {
                evento.preventDefault();
                mostrarErro('Escolha um participante ou um convidado.');
                consulta.focus();
                return;
            }
            if (jogador.value === 'convidado' && nomeConvidado.value.trim().length < 2) {
                evento.preventDefault();
                mostrarErro('Informe o nome do convidado.');
                nomeConvidado.focus();
            }
        });
    }

    const menuParticipante = document.getElementById('ops-participant-menu');
    const formPresenca = document.getElementById('ops-presenca-form');
    const formSuplente = document.getElementById('ops-suplente-form');
    const formRemover = document.getElementById('ops-remover-form');
    if (menuParticipante && formPresenca && formSuplente && formRemover) {
        const botaoPresenca = formPresenca.querySelector('button');
        const botaoSuplente = formSuplente.querySelector('button');
        const botaoRemover = formRemover.querySelector('button');
        const botaoSubstituir = document.getElementById('ops-substituir-botao');
        const modalSubstituir = document.getElementById('ops-substituir-modal');
        const formSubstituir = document.getElementById('ops-substituir-form');
        const opcoesSubstituir = document.getElementById('ops-substituir-opcoes');
        const textoSubstituir = document.getElementById('ops-substituir-texto');
        const vazioSubstituir = document.getElementById('ops-substituir-vazio');
        const acaoPresenca = formPresenca.querySelector('[name="acao"]');
        const acaoSuplente = formSuplente.querySelector('[name="acao"]');
        let ausentes = [];
        try {
            ausentes = JSON.parse(document.getElementById('ops-ausentes').textContent || '[]');
        } catch (erro) {
            ausentes = [];
        }
        let gatilhoAtivo = null;

        function fecharSubstituicao() {
            if (!modalSubstituir) {
                return;
            }
            modalSubstituir.hidden = true;
            modalSubstituir.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('series-choice-open');
        }

        function abrirSubstituicao(gatilho) {
            if (!modalSubstituir || !formSubstituir || !opcoesSubstituir) {
                return;
            }
            const chave = gatilho.dataset.chave || '';
            const atual = gatilho.dataset.substitui || '';
            const nome = gatilho.getAttribute('aria-label') || 'Suplente';
            formSubstituir.querySelector('[name="chave"]').value = chave;
            textoSubstituir.textContent = nome.replace(/^Ações de /, '') + ' substitui:';
            opcoesSubstituir.innerHTML = '';
            const disponiveis = ausentes.filter(function (pessoa) {
                return pessoa.substituto === '' || pessoa.substituto === chave;
            });
            const nenhum = document.createElement('label');
            nenhum.innerHTML = '<input type="radio" name="ausente_chave" value=""> Nenhum';
            if (atual === '') {
                nenhum.querySelector('input').checked = true;
            }
            opcoesSubstituir.appendChild(nenhum);
            disponiveis.forEach(function (pessoa) {
                const item = document.createElement('label');
                const campo = document.createElement('input');
                campo.type = 'radio';
                campo.name = 'ausente_chave';
                campo.value = pessoa.chave;
                campo.checked = pessoa.chave === atual;
                item.appendChild(campo);
                item.appendChild(document.createTextNode(' ' + pessoa.nome));
                opcoesSubstituir.appendChild(item);
            });
            vazioSubstituir.hidden = disponiveis.length > 0;
            modalSubstituir.hidden = false;
            modalSubstituir.setAttribute('aria-hidden', 'false');
            document.body.classList.add('series-choice-open');
        }

        function fecharAcoes() {
            menuParticipante.hidden = true;
            if (gatilhoAtivo) {
                gatilhoAtivo.setAttribute('aria-expanded', 'false');
                gatilhoAtivo = null;
            }
        }

        function abrirAcoes(gatilho) {
            const chave = gatilho.dataset.chave || '';
            const ausente = gatilho.dataset.ausente === '1';
            const suplente = gatilho.dataset.suplente === '1';
            const bloqueado = gatilho.dataset.emJogo === '1' || Number(gatilho.dataset.partidas || '0') > 0;
            const temVaga = menuParticipante.dataset.vaga === '1';
            [formPresenca, formSuplente, formRemover].forEach(function (formulario) {
                formulario.querySelector('[name="chave"]').value = chave;
            });
            acaoPresenca.value = ausente ? 'presenca' : 'ausente';
            botaoPresenca.textContent = ausente ? 'Registrar presença' : 'Registrar ausência';
            botaoPresenca.disabled = !ausente && bloqueado;
            acaoSuplente.value = suplente ? 'promover' : 'suplente';
            botaoSuplente.textContent = suplente ? 'Remover suplente' : 'Tornar suplente';
            const jaJogou = Number(gatilho.dataset.partidas || '0') > 0;
            botaoSuplente.disabled = suplente ? (!temVaga && !jaJogou) : gatilho.dataset.emJogo === '1';
            botaoRemover.disabled = bloqueado;
            if (botaoSubstituir) {
                botaoSubstituir.hidden = !suplente;
                const substituindo = gatilho.dataset.substituiNome || '';
                botaoSubstituir.textContent = substituindo !== '' ? 'Substituindo ' + substituindo : 'Substituindo';
            }

            if (gatilhoAtivo && gatilhoAtivo !== gatilho) {
                gatilhoAtivo.setAttribute('aria-expanded', 'false');
            }
            menuParticipante.hidden = false;
            const rect = gatilho.getBoundingClientRect();
            const largura = menuParticipante.offsetWidth;
            const altura = menuParticipante.offsetHeight;
            let esquerda = rect.right - largura;
            let topo = rect.bottom + 6;
            if (esquerda < 8) {
                esquerda = 8;
            }
            if (esquerda + largura > window.innerWidth - 8) {
                esquerda = window.innerWidth - 8 - largura;
            }
            if (topo + altura > window.innerHeight - 8) {
                topo = Math.max(8, rect.top - altura - 6);
            }
            menuParticipante.style.left = esquerda + 'px';
            menuParticipante.style.top = topo + 'px';
            gatilhoAtivo = gatilho;
            gatilho.setAttribute('aria-expanded', 'true');
        }

        if (botaoSubstituir) {
            botaoSubstituir.addEventListener('click', function () {
                if (!gatilhoAtivo) {
                    return;
                }
                const gatilho = gatilhoAtivo;
                fecharAcoes();
                abrirSubstituicao(gatilho);
            });
        }
        if (modalSubstituir) {
            modalSubstituir.querySelectorAll('[data-close-substituir]').forEach(function (elemento) {
                elemento.addEventListener('click', fecharSubstituicao);
            });
            document.addEventListener('keydown', function (evento) {
                if (evento.key === 'Escape' && !modalSubstituir.hidden) {
                    fecharSubstituicao();
                }
            });
        }

        document.querySelectorAll('.ops-person-actions').forEach(function (gatilho) {
            gatilho.addEventListener('click', function (evento) {
                evento.stopPropagation();
                if (gatilhoAtivo === gatilho && !menuParticipante.hidden) {
                    fecharAcoes();
                    return;
                }
                abrirAcoes(gatilho);
            });
        });
        document.addEventListener('click', function (evento) {
            if (menuParticipante.hidden || evento.target.closest('#ops-participant-menu') || evento.target.closest('.ops-person-actions')) {
                return;
            }
            fecharAcoes();
        });
        document.addEventListener('keydown', function (evento) {
            if (evento.key === 'Escape') {
                fecharAcoes();
            }
        });
        window.addEventListener('resize', fecharAcoes);
        window.addEventListener('scroll', fecharAcoes, true);
    }

    const formExcluir = document.getElementById('form-excluir-rodada');
    const deleteModal = document.getElementById('round-delete-modal');
    if (formExcluir && deleteModal) {
        function abrirExclusao() {
            deleteModal.hidden = false;
            deleteModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('series-choice-open');
            const confirmar = document.getElementById('round-delete-confirm');
            if (confirmar) {
                confirmar.focus();
            }
        }

        function fecharExclusao() {
            deleteModal.hidden = true;
            deleteModal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('series-choice-open');
        }

        formExcluir.addEventListener('submit', function (evento) {
            evento.preventDefault();
            abrirExclusao();
        });
        const confirmar = document.getElementById('round-delete-confirm');
        if (confirmar) {
            confirmar.addEventListener('click', function () {
                fecharExclusao();
                formExcluir.submit();
            });
        }
        deleteModal.querySelectorAll('[data-close-round-delete]').forEach(function (elemento) {
            elemento.addEventListener('click', fecharExclusao);
        });
        document.addEventListener('keydown', function (evento) {
            if (evento.key === 'Escape' && !deleteModal.hidden) {
                fecharExclusao();
            }
        });
    }

    const abrirDistribuicao = document.getElementById('abrir-distribuicao');
    const shuffleModal = document.getElementById('shuffle-modal');
    const formDistribuir = document.getElementById('form-distribuir');
    if (abrirDistribuicao && shuffleModal && formDistribuir) {
        const campoSeed = formDistribuir.querySelector('[name="seed"]');

        function abrirEmbaralhamento() {
            shuffleModal.hidden = false;
            shuffleModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('series-choice-open');
            if (campoSeed) {
                campoSeed.focus();
            }
        }

        function fecharEmbaralhamento() {
            shuffleModal.hidden = true;
            shuffleModal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('series-choice-open');
            if (campoSeed) {
                campoSeed.setCustomValidity('');
            }
        }

        abrirDistribuicao.addEventListener('click', abrirEmbaralhamento);
        shuffleModal.querySelectorAll('[data-close-shuffle]').forEach(function (elemento) {
            elemento.addEventListener('click', fecharEmbaralhamento);
        });
        if (campoSeed) {
            campoSeed.addEventListener('input', function () {
                campoSeed.setCustomValidity('');
            });
        }
        formDistribuir.querySelector('[name="usar_seed"][value="0"]').addEventListener('click', function () {
            if (campoSeed) {
                campoSeed.setCustomValidity('');
            }
        });
        formDistribuir.addEventListener('submit', function (evento) {
            const usarSeed = evento.submitter && evento.submitter.name === 'usar_seed' && evento.submitter.value === '1';
            if (!usarSeed || !campoSeed) {
                return;
            }
            if (campoSeed.value.trim() !== '') {
                campoSeed.setCustomValidity('');
                return;
            }
            evento.preventDefault();
            campoSeed.setCustomValidity('Informe a seed.');
            campoSeed.reportValidity();
        });
        document.addEventListener('keydown', function (evento) {
            if (evento.key === 'Escape' && !shuffleModal.hidden) {
                fecharEmbaralhamento();
            }
        });
    }

    function fecharMenus(exceto) {
        document.querySelectorAll('.ops-kebab-panel, .ops-flyout-panel').forEach(function (painel) {
            if (exceto && (painel === exceto || painel.contains(exceto))) {
                return;
            }
            painel.hidden = true;
        });
        document.querySelectorAll('.ops-seat-menu .user-actions-trigger, .ops-flyout-trigger').forEach(function (botao) {
            if (exceto && botao.parentElement && botao.parentElement.contains(exceto)) {
                return;
            }
            botao.setAttribute('aria-expanded', 'false');
        });
    }

    function abrirPainel(botao, painel) {
        const reto = botao.getBoundingClientRect();
        painel.hidden = false;
        painel.classList.remove('is-left');
        if (reto.right + painel.offsetWidth + 12 > window.innerWidth) {
            painel.classList.add('is-left');
        }
        botao.setAttribute('aria-expanded', 'true');
    }

    document.querySelectorAll('.ops-seat-menu > .user-actions-trigger').forEach(function (botao) {
        botao.addEventListener('click', function (evento) {
            evento.stopPropagation();
            const painel = botao.parentElement.querySelector('.ops-kebab-panel');
            const aberto = painel.hidden;
            fecharMenus();
            if (aberto) {
                painel.hidden = false;
                botao.setAttribute('aria-expanded', 'true');
            }
        });
    });

    document.querySelectorAll('.ops-flyout-trigger').forEach(function (botao) {
        botao.addEventListener('click', function (evento) {
            evento.stopPropagation();
            const painel = botao.parentElement.querySelector('.ops-flyout-panel');
            const aberto = painel.hidden;
            botao.parentElement.parentElement.querySelectorAll(':scope > .ops-flyout > .ops-flyout-panel').forEach(function (outro) {
                if (outro !== painel) {
                    outro.hidden = true;
                    outro.parentElement.querySelector('.ops-flyout-trigger').setAttribute('aria-expanded', 'false');
                }
            });
            if (!aberto) {
                painel.hidden = true;
                botao.setAttribute('aria-expanded', 'false');
                return;
            }
            abrirPainel(botao, painel);
        });
    });

    document.querySelectorAll('.ops-kebab-panel, .ops-flyout-panel').forEach(function (painel) {
        painel.addEventListener('click', function (evento) {
            evento.stopPropagation();
        });
    });

    document.addEventListener('click', function () {
        fecharMenus();
    });

    const repeatsModal = document.getElementById('repeats-modal');
    if (repeatsModal) {
        const repeatsMesa = document.getElementById('repeats-mesa');
        const repeatsEmpty = document.getElementById('repeats-empty');
        const repeatsList = document.getElementById('repeats-list');

        function textoOcorrencias(ocorrencias) {
            const partes = [];
            ocorrencias.forEach(function (item) {
                if (!item || item.mesa == null || item.rodada == null) {
                    return;
                }
                partes.push('na mesa ' + item.mesa + ' da rodada ' + item.rodada);
            });
            if (partes.length === 0) {
                return '';
            }
            if (partes.length === 1) {
                return partes[0];
            }
            const ultima = partes.pop();
            return partes.join(', ') + ' e ' + ultima;
        }

        function abrirRepeticoes(botao) {
            let encontros = [];
            try {
                encontros = JSON.parse(botao.getAttribute('data-encontros') || '[]');
            } catch (erro) {
                encontros = [];
            }
            if (!Array.isArray(encontros)) {
                encontros = [];
            }
            repeatsMesa.textContent = 'Mesa ' + (botao.getAttribute('data-mesa') || '');
            repeatsList.replaceChildren();
            encontros.forEach(function (encontro) {
                const item = document.createElement('li');
                const vezes = Number(encontro.vezes) || 0;
                const quando = textoOcorrencias(Array.isArray(encontro.ocorrencias) ? encontro.ocorrencias : []);
                let detalhe = (encontro.a || '') + ' e ' + (encontro.b || '');
                if (vezes > 1) {
                    detalhe += ' — ' + vezes + ' vezes';
                    if (quando !== '') {
                        detalhe += ', ' + quando;
                    }
                } else if (quando !== '') {
                    detalhe += ' — ' + quando;
                }
                item.textContent = detalhe;
                repeatsList.appendChild(item);
            });
            repeatsEmpty.hidden = encontros.length > 0;
            repeatsList.hidden = encontros.length === 0;
            repeatsModal.hidden = false;
            repeatsModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('series-choice-open');
            const fechar = repeatsModal.querySelector('.series-choice-actions .button');
            if (fechar) {
                fechar.focus();
            }
        }

        function fecharRepeticoes() {
            repeatsModal.hidden = true;
            repeatsModal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('series-choice-open');
        }

        document.querySelectorAll('.ops-repeats-help').forEach(function (botao) {
            botao.addEventListener('click', function () {
                abrirRepeticoes(botao);
            });
        });
        repeatsModal.querySelectorAll('[data-close-repeats]').forEach(function (elemento) {
            elemento.addEventListener('click', fecharRepeticoes);
        });
        document.addEventListener('keydown', function (evento) {
            if (evento.key === 'Escape' && !repeatsModal.hidden) {
                fecharRepeticoes();
            }
        });
    }

    const formulario = document.getElementById('ops-result');
    if (!formulario) {
        return;
    }
    const esperado = Number(formulario.querySelector('[data-esperada]')?.dataset.esperada || 0);
    const calculado = formulario.querySelector('[data-calculado]');
    const palitos = formulario.querySelector('[name="palitos_riichi"]');
    function atualizar() {
        let soma = Number(palitos.value || 0) * 1000;
        formulario.querySelectorAll('input[name^="pontuacao"]').forEach(function (campo) {
            const valor = Number(campo.value);
            if (!Number.isNaN(valor)) {
                soma += valor;
            }
        });
        if (calculado) {
            calculado.textContent = soma.toLocaleString('pt-BR');
            calculado.closest('p').classList.toggle('is-invalid', soma !== esperado);
        }
    }
    formulario.addEventListener('input', atualizar);
    atualizar();
});
</script>
