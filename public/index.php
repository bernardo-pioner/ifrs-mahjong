<?php

declare(strict_types=1);

if (php_sapi_name() === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_file($file)) {
        return false;
    }
}

require dirname(__DIR__) . '/src/bootstrap.php';

$auth = new AuthController();
$dashboard = new DashboardController();
$events = new EventController();
$tournaments = new TournamentController();
$matches = new MatchController();
$rankings = new RankingController();
$users = new UserController();
$pages = new PageController();

$router = new Router();

$router->get('/login', [$auth, 'showLogin']);
$router->post('/login', [$auth, 'login']);
$router->get('/cadastro', [$auth, 'showRegister']);
$router->post('/cadastro', [$auth, 'register']);
$router->get('/cadastro/confirmacao', [$auth, 'showEmailConfirmation']);
$router->post('/cadastro/confirmacao', [$auth, 'resendEmailConfirmation']);
$router->get('/confirmar-email', [$auth, 'confirmEmail']);
$router->get('/esqueci-senha', [$auth, 'showForgotPassword']);
$router->post('/esqueci-senha', [$auth, 'forgotPassword']);
$router->post('/logout', [$auth, 'logout']);
$router->get('/username-disponivel', [$auth, 'checkUsernameAvailability']);
$router->get('/email-disponivel', [$auth, 'checkEmailAvailability']);

$router->get('/', [$dashboard, 'index']);
$router->get('/notificacoes', [$dashboard, 'history']);
$router->post('/notificacoes/ok', [$dashboard, 'dismiss']);
$router->get('/eventos', [$events, 'index']);
$router->get('/eventos/novo', [$events, 'create']);
$router->post('/eventos/novo', [$events, 'store']);
$router->post('/eventos/avisos', [$events, 'publishNotices']);
$router->post('/eventos/avisos-email', [$events, 'sendNoticeEmails']);
$router->get('/eventos/{id}/editar', [$events, 'edit']);
$router->post('/eventos/{id}/editar', [$events, 'update']);
$router->get('/eventos/{id}', [$events, 'show']);
$router->post('/eventos/{id}/inscrever', [$events, 'register']);
$router->post('/eventos/{id}/desinscrever', [$events, 'unregister']);
$router->post('/eventos/{id}/comprovante', [$events, 'uploadComprovante']);
$router->get('/eventos/{id}/fotos/nova', [$events, 'createPhoto']);
$router->post('/eventos/{id}/fotos', [$events, 'storePhoto']);
$router->post('/eventos/{id}/fotos/{fotoId}/excluir', [$events, 'destroyPhoto']);
$router->get('/eventos/{id}/comprovantes/{participanteId}', [$events, 'downloadComprovante']);
$router->post('/eventos/{id}/participantes/{participanteId}/status', [$events, 'updateParticipantStatus']);
$router->post('/eventos/{id}/participantes/{participanteId}/remover', [$events, 'removeParticipant']);
$router->post('/eventos/{id}/excluir', [$events, 'destroy']);
$router->get('/partidas', [$matches, 'index']);
$router->post('/partidas/{id}/validar', [$matches, 'validate']);
$router->post('/partidas/{id}/aprovar', [$matches, 'approve']);
$router->post('/partidas/{id}/contestar', [$matches, 'contest']);
$router->get('/partidas/{id}', [$matches, 'show']);
$router->get('/eventos/{id}/partidas/nova', [$matches, 'create']);
$router->post('/eventos/{id}/partidas/nova', [$matches, 'store']);
$router->get('/eventos/{id}/partidas/revisao', [$matches, 'review']);
$router->post('/eventos/{id}/partidas/salvar', [$matches, 'confirm']);
$router->post('/eventos/{id}/partidas/cancelar', [$matches, 'discard']);
$router->get('/eventos/{id}/partidas/{partidaId}/editar', [$matches, 'edit']);
$router->post('/eventos/{id}/partidas/{partidaId}/editar', [$matches, 'storeEdit']);
$router->post('/eventos/{id}/partidas/{partidaId}/excluir', [$matches, 'destroy']);
$router->get('/rankings', [$rankings, 'index']);
$router->get('/torneios', [$events, 'tournaments']);
$router->get('/torneios/novo', [$events, 'createTournament']);
$router->post('/torneios/novo', [$events, 'storeTournament']);
$router->get('/torneios/{id}/gerenciar', [$tournaments, 'manage']);
$router->post('/torneios/{id}/gerenciar', [$tournaments, 'act']);
$router->get('/torneios/{id}', [$events, 'showTournament']);

$router->get('/usuarios', [$users, 'index']);
$router->get('/usuarios/editar', [$users, 'edit']);
$router->post('/usuarios/editar', [$users, 'update']);
$router->post('/usuarios/permissao', [$users, 'changeRole']);
$router->post('/usuarios/status', [$users, 'changeStatus']);
$router->post('/users/delete', [$users, 'delete']);
$router->get('/perfil', [$users, 'bio']);
$router->post('/perfil', [$users, 'updateBio']);
$router->get('/configuracoes', [$pages, 'configuracoes']);
$router->get('/app', [$pages, 'app']);

$router->get('/amistosos', [$pages, 'redirectAmistosos']);
$router->get('/progresso', [$pages, 'redirectProgresso']);

$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
