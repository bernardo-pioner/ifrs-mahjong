<?php
/** @var array<string, mixed> $evento */
/** @var array{limite: ?int, taxa: float, premiacao: list<string>} $details */
/** @var list<array<string, mixed>> $partidas */

$formatarData = static function (?string $data): string {
    if (!$data) {
        return 'Data a definir';
    }

    try {
        return (new DateTimeImmutable($data))->format('d/m/Y · H:i');
    } catch (Exception) {
        return $data;
    }
};

$diasEvento = is_array($evento['dias'] ?? null) ? $evento['dias'] : [];
$linhasDias = [];
foreach ($diasEvento as $indice => $dia) {
    if (!is_array($dia)) {
        continue;
    }
    $dataDia = formatEventDayDate(isset($dia['data_inicio']) ? (string) $dia['data_inicio'] : null);
    if ($dataDia === '') {
        continue;
    }
    $linhasDias[] = 'Dia ' . ($indice + 1) . ': ' . $dataDia;
}

$premiacao = is_array($details['premiacao'] ?? null) ? $details['premiacao'] : [];
$taxa = (float) ($details['taxa'] ?? 0);
$limite = $details['limite'] ?? null;
$pontuacaoPorJogador = [];
foreach ($partidas as $partida) {
    $jogadores = is_array($partida['jogadores'] ?? null) ? $partida['jogadores'] : [];
    foreach ($jogadores as $jogador) {
        if (!is_array($jogador)) {
            continue;
        }
        $nome = trim((string) ($jogador['nome'] ?? ''));
        if ($nome === '') {
            continue;
        }
        $pontuacaoPorJogador[$nome] = ($pontuacaoPorJogador[$nome] ?? 0) + (int) ($jogador['pontuacao'] ?? 0);
    }
}
arsort($pontuacaoPorJogador);
?>

<section class="event-form-page event-show-page">
    <header class="event-form-header">
        <a class="page-back" href="/torneios">← Voltar para torneios</a>
    </header>

    <article class="event-form-card">
        <h1><?= e((string) $evento['titulo']) ?></h1>

        <div class="event-details">
            <?php if (count($linhasDias) > 1): ?>
                <div class="event-detail">
                    <span>
                        <strong>Datas:</strong>
                        <span class="event-day-list">
                            <?php foreach ($linhasDias as $linhaDia): ?>
                                <span><?= e($linhaDia) ?></span>
                            <?php endforeach; ?>
                        </span>
                    </span>
                </div>
            <?php else: ?>
                <div class="event-detail">
                    <span><strong>Data:</strong> <?= e($formatarData($evento['data_inicio'] ?? null)) ?></span>
                </div>
            <?php endif; ?>

            <?php if (!empty($evento['local'])): ?>
                <div class="event-detail">
                    <span><strong>Local:</strong> <?= e((string) $evento['local']) ?></span>
                </div>
            <?php endif; ?>

            <?php $modalidade = trim((string) ($evento['modalidade'] ?? '')); ?>
            <?php if ($modalidade !== ''): ?>
                <div class="event-detail">
                    <span><strong>Modalidade:</strong> <?= e(eventModalidadeLabel($modalidade)) ?></span>
                </div>
            <?php endif; ?>

            <div class="event-detail">
                <span><strong>Organizador:</strong> <?= e((string) ($evento['organizador'] ?? 'Clube de Mahjong')) ?></span>
            </div>

            <?php if ($limite !== null): ?>
                <div class="event-detail">
                    <span><strong>Vagas:</strong> <?= (int) $limite ?></span>
                </div>
            <?php endif; ?>

            <?php if ($taxa > 0): ?>
                <div class="event-detail">
                    <span><strong>Taxa:</strong> R$ <?= e(number_format($taxa, 2, ',', '.')) ?></span>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($evento['descricao'])): ?>
            <div class="event-form-divider"></div>
            <div class="form-field">
                <div class="event-description"><?= formatEventDescription((string) $evento['descricao']) ?></div>
            </div>
        <?php endif; ?>

        <?php if ($premiacao !== []): ?>
            <div class="form-field event-premiacao-show">
                <h2>Premiação</h2>
                <ul class="event-premiacao-list">
                    <?php foreach ($premiacao as $indice => $premio): ?>
                        <li>
                            <strong><?= (int) $indice + 1 ?>º lugar:</strong>
                            <?= e((string) $premio) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="event-form-divider"></div>

        <section class="tournament-section">
            <h2>Chaves</h2>
            <p class="event-participants-empty">As chaves deste torneio ainda não foram definidas.</p>
        </section>

        <section class="tournament-section">
            <h2>Pontuações</h2>
            <?php if ($pontuacaoPorJogador === []): ?>
                <p class="event-participants-empty">As pontuações deste torneio ainda não foram publicadas.</p>
            <?php else: ?>
                <div class="table-wrap match-scoreboard">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Jogador</th>
                                <th>Pontuação</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pontuacaoPorJogador as $nome => $pontos): ?>
                                <tr>
                                    <td><?= e((string) $nome) ?></td>
                                    <td><?= e(formatarPontuacao($pontos)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="tournament-section">
            <h2>Placar</h2>
            <?php if ($partidas === []): ?>
                <p class="event-participants-empty">Ainda não há partidas neste torneio.</p>
            <?php else: ?>
                <div class="event-match-list">
                    <?php foreach ($partidas as $partida): ?>
                        <article class="event-match-card">
                            <div class="event-match-table">
                                <?php foreach ($partida['jogadores'] as $jogador): ?>
                                    <span class="event-match-place">
                                        <?= $jogador['colocacao'] === null ? '—' : e((string) $jogador['colocacao']) . '°' ?>
                                    </span>
                                    <span class="event-match-name"><?= e((string) $jogador['nome']) ?></span>
                                    <span class="event-match-score"><?= e(formatarPontuacao($jogador['pontuacao'])) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </article>
</section>
