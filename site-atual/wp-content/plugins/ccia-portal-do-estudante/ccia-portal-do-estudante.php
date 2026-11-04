<?php
/**
 * Plugin Name: CCIA — Portal do Estudante
 * Description: Cadastro institucional com confirmação de e-mail, login e perfil para estudantes UFSCar. O registro padrão do WordPress pode permanecer desligado.
 * Version: 1.5.1
 * Author: CCIA — UFSCar Sorocaba
 * Requires PHP: 7.4
 * Text Domain: ccia-portal-estudante
 */

if (!defined('ABSPATH')) { exit; }

final class CCIA_Portal_Estudante {
    private const ROLE = 'ccia_estudante';
    private const DOMAIN = 'estudante.ufscar.br';
    private const META_VERIFIED = '_ccia_email_verificado';
    private const META_TOKEN = '_ccia_confirmacao_hash';
    private const META_EXPIRES = '_ccia_confirmacao_expira';
    private const META_LAST_SENT = '_ccia_confirmacao_envio';
    private const VALID_FOR = 172800; // 48h.
    private static $bank_inside_profile = false;

    public static function init(): void {
        add_shortcode('ccia_cadastro', [__CLASS__, 'register_shortcode']);
        add_shortcode('ccia_entrar', [__CLASS__, 'login_shortcode']);
        add_shortcode('ccia_minha_conta', [__CLASS__, 'account_shortcode']);
        add_filter('pre_do_shortcode_tag', [__CLASS__, 'suppress_legacy_bank'], 10, 2);
        add_action('admin_post_nopriv_ccia_criar_conta', [__CLASS__, 'handle_registration']);
        add_action('admin_post_ccia_criar_conta', [__CLASS__, 'handle_registration']);
        add_action('init', [__CLASS__, 'handle_confirmation']);
        add_filter('wp_authenticate_user', [__CLASS__, 'deny_unverified_login'], 30, 2);
        add_action('wp_enqueue_scripts', [__CLASS__, 'styles']);
        add_action('admin_init', [__CLASS__, 'redirect_student_admin']);
        add_filter('show_admin_bar', [__CLASS__, 'hide_student_admin_bar']);
    }

    public static function activate(): void {
        add_role(self::ROLE, 'Estudante CCIA', ['read' => true]);
    }

    public static function styles(): void {
        wp_enqueue_style('ccia-contas', plugin_dir_url(__FILE__) . 'assets/contas.css', [], '1.5.0');
        wp_enqueue_style('ccia-conta-painel', plugin_dir_url(__FILE__) . 'assets/conta-painel.css', ['ccia-contas'], '1.5.1');
        wp_enqueue_style('ccia-progresso', plugin_dir_url(__FILE__) . 'assets/progresso.css', ['ccia-contas'], '1.5.0');
        wp_enqueue_script('ccia-progresso', plugin_dir_url(__FILE__) . 'assets/progresso.js', [], '1.5.0', true);
        wp_localize_script('ccia-progresso', 'CCIA_PROG_SETTINGS', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ccia_atualizar_item_progresso'),
        ]);
        // Acompanhamento pessoal dentro dos fluxogramas existentes, sem alterar os plugins BCC/BCDIA.
        // Nunca publica marcações privadas para visitantes ou estudantes ainda não verificados.
        $flow_context = CCIA_Progresso_Academico::flow_context();
        if (!empty($flow_context['active'])) {
            wp_enqueue_style('ccia-fluxo-pessoal', plugin_dir_url(__FILE__) . 'assets/fluxo-pessoal.css', [], '0.6.3');
            wp_enqueue_script('ccia-fluxo-pessoal', plugin_dir_url(__FILE__) . 'assets/fluxo-pessoal.js', [], '0.6.3', true);
            wp_localize_script('ccia-fluxo-pessoal', 'CCIA_FLOW_SETTINGS', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('ccia_atualizar_item_progresso'),
                'courses' => $flow_context['courses'],
                'adminPreview' => current_user_can('manage_options'),
            ]);
        }
    }

    private static function is_institutional_email(string $email): bool {
        $email = strtolower(trim($email));
        if (!is_email($email)) { return false; }
        $parts = explode('@', $email);
        return count($parts) === 2 && $parts[1] === self::DOMAIN;
    }

    private static function is_student($user): bool {
        return $user instanceof WP_User && in_array(self::ROLE, (array) $user->roles, true);
    }

    private static function page_url(): string {
        $referer = wp_get_referer();
        return wp_validate_redirect($referer ?: '', home_url('/'));
    }

    private static function redirect_status(string $status): void {
        $url = add_query_arg('ccia_conta', $status, self::page_url());
        wp_safe_redirect($url);
        exit;
    }

    private static function limit_rate(string $scope, string $value, int $max, int $window): bool {
        $key = 'ccia_rl_' . hash_hmac('sha256', $scope . '|' . $value, wp_salt('auth'));
        $current = (int) get_transient($key);
        if ($current >= $max) { return false; }
        set_transient($key, $current + 1, $window);
        return true;
    }

    private static function send_confirmation(WP_User $user): bool {
        $last = (int) get_user_meta($user->ID, self::META_LAST_SENT, true);
        if ($last && $last > time() - 600) { return true; } // Não reenviar repetidamente.
        $token = bin2hex(random_bytes(32));
        update_user_meta($user->ID, self::META_TOKEN, hash('sha256', $token));
        update_user_meta($user->ID, self::META_EXPIRES, time() + self::VALID_FOR);
        $link = add_query_arg([
            'ccia_ativar' => '1',
            'uid' => (string) $user->ID,
            'token' => $token,
        ], home_url('/'));
        $message = "Olá!\n\nRecebemos uma solicitação de cadastro no Portal do Estudante do CCIA.\n\n" .
            "Para confirmar seu e-mail institucional, acesse este link (válido por 48 horas):\n" .
            $link . "\n\nDepois você poderá escolher sua senha.\n\n" .
            "Se não solicitou o cadastro, ignore esta mensagem.\n\nCCIA — UFSCar Sorocaba";
        $sent = wp_mail($user->user_email, 'CCIA — Confirme seu e-mail institucional', $message);
        if ($sent) { update_user_meta($user->ID, self::META_LAST_SENT, time()); }
        return (bool) $sent;
    }

    public static function handle_registration(): void {
        if (is_user_logged_in()) { self::redirect_status('ja_conectado'); }
        if (!isset($_POST['ccia_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ccia_nonce'])), 'ccia_criar_conta')) {
            wp_die(esc_html__('O formulário expirou. Atualize a página e tente novamente.'), '', ['response' => 403]);
        }
        // Campo invisível: preenchimento por bots interrompe o registro.
        if (!empty($_POST['ccia_site'])) { self::redirect_status('enviado'); }
        $email = isset($_POST['ccia_email']) ? strtolower(sanitize_email(wp_unslash($_POST['ccia_email']))) : '';
        $name = isset($_POST['ccia_nome']) ? sanitize_text_field(wp_unslash($_POST['ccia_nome'])) : '';
        $name = trim($name);
        if (!self::is_institutional_email($email)) { self::redirect_status('dominio'); }
        if ((function_exists('mb_strlen') ? mb_strlen($name) : strlen($name)) < 2 || (function_exists('mb_strlen') ? mb_strlen($name) : strlen($name)) > 100) { self::redirect_status('nome'); }
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
        if (!self::limit_rate('ip', $ip, 8, HOUR_IN_SECONDS) || !self::limit_rate('email', $email, 4, HOUR_IN_SECONDS)) {
            self::redirect_status('limite');
        }
        $existing = get_user_by('email', $email);
        if ($existing instanceof WP_User) {
            if (self::is_student($existing) && get_user_meta($existing->ID, self::META_VERIFIED, true) !== '1') {
                self::send_confirmation($existing);
            }
            self::redirect_status('enviado');
        }
        $login = 'ccia_' . bin2hex(random_bytes(12));
        $created = wp_insert_user([
            'user_login' => $login,
            'user_pass' => wp_generate_password(48, true, true),
            'user_email' => $email,
            'display_name' => $name,
            'first_name' => $name,
            'role' => self::ROLE,
            'show_admin_bar_front' => 'false',
            'meta_input' => [self::META_VERIFIED => '0'],
        ]);
        if (is_wp_error($created)) { self::redirect_status('erro'); }
        $user = get_user_by('id', $created);
        if (!$user || !self::send_confirmation($user)) { self::redirect_status('erro_email'); }
        self::redirect_status('enviado');
    }

    public static function handle_confirmation(): void {
        if (!isset($_GET['ccia_ativar']) || $_GET['ccia_ativar'] !== '1') { return; }
        nocache_headers();
        $id = isset($_GET['uid']) ? absint($_GET['uid']) : 0;
        $token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
        $user = $id ? get_user_by('id', $id) : false;
        if (!$user || !self::is_student($user) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            wp_die('Link de confirmação inválido.', 'CCIA', ['response' => 400]);
        }
        $expected = (string) get_user_meta($user->ID, self::META_TOKEN, true);
        $expires = (int) get_user_meta($user->ID, self::META_EXPIRES, true);
        if (!$expected || !$expires || $expires < time() || !hash_equals($expected, hash('sha256', $token))) {
            wp_die('Este link expirou ou já foi utilizado. Solicite um novo link na página de cadastro.', 'CCIA', ['response' => 400]);
        }
        // Confirmação de e-mail não equivale a comprovação de matrícula ativa.
        update_user_meta($user->ID, self::META_VERIFIED, '1');
        delete_user_meta($user->ID, self::META_TOKEN);
        delete_user_meta($user->ID, self::META_EXPIRES);
        $reset_key = get_password_reset_key($user);
        if (is_wp_error($reset_key)) {
            wp_die('E-mail confirmado. Use a opção “Perdeu sua senha?” para definir a senha.', 'CCIA');
        }
        $reset_url = network_site_url('wp-login.php?action=rp&key=' . rawurlencode($reset_key) . '&login=' . rawurlencode($user->user_login), 'login');
        wp_safe_redirect($reset_url);
        exit;
    }

    public static function deny_unverified_login($user, $password) {
        if (self::is_student($user) && get_user_meta($user->ID, self::META_VERIFIED, true) !== '1') {
            return new WP_Error('ccia_email_nao_confirmado', 'Confirme primeiro seu e-mail institucional para acessar sua conta CCIA.');
        }
        return $user;
    }

    public static function redirect_student_admin(): void {
        if (wp_doing_ajax() || !is_user_logged_in()) { return; }
        if (self::is_student(wp_get_current_user())) {
            wp_safe_redirect(home_url('/'));
            exit;
        }
    }

    public static function hide_student_admin_bar($show): bool {
        if (is_user_logged_in() && self::is_student(wp_get_current_user())) { return false; }
        return (bool) $show;
    }

    private static function alerts(): string {
        $status = isset($_GET['ccia_conta']) ? sanitize_key(wp_unslash($_GET['ccia_conta'])) : '';
        $alerts = [
            'enviado' => 'Se este e-mail estiver apto ao cadastro, uma mensagem de confirmação será enviada. Verifique também o spam.',
            'dominio' => 'Use seu e-mail institucional com final @estudante.ufscar.br.',
            'nome' => 'Informe um nome válido (2 a 100 caracteres).',
            'limite' => 'Muitas solicitações recentes. Tente novamente mais tarde.',
            'erro' => 'Não foi possível concluir o cadastro. Tente novamente.',
            'erro_email' => 'A conta foi registrada, mas houve falha no envio do e-mail. Verifique a configuração de e-mail do WordPress e solicite novamente o link.',
            'ja_conectado' => 'Você já está conectado.',
        ];
        return isset($alerts[$status]) ? '<p class="ccia-conta-alert" role="status">' . esc_html($alerts[$status]) . '</p>' : '';
    }

    public static function register_shortcode(): string {
        if (is_user_logged_in()) { return '<section class="ccia-conta"><p>Você já está conectado.</p><a href="' . esc_url(wp_logout_url(home_url('/'))) . '">Sair da conta</a></section>'; }
        ob_start();
        ?>
        <section class="ccia-conta" aria-label="Cadastro no Portal do Estudante">
            <span class="ccia-conta-kicker">CCIA · UFSCAR SOROCABA</span>
            <h2>Crie sua conta estudantil.</h2>
            <p>O cadastro é exclusivo para quem utiliza o e-mail institucional <strong>@estudante.ufscar.br</strong>.</p>
            <?php echo self::alerts(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaping in alerts(). ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ccia-conta-form">
                <input type="hidden" name="action" value="ccia_criar_conta">
                <?php wp_nonce_field('ccia_criar_conta', 'ccia_nonce'); ?>
                <label for="ccia_nome">Nome de exibição</label>
                <input id="ccia_nome" type="text" name="ccia_nome" maxlength="100" autocomplete="name" required>
                <label for="ccia_email">E-mail institucional</label>
                <input id="ccia_email" type="email" name="ccia_email" placeholder="nome@estudante.ufscar.br" autocomplete="email" required>
                <div class="ccia-conta-hp" aria-hidden="true"><label>Site <input type="text" tabindex="-1" autocomplete="off" name="ccia_site"></label></div>
                <button type="submit">Receber link de confirmação</button>
            </form>
            <small>Após confirmar seu endereço, você poderá criar sua senha. O CCIA não tem acesso ao sistema oficial de matrícula da UFSCar.</small>
        </section>
        <?php
        return (string) ob_get_clean();
    }

    public static function login_shortcode(): string {
        if (is_user_logged_in()) {
            return '<section class="ccia-conta"><h2>Você já está conectado.</h2><p>Seu login está ativo.</p></section>';
        }
        ob_start();
        echo '<section class="ccia-conta"><span class="ccia-conta-kicker">PORTAL DO ESTUDANTE</span><h2>Entre na sua conta.</h2>';
        wp_login_form(['echo' => true, 'label_username' => 'E-mail institucional', 'redirect' => home_url('/'), 'remember' => true]);
        echo '<p><a href="' . esc_url(wp_lostpassword_url()) . '">Esqueci minha senha</a></p></section>';
        return (string) ob_get_clean();
    }

    /**
     * Evita mostrar novamente o Banco abaixo do painel em páginas antigas que
     * ainda possuem os dois shortcodes. O Banco segue funcional no Meu perfil.
     * Não interfere com o shortcode se for utilizado em outras páginas.
     */
    public static function suppress_legacy_bank($output, $tag) {
        if ($tag !== 'ccia_banco_ccia' || self::$bank_inside_profile || !is_page()) { return $output; }
        $page = get_post();
        if ($page instanceof WP_Post && has_shortcode((string) $page->post_content, 'ccia_minha_conta')) {
            return '';
        }
        return $output;
    }

    /** Sempre consulta o banco ativo; não cria outra carteira ou altera saldos. */
    public static function render_bank_inside_profile(): string {
        if (!is_user_logged_in() || !shortcode_exists('ccia_banco_ccia')) { return ''; }
        self::$bank_inside_profile = true;
        try { return do_shortcode('[ccia_banco_ccia]'); }
        finally { self::$bank_inside_profile = false; }
    }

    public static function account_shortcode(): string {
        if (!is_user_logged_in()) { return '<section class="ccia-conta"><h2>Entre para acessar seus dados.</h2><p>Utilize sua conta institucional do CCIA.</p></section>'; }
        $user = wp_get_current_user();
        $is_admin_preview = current_user_can('manage_options');
        if (!self::is_student($user) && !$is_admin_preview) { return '<section class="ccia-conta"><p>Este espaço é destinado aos estudantes cadastrados.</p></section>'; }
        if (self::is_student($user) && get_user_meta($user->ID, self::META_VERIFIED, true) !== '1') {
            return '<section class="ccia-conta"><p>Confirme seu e-mail institucional antes de acessar seus dados.</p></section>';
        }
        $allowed = ['inicio', 'semestre', 'graduacao', 'perfil'];
        $area = isset($_GET['ccia_area']) ? sanitize_key(wp_unslash($_GET['ccia_area'])) : 'inicio';
        if (!in_array($area, $allowed, true)) { $area = 'inicio'; }
        // Links dos módulos antigos não traziam ccia_area: respeitar sua navegação.
        if (!isset($_GET['ccia_area'])) {
            if (isset($_GET['ccia_curso']) || isset($_GET['ccia_salvo'])) { $area = 'graduacao'; }
            elseif (isset($_GET['ccia_semestre_curso']) || isset($_GET['ccia_semestre'])) { $area = 'semestre'; }
            elseif (isset($_GET['ccia_editar_perfil']) || isset($_GET['ccia_perfil_status'])) { $area = 'perfil'; }
        }
        $base = get_queried_object_id() ? get_permalink(get_queried_object_id()) : home_url('/');
        $base = remove_query_arg(['ccia_curso', 'ccia_salvo', 'ccia_area', 'ccia_semestre_curso', 'ccia_semestre', 'ccia_perfil', 'ccia_editar_perfil', 'ccia_perfil_status'], $base);
        $tabs = [
            'inicio' => ['Visão geral', 'Acesse suas ferramentas', '▦'],
            'semestre' => ['Meu semestre', 'Notas, faltas e calendário', '◷'],
            'graduacao' => ['Minha graduação', 'Disciplinas e progresso', '▤'],
            'perfil' => ['Meu perfil', 'Contribuições e Banco CCIA', '◉'],
        ];
        $preview = $is_admin_preview ? '<p class="ccia-progresso-preview">Modo de teste do administrador: as marcações são salvas apenas na sua conta.</p>' : '';
        $html = '<div class="ccia-conta-dashboard ccia-conta-dashboard-v15" id="ccia-conta-dashboard">';
        $html .= '<header class="ccia-dashboard-head"><div><span class="ccia-conta-kicker">PORTAL DO ESTUDANTE · MINHA CONTA</span><h2>Olá, ' . esc_html($user->display_name) . '<span>.</span></h2><p>Organize sua vida acadêmica e acompanhe suas contribuições ao CCIA.</p></div>';
        $html .= '<a class="ccia-dashboard-logout" href="' . esc_url(wp_logout_url(home_url('/'))) . '">Sair da conta ↗</a></header>';
        $html .= $preview;
        $html .= '<nav class="ccia-dashboard-nav" aria-label="Navegação da minha conta">';
        foreach ($tabs as $slug => $info) {
            $link = esc_url(add_query_arg('ccia_area', $slug, $base) . '#ccia-conta-dashboard');
            $active = $area === $slug;
            $html .= '<a class="ccia-dashboard-tab' . ($active ? ' is-active' : '') . '" href="' . $link . '"' . ($active ? ' aria-current="page"' : '') . '>' . esc_html($info[0]) . '</a>';
        }
        $html .= '</nav>';
        if ($area === 'inicio') {
            $html .= '<div class="ccia-dashboard-welcome"><span class="ccia-dashboard-eyebrow">SEU ESPAÇO, DO SEU JEITO</span><h3>O que você quer fazer hoje?</h3><p>Escolha uma área. As disciplinas, histórico e ferramentas aparecem apenas quando você acessá-los.</p></div>';
            $html .= '<div class="ccia-dashboard-cards">';
            foreach (['semestre', 'graduacao', 'perfil'] as $slug) {
                $info = $tabs[$slug];
                $link = esc_url(add_query_arg('ccia_area', $slug, $base) . '#ccia-conta-dashboard');
                $html .= '<a class="ccia-dashboard-card" href="' . $link . '"><span class="ccia-dashboard-card-icon" aria-hidden="true">' . esc_html($info[2]) . '</span><strong>' . esc_html($info[0]) . '</strong><small>' . esc_html($info[1]) . '</small><span class="ccia-dashboard-card-arrow" aria-hidden="true">↗</span></a>';
            }
            $html .= '</div><div class="ccia-dashboard-tip"><strong>Seus registros estão preservados.</strong> Os recursos continuam salvando no mesmo lugar de antes. O Banco CCIA pode ser consultado em <a href="' . esc_url(add_query_arg('ccia_area', 'perfil', $base) . '#ccia-conta-dashboard') . '">Meu perfil</a>.</div>';
        } elseif ($area === 'semestre') {
            $html .= CCIA_Meu_Semestre::render();
        } elseif ($area === 'graduacao') {
            $html .= CCIA_Progresso_Academico::render();
        } elseif ($area === 'perfil') {
            $html .= CCIA_Comunidade_Materiais::profile_screen((int) $user->ID) ?: '<p>Não foi possível carregar seu perfil.</p>';
        }
        return $html . '</div>';
    }

}

require_once __DIR__ . '/includes/progresso.php';
require_once __DIR__ . '/includes/provas.php';
require_once __DIR__ . '/includes/avaliacoes.php';
require_once __DIR__ . '/includes/semestre.php';
require_once __DIR__ . '/includes/faltas.php';
require_once __DIR__ . '/includes/notas.php';
require_once __DIR__ . '/includes/formulas-comunidade.php';
require_once __DIR__ . '/includes/calendario.php';
require_once __DIR__ . '/includes/materiais.php';
require_once __DIR__ . '/includes/anotacoes.php';
require_once __DIR__ . '/includes/comunidade.php';
register_activation_hook(__FILE__, ['CCIA_Portal_Estudante', 'activate']);
CCIA_Portal_Estudante::init();
CCIA_Progresso_Academico::init();

CCIA_Biblioteca_Provas::init();
CCIA_Avaliacoes_Materias::init();
CCIA_Meu_Semestre::init();
CCIA_Contador_Faltas::init();
CCIA_Calculadora_Notas::init();
CCIA_Formulas_Comunidade::init();
CCIA_Calendario_Academico::init();
CCIA_Biblioteca_Colaborativa::init();
CCIA_Anotacoes_Digitais::init();
CCIA_Comunidade_Materiais::init();
