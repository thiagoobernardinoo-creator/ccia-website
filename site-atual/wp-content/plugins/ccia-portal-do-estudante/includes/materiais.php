<?php
/** CCIA — Biblioteca Colaborativa: publicação imediata e moderação por denúncias. */
if (!defined('ABSPATH')) { exit; }

final class CCIA_Biblioteca_Colaborativa {
    private const CPT = 'ccia_material';
    private const REPORT_CPT = 'ccia_mat_denuncia';
    private const REASONS = [
        'incorreto' => 'Informação incorreta ou enganosa',
        'privacidade' => 'Dados pessoais ou exposição de terceiros',
        'direitos' => 'Direitos autorais ou compartilhamento não autorizado',
        'inadequado' => 'Conteúdo ofensivo ou inadequado',
        'spam' => 'Spam ou link suspeito',
        'outro' => 'Outro motivo',
    ];
    private const CAP = 'ccia_moderar_materiais';
    private const MAX_BYTES = 8388608;
    private const TYPES = [
        'resumo' => 'Resumo', 'roteiro' => 'Roteiro de estudo',
        'exercicios' => 'Exercícios', 'slides' => 'Slides',
        'video' => 'Videoaula', 'link' => 'Recurso externo', 'outro' => 'Outro material',
        'anotacao' => 'Anotação digital',
    ];

    public static function init(): void {
        add_action('init', [__CLASS__, 'register_type']);
        add_action('init', [__CLASS__, 'ensure_roles'], 20);
        add_shortcode('ccia_biblioteca_colaborativa', [__CLASS__, 'render']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('admin_post_ccia_enviar_material', [__CLASS__, 'submit']);
        add_action('admin_post_nopriv_ccia_enviar_material', [__CLASS__, 'deny']);
        add_action('admin_post_ccia_abrir_material', [__CLASS__, 'file_response']);
        add_action('admin_post_nopriv_ccia_abrir_material', [__CLASS__, 'deny']);
        add_action('admin_post_ccia_moderar_material', [__CLASS__, 'moderate']);
        add_action('admin_post_ccia_denunciar_material', [__CLASS__, 'report']);
        add_action('admin_post_nopriv_ccia_denunciar_material', [__CLASS__, 'deny']);
        add_action('admin_post_ccia_revisar_denuncia', [__CLASS__, 'review_report']);
        add_action('admin_post_ccia_excluir_material', [__CLASS__, 'delete']);
        add_action('admin_menu', [__CLASS__, 'admin_menu']);
    }

    public static function register_type(): void {
        register_post_type(self::CPT, [
            'labels' => ['name' => 'Materiais CCIA', 'singular_name' => 'Material CCIA'],
            'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true,
            'show_ui' => false, 'show_in_rest' => false, 'rewrite' => false,
            'supports' => ['title', 'author', 'editor'],
        ]);
        register_post_type(self::REPORT_CPT, [
            'labels' => ['name' => 'Denúncias CCIA', 'singular_name' => 'Denúncia CCIA'],
            'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true,
            'show_ui' => false, 'show_in_rest' => false, 'rewrite' => false,
            'supports' => ['title', 'author'],
        ]);
    }

    public static function ensure_roles(): void {
        if (get_option('ccia_materiais_roles_v11') === '1') { return; }
        foreach (['administrator', 'ccia_revisor_provas'] as $name) {
            $role = get_role($name);
            if ($role) { $role->add_cap(self::CAP); }
        }
        update_option('ccia_materiais_roles_v11', '1', false);
    }

    private static function allowed(): bool {
        if (!is_user_logged_in()) { return false; }
        if (current_user_can('manage_options') || current_user_can(self::CAP)) { return true; }
        $user = wp_get_current_user();
        if (!in_array('ccia_estudante', (array) $user->roles, true)) { return false; }
        $parts = explode('@', strtolower((string) $user->user_email));
        return count($parts) === 2 && $parts[1] === 'estudante.ufscar.br'
            && get_user_meta($user->ID, '_ccia_email_verificado', true) === '1';
    }

    private static function key(string $name): string {
        $name = trim((string) (preg_replace('/\s+/u', ' ', $name) ?? $name));
        return strtolower(remove_accents($name));
    }

    /** Unifica apenas NOMES idênticos após espaços/acentos/maiúsculas.
     *  Equivalências diferentes dependem de validação curricular, não de adivinhação.
     */
    private static function catalog(): array {
        static $catalog = null;
        if ($catalog !== null) { return $catalog; }
        $catalog = [];
        foreach (['bcc', 'bcdia'] as $course) {
            $base = WP_PLUGIN_DIR . '/ccia-fluxograma-' . $course . '/assets/data/';
            $mandatory = $base . $course . '.json';
            $electives = $base . 'optativas.json';
            if (is_readable($mandatory)) {
                $raw = json_decode((string) file_get_contents($mandatory), true);
                foreach ((array) ($raw['disciplinas'] ?? []) as $item) {
                    self::add_subject($catalog, $item['nome'] ?? '', $course);
                }
            }
            if (is_readable($electives)) {
                $raw = json_decode((string) file_get_contents($electives), true);
                foreach (['formacao_tecnologica', 'formacao_complementar'] as $group) {
                    foreach ((array) ($raw[$group] ?? []) as $item) {
                        self::add_subject($catalog, $item['nome'] ?? '', $course);
                    }
                }
            }
        }
        uasort($catalog, static fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
        return $catalog;
    }

    private static function add_subject(array &$catalog, $name, string $course): void {
        if (!is_string($name) || !trim($name)) { return; }
        $name = trim($name);
        $key = self::key($name);
        if (!$key) { return; }
        if (!isset($catalog[$key])) { $catalog[$key] = ['name' => $name, 'courses' => []]; }
        $catalog[$key]['courses'][$course] = true;
    }

    /** Catálogo reutilizado pelo editor; evita bancos paralelos de disciplinas. */
    public static function subject_catalog_for_notes(): array { return self::catalog(); }

    public static function assets(): void {
        $url = plugin_dir_url(dirname(__DIR__) . '/ccia-portal-do-estudante.php');
        wp_enqueue_style('ccia-materiais', $url . 'assets/materiais.css', [], '1.3.0');
        wp_enqueue_script('ccia-materiais', $url . 'assets/materiais.js', [], '1.3.0', true);
    }

    /** Reutiliza a mesma validação de login institucional do acervo. */
    public static function can_access(): bool { return self::allowed(); }

    public static function deny(): void {
        wp_die('Entre com uma conta institucional confirmada para acessar esta biblioteca.', 'CCIA', ['response' => 403]);
    }

    /** PDF só é guardado criptografado (AES-GCM). Arquivos não são públicos. */
    private static function storage(): string {
        if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt') ||
            !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) { return ''; }
        $parent = realpath(WP_CONTENT_DIR);
        if (!$parent || !is_dir($parent)) { return ''; }
        $dir = $parent . DIRECTORY_SEPARATOR . 'ccia-materiais-criptografados';
        if (!is_dir($dir) && !wp_mkdir_p($dir)) { return ''; }
        $real = realpath($dir);
        if (!$real || wp_normalize_path(dirname($real)) !== wp_normalize_path($parent) || !is_writable($real)) { return ''; }
        $guards = [
            'index.php' => '<?php http_response_code(403); exit;',
            '.htaccess' => "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
            'web.config' => '<?xml version="1.0" encoding="UTF-8"?><configuration><system.webServer><security><requestFiltering><hiddenSegments><add segment="ccia-materiais-criptografados" /></hiddenSegments></requestFiltering></security></system.webServer></configuration>',
        ];
        foreach ($guards as $name => $contents) {
            if (!is_file($real . DIRECTORY_SEPARATOR . $name)) {
                @file_put_contents($real . DIRECTORY_SEPARATOR . $name, $contents, LOCK_EX);
            }
        }
        return $real;
    }

    private static function file_key(): string {
        return hash('sha256', 'CCIA_MATERIAIS_V1|' . wp_salt('auth') . '|' . wp_salt('secure_auth'), true);
    }

    private static function encode(string $pdf): ?string {
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($pdf, 'aes-256-gcm', self::file_key(), OPENSSL_RAW_DATA, $nonce, $tag, 'CCIA_MATERIAIS_V1', 16);
        return is_string($cipher) && strlen($tag) === 16 ? 'CCIAM1' . $nonce . $tag . $cipher : null;
    }

    private static function decode(string $blob): ?string {
        if (strlen($blob) < 39 || substr($blob, 0, 6) !== 'CCIAM1') { return null; }
        $plain = openssl_decrypt(substr($blob, 34), 'aes-256-gcm', self::file_key(), OPENSSL_RAW_DATA,
            substr($blob, 6, 12), substr($blob, 18, 16), 'CCIA_MATERIAIS_V1');
        return is_string($plain) && strncmp($plain, '%PDF-', 5) === 0 ? $plain : null;
    }

    private static function path(int $id): string {
        $name = (string) get_post_meta($id, '_ccia_mat_file', true);
        if (!preg_match('/\A[a-f0-9]{40}\.bin\z/', $name)) { return ''; }
        $dir = self::storage();
        $file = $dir ? $dir . DIRECTORY_SEPARATOR . $name : '';
        return $file && is_file($file) && is_readable($file) ? $file : '';
    }

    private static function bounce(string $status): void {
        $url = wp_validate_redirect(wp_get_referer() ?: '', home_url('/'));
        wp_safe_redirect(add_query_arg('ccia_material_status', $status, remove_query_arg('ccia_material_status', $url)) . '#ccia-materiais');
        exit;
    }

    private static function size(string $text): int {
        return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    }

    private static function valid_url(string $url): bool {
        $parts = wp_parse_url($url);
        return is_array($parts) && isset($parts['scheme'], $parts['host']) && strtolower($parts['scheme']) === 'https' &&
            (bool) preg_match('/\A[a-z0-9.-]+\z/i', $parts['host']) && strlen($url) <= 2000;
    }

    public static function submit(): void {
        if (!self::allowed()) { self::deny(); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Método não permitido.', 'CCIA', ['response' => 405]); }
        check_admin_referer('ccia_enviar_material', 'ccia_material_nonce');
        if (!empty($_POST['ccia_material_site'])) { self::bounce('enviado'); }
        $title = isset($_POST['ccia_material_titulo']) && is_string($_POST['ccia_material_titulo'])
            ? trim(sanitize_text_field(wp_unslash($_POST['ccia_material_titulo']))) : '';
        $subject = isset($_POST['ccia_material_disciplina']) && is_string($_POST['ccia_material_disciplina'])
            ? self::key(sanitize_text_field(wp_unslash($_POST['ccia_material_disciplina']))) : '';
        $type = isset($_POST['ccia_material_tipo']) ? sanitize_key(wp_unslash($_POST['ccia_material_tipo'])) : '';
        $kind = isset($_POST['ccia_material_formato']) ? sanitize_key(wp_unslash($_POST['ccia_material_formato'])) : '';
        $description = isset($_POST['ccia_material_descricao']) && is_string($_POST['ccia_material_descricao'])
            ? sanitize_textarea_field(wp_unslash($_POST['ccia_material_descricao'])) : '';
        $teacher = isset($_POST['ccia_material_professor']) && is_string($_POST['ccia_material_professor'])
            ? sanitize_text_field(wp_unslash($_POST['ccia_material_professor'])) : '';
        $url = isset($_POST['ccia_material_link']) && is_string($_POST['ccia_material_link'])
            ? esc_url_raw(wp_unslash($_POST['ccia_material_link']), ['https']) : '';
        $catalog = self::catalog();
        if (!$title || self::size($title) > 120 || !isset($catalog[$subject]) || (!isset(self::TYPES[$type]) || $type === 'anotacao') ||
            !in_array($kind, ['pdf', 'link'], true) || self::size($description) > 800 || self::size($teacher) > 100 ||
            !isset($_POST['ccia_material_autorizacao']) || $_POST['ccia_material_autorizacao'] !== '1') { self::bounce('invalido'); }
        // Limita envios repetitivos por conta (inclusive administradores em modo de teste).
        $uid = get_current_user_id();
        $rate_key = 'ccia_mat_send_' . $uid;
        if ((int) get_transient($rate_key) >= 12) { self::bounce('limite'); }
        $file_blob = null;
        if ($kind === 'pdf') {
            if (empty($_FILES['ccia_material_pdf']) || !is_array($_FILES['ccia_material_pdf'])) { self::bounce('arquivo'); }
            $f = $_FILES['ccia_material_pdf'];
            if (is_array($f['tmp_name'] ?? '') || (int) ($f['error'] ?? -1) !== UPLOAD_ERR_OK ||
                (int) ($f['size'] ?? 0) < 5 || (int) ($f['size'] ?? 0) > self::MAX_BYTES ||
                !is_uploaded_file((string) $f['tmp_name'])) { self::bounce('arquivo'); }
            $fp = fopen((string) $f['tmp_name'], 'rb');
            if (!$fp) { self::bounce('arquivo'); }
            $prefix = fread($fp, 5);
            fclose($fp);
            if ($prefix !== '%PDF-') { self::bounce('arquivo'); }
            if (class_exists('finfo')) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file((string) $f['tmp_name']);
                if (!in_array($mime, ['application/pdf', 'application/x-pdf'], true)) { self::bounce('arquivo'); }
            }
            $plain = file_get_contents((string) $f['tmp_name']);
            if (!is_string($plain) || strlen($plain) > self::MAX_BYTES) { self::bounce('arquivo'); }
            $file_blob = self::encode($plain);
            if ($file_blob === null || !self::storage()) { self::bounce('armazenamento'); }
        } else {
            if (!$url || !self::valid_url($url)) { self::bounce('link'); }
        }
        $id = wp_insert_post([
            'post_type' => self::CPT, 'post_status' => 'pending', 'post_author' => $uid,
            'post_title' => $title, 'post_content' => $description,
        ], true);
        if (is_wp_error($id) || !$id) { self::bounce('erro'); }
        update_post_meta($id, '_ccia_mat_subject', $subject);
        update_post_meta($id, '_ccia_mat_subject_name', $catalog[$subject]['name']);
        update_post_meta($id, '_ccia_mat_type', $type);
        update_post_meta($id, '_ccia_mat_kind', $kind);
        update_post_meta($id, '_ccia_mat_teacher', $teacher);
        if ($kind === 'link') {
            update_post_meta($id, '_ccia_mat_url', $url);
        } else {
            $name = bin2hex(random_bytes(20)) . '.bin';
            $target = self::storage() . DIRECTORY_SEPARATOR . $name;
            $written = @file_put_contents($target, $file_blob, LOCK_EX);
            if ($written !== strlen($file_blob)) {
                @unlink($target);
                wp_delete_post($id, true);
                self::bounce('armazenamento');
            }
            @chmod($target, 0600);
            update_post_meta($id, '_ccia_mat_file', $name);
        }
        // Publica apenas quando todos os metadados e (se houver) arquivo privado estiverem persistidos.
        $published = wp_update_post(['ID' => $id, 'post_status' => 'publish'], true);
        if (is_wp_error($published) || !$published) { self::bounce('erro'); }
        set_transient($rate_key, (int) get_transient($rate_key) + 1, HOUR_IN_SECONDS);
        self::bounce('publicado');
    }

    private static function pdf_url(int $id, bool $inline = true): string {
        return wp_nonce_url(add_query_arg(['action' => 'ccia_abrir_material', 'id' => $id, 'ver' => $inline ? '1' : '0'], admin_url('admin-post.php')), 'ccia_abrir_material_' . $id);
    }

    public static function file_response(): void {
        if (!self::allowed()) { self::deny(); }
        $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
        check_admin_referer('ccia_abrir_material_' . $id);
        $post = get_post($id);
        if (!$post || $post->post_type !== self::CPT ||
            ($post->post_status !== 'publish' && !current_user_can(self::CAP) && !current_user_can('manage_options')) ||
            get_post_meta($id, '_ccia_mat_kind', true) !== 'pdf') {
            wp_die('Material indisponível.', 'CCIA', ['response' => 404]);
        }
        $path = self::path($id);
        if (!$path) { wp_die('Arquivo privado não encontrado.', 'CCIA', ['response' => 404]); }
        $pdf = self::decode((string) file_get_contents($path));
        if ($pdf === null) { wp_die('Não foi possível ler o PDF protegido.', 'CCIA', ['response' => 500]); }
        $inline = isset($_GET['ver']) && $_GET['ver'] === '1';
        nocache_headers();
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($pdf));
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex, nofollow');
        header('Content-Security-Policy: sandbox');
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="material-ccia-' . $id . '.pdf"');
        echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF response.
        exit;
    }

    private static function notice(): string {
        $status = isset($_GET['ccia_material_status']) ? sanitize_key(wp_unslash($_GET['ccia_material_status'])) : '';
        $labels = [
            'publicado' => 'Material publicado! Obrigado por contribuir com a comunidade.',
            'enviado' => 'Contribuição recebida.',
            'denuncia_enviada' => 'Denúncia recebida. A equipe do CCIA poderá analisar, ocultar ou remover o material.',
            'denuncia_repetida' => 'Você já tem uma denúncia em análise para esse material.',
            'denuncia_limite' => 'Limite de denúncias por hora atingido. Tente mais tarde.',
            'denuncia_invalida' => 'Não foi possível registrar a denúncia. Confira o motivo informado.',
            'invalido' => 'Confira título, disciplina, formato e autorização de compartilhamento.',
            'arquivo' => 'Envie um PDF válido de até 8 MB.',
            'link' => 'Informe um endereço HTTPS válido.',
            'armazenamento' => 'Armazenamento privado indisponível. Avise a equipe do CCIA.',
            'limite' => 'Você atingiu o limite de envios por hora. Tente novamente depois.',
            'erro' => 'Não foi possível registrar este material.',
        ];
        return isset($labels[$status]) ? '<p class="ccia-mat-alert" role="status">' . esc_html($labels[$status]) . '</p>' : '';
    }

    public static function render(): string {
        if (!self::allowed()) {
            return '<section class="ccia-mat"><h2>Biblioteca colaborativa<span class="ccia-mat-dot">.</span></h2><p>Entre com sua conta institucional confirmada para consultar e enviar materiais.</p><p><a href="' . esc_url(home_url('/entrar-no-ccia/')) . '">Entrar no CCIA</a></p></section>';
        }
        $profile = CCIA_Comunidade_Materiais::profile_screen();
        if ($profile !== null) { return $profile; }
        $catalog = self::catalog();
        $search = isset($_GET['ccia_mat_busca']) && is_string($_GET['ccia_mat_busca']) ? sanitize_text_field(wp_unslash($_GET['ccia_mat_busca'])) : '';
        $subject = isset($_GET['ccia_mat_disc']) && is_string($_GET['ccia_mat_disc']) ? self::key(sanitize_text_field(wp_unslash($_GET['ccia_mat_disc']))) : '';
        $type = isset($_GET['ccia_mat_tipo']) ? sanitize_key(wp_unslash($_GET['ccia_mat_tipo'])) : '';
        if ($subject && !isset($catalog[$subject])) { $subject = ''; }
        if ($type && !isset(self::TYPES[$type])) { $type = ''; }
        $pg = isset($_GET['ccia_mat_pagina']) ? max(1, absint($_GET['ccia_mat_pagina'])) : 1;
        $meta = [];
        if ($subject) { $meta[] = ['key' => '_ccia_mat_subject', 'value' => $subject]; }
        if ($type) { $meta[] = ['key' => '_ccia_mat_type', 'value' => $type]; }
        $args = [
            'post_type' => self::CPT, 'post_status' => 'publish', 'posts_per_page' => 12, 'paged' => $pg,
            'orderby' => 'date', 'order' => 'DESC', 's' => $search, 'ignore_sticky_posts' => true,
        ];
        if ($meta) { $args['meta_query'] = $meta; }
        $posts = new WP_Query($args);
        $recent = get_posts(['post_type' => self::CPT, 'post_status' => ['pending', 'publish', 'draft'],
            'author' => get_current_user_id(), 'numberposts' => 6]);
        $action = get_permalink() ?: home_url('/');
        ob_start(); ?>
        <section class="ccia-mat" id="ccia-materiais" aria-label="Biblioteca Colaborativa CCIA">
            <div class="ccia-mat-intro">
                <span class="ccia-mat-eyebrow">CCIA / ACADÊMICO / BIBLIOTECA</span>
                <h2>Biblioteca colaborativa<span class="ccia-mat-dot">.</span></h2>
                <p>Materiais criados ou indicados pela comunidade, organizados por disciplina.</p>
            </div>
            <?php echo self::notice(); // escaping inside notice. ?>
            <?php echo CCIA_Comunidade_Materiais::messages(); ?>
            <?php if (!$catalog): ?><p class="ccia-mat-alert">Não foi possível carregar o catálogo das disciplinas. Verifique os fluxogramas BCC e BCDIA.</p><?php endif; ?>
            <div class="ccia-mat-topline">
                <strong><?php echo esc_html(number_format_i18n($posts->found_posts)); ?> materiais publicados</strong>
                <?php echo CCIA_Comunidade_Materiais::profile_link(); ?>
                <button class="ccia-mat-button" type="button" data-ccia-mat-open>+ Enviar material</button>
            </div>
            <?php echo CCIA_Anotacoes_Digitais::render_panel($catalog); // HTML escapado no componente. ?>
            <form class="ccia-mat-filters" method="get" action="<?php echo esc_url($action); ?>">
                <?php if (get_option('permalink_structure') === ''): ?><input type="hidden" name="page_id" value="<?php echo esc_attr((string) get_queried_object_id()); ?>"><?php endif; ?>
                <label>Buscar material<input type="search" maxlength="100" name="ccia_mat_busca" value="<?php echo esc_attr($search); ?>" placeholder="Título ou palavra-chave"></label>
                <label>Disciplina<input type="search" name="ccia_mat_disc" value="<?php echo esc_attr($subject ? $catalog[$subject]['name'] : ''); ?>" list="ccia-mat-subjects" placeholder="Digite uma disciplina" autocomplete="off"></label>
                <label>Tipo<select name="ccia_mat_tipo"><option value="">Todos os tipos</option><?php foreach (self::TYPES as $k => $v): ?><option value="<?php echo esc_attr($k); ?>" <?php selected($type, $k); ?>><?php echo esc_html($v); ?></option><?php endforeach; ?></select></label>
                <button class="ccia-mat-button ccia-mat-search-button" type="submit">Filtrar</button>
                <?php if ($search || $subject || $type): ?><a class="ccia-mat-clear" href="<?php echo esc_url($action); ?>">Limpar</a><?php endif; ?>
            </form>
            <datalist id="ccia-mat-subjects"><?php foreach ($catalog as $item): ?><option value="<?php echo esc_attr($item['name']); ?>"></option><?php endforeach; ?></datalist>
            <?php if ($posts->have_posts()): ?>
                <div class="ccia-mat-grid">
                    <?php while ($posts->have_posts()): $posts->the_post(); $id = get_the_ID();
                        $entry_kind = (string) get_post_meta($id, '_ccia_mat_kind', true);
                        $entry_type = (string) get_post_meta($id, '_ccia_mat_type', true);
                        $entry_subject = (string) get_post_meta($id, '_ccia_mat_subject_name', true);
                        $entry_teacher = (string) get_post_meta($id, '_ccia_mat_teacher', true);
                        $entry_url = (string) get_post_meta($id, '_ccia_mat_url', true);
                        $entry_courses = $catalog[(string) get_post_meta($id, '_ccia_mat_subject', true)]['courses'] ?? [];
                    ?>
                    <article class="ccia-mat-card">
                        <div class="ccia-mat-card-top"><span class="ccia-mat-pill"><?php echo esc_html(self::TYPES[$entry_type] ?? 'Material'); ?></span><span class="ccia-mat-course"><?php echo esc_html(implode(' · ', array_map('strtoupper', array_keys($entry_courses)))); ?></span></div>
                        <h3><?php echo esc_html(get_the_title()); ?></h3>
                        <p class="ccia-mat-subject"><?php echo esc_html($entry_subject); ?><?php if ($entry_teacher): ?> · <?php echo esc_html($entry_teacher); ?><?php endif; ?></p>
                        <?php echo CCIA_Comunidade_Materiais::author_tag((int) get_post_field('post_author', $id), (string) get_post_meta($id, '_ccia_mat_subject', true)); ?>
                        <?php if (get_the_content()): ?><p class="ccia-mat-description"><?php echo esc_html(wp_trim_words(wp_strip_all_tags(get_the_content()), 28)); ?></p><?php endif; ?>
                        <div class="ccia-mat-card-foot">
                            <span><?php echo $entry_kind === 'pdf' ? 'PDF' : ($entry_kind === 'anotacao' ? 'Caderno digital' : 'Link externo'); ?></span>
                            <button type="button" class="ccia-mat-report-trigger" data-ccia-mat-report data-report-id="<?php echo esc_attr((string) $id); ?>" data-report-nonce="<?php echo esc_attr(wp_create_nonce('ccia_denunciar_material_' . $id)); ?>" data-report-title="<?php echo esc_attr(get_the_title()); ?>">Denunciar</button>
                            <?php if ($entry_kind === 'pdf'): ?>
                                <a href="<?php echo esc_url(self::pdf_url($id)); ?>" data-ccia-mat-view data-title="<?php echo esc_attr(get_the_title()); ?>">Visualizar PDF</a>
                            <?php elseif ($entry_kind === 'anotacao'): ?>
                                <button class="ccia-mat-read-note" type="button" data-note-read="<?php echo esc_attr((string) $id); ?>">Ler anotação</button>
                            <?php elseif (self::valid_url($entry_url)): ?>
                                <a href="<?php echo esc_url($entry_url); ?>" target="_blank" rel="noopener noreferrer nofollow">Acessar recurso ↗</a>
                            <?php endif; ?>
                        </div>
                        <?php echo CCIA_Comunidade_Materiais::interaction($id); ?>
                    </article>
                    <?php endwhile; wp_reset_postdata(); ?>
                </div>
                <?php if ((int)$posts->max_num_pages > 1): ?><nav class="ccia-mat-pages" aria-label="Páginas de materiais">
                    <?php if ($pg > 1): ?><a href="<?php echo esc_url(add_query_arg('ccia_mat_pagina', $pg - 1)); ?>">Anterior</a><?php endif; ?>
                    <span>Página <?php echo esc_html((string)$pg); ?> de <?php echo esc_html((string)$posts->max_num_pages); ?></span>
                    <?php if ($pg < (int)$posts->max_num_pages): ?><a href="<?php echo esc_url(add_query_arg('ccia_mat_pagina', $pg + 1)); ?>">Próxima</a><?php endif; ?>
                </nav><?php endif; ?>
            <?php else: ?><div class="ccia-mat-empty">Ainda não há materiais publicados com esses filtros. Você pode contribuir com o primeiro.</div><?php endif; ?>
            <dialog class="ccia-mat-dialog" data-ccia-mat-form-dialog aria-label="Enviar material">
                <form class="ccia-mat-submit" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data">
                    <div class="ccia-mat-dialog-title"><div><span class="ccia-mat-eyebrow">CONTRIBUIR COM A COMUNIDADE</span><h3>Enviar material</h3></div><button type="button" data-ccia-mat-close aria-label="Fechar janela">×</button></div>
                    <input type="hidden" name="action" value="ccia_enviar_material">
                    <?php wp_nonce_field('ccia_enviar_material', 'ccia_material_nonce'); ?>
                    <div class="ccia-mat-hp" aria-hidden="true"><label>Site<input type="text" name="ccia_material_site" tabindex="-1" autocomplete="off"></label></div>
                    <label>Título<input name="ccia_material_titulo" type="text" maxlength="120" placeholder="Ex.: Resumo de normalização" required></label>
                    <label>Disciplina<input name="ccia_material_disciplina" type="search" list="ccia-mat-subjects" placeholder="Pesquisar disciplina" autocomplete="off" required></label>
                    <div class="ccia-mat-fields-2">
                        <label>Tipo<select name="ccia_material_tipo" required><?php foreach (self::TYPES as $k => $v): if ($k === 'anotacao') { continue; } ?><option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($v); ?></option><?php endforeach; ?></select></label>
                        <label>Formato<select name="ccia_material_formato" data-ccia-mat-format required><option value="pdf">Arquivo PDF</option><option value="link">Vídeo ou link HTTPS</option></select></label>
                    </div>
                    <label>Professor(a) <small>opcional</small><input name="ccia_material_professor" type="text" maxlength="100" placeholder="Se o material for de uma turma específica"></label>
                    <label>Descrição <small>opcional</small><textarea name="ccia_material_descricao" maxlength="800" rows="3" placeholder="O que os colegas encontrarão aqui?"></textarea></label>
                    <label data-ccia-mat-pdf>Arquivo PDF (até 8 MB)<input name="ccia_material_pdf" type="file" accept="application/pdf,.pdf"></label>
                    <label data-ccia-mat-link hidden>Link HTTPS<input name="ccia_material_link" type="url" inputmode="url" placeholder="https://..."></label>
                    <label class="ccia-mat-legal"><input name="ccia_material_autorizacao" type="checkbox" value="1" required><span>Tenho autorização para compartilhar este conteúdo e removi dados pessoais de terceiros. O material será publicado imediatamente e poderá ser denunciado ou removido pelo CCIA.</span></label>
                    <p class="ccia-mat-note">PDFs e links externos são publicados imediatamente e podem ser denunciados. Comentários e perfis de colaboradores estão disponíveis na biblioteca.</p>
                    <div class="ccia-mat-form-actions"><button type="button" class="ccia-mat-secondary" data-ccia-mat-close>Cancelar</button><button class="ccia-mat-button" type="submit">Publicar material</button></div>
                </form>
            </dialog>
            <dialog class="ccia-mat-dialog ccia-mat-report-dialog" data-ccia-mat-report-dialog aria-label="Denunciar material">
                <form class="ccia-mat-report-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <div class="ccia-mat-dialog-title"><div><span class="ccia-mat-eyebrow">CUIDADO COM A COMUNIDADE</span><h3>Denunciar material</h3></div><button type="button" data-ccia-mat-close aria-label="Fechar janela">×</button></div>
                    <p>Material: <strong data-ccia-mat-report-title></strong></p>
                    <input type="hidden" name="action" value="ccia_denunciar_material">
                    <input type="hidden" name="id" value="" data-ccia-mat-report-id>
                    <input type="hidden" name="_wpnonce" value="" data-ccia-mat-report-nonce>
                    <label>Motivo da denúncia<select name="motivo" required><option value="">Selecione o motivo</option><?php foreach (self::REASONS as $k => $v): ?><option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($v); ?></option><?php endforeach; ?></select></label>
                    <label>Detalhes <small>opcional</small><textarea name="detalhes" maxlength="700" rows="3" placeholder="Explique o problema para facilitar a análise."></textarea></label>
                    <p class="ccia-mat-note">Sua identidade não será exibida publicamente. O CCIA receberá a denúncia e decidirá se o material deve ser ocultado ou removido.</p>
                    <div class="ccia-mat-form-actions"><button type="button" class="ccia-mat-secondary" data-ccia-mat-close>Cancelar</button><button class="ccia-mat-button" type="submit">Enviar denúncia</button></div>
                </form>
            </dialog>
            <dialog class="ccia-mat-dialog ccia-mat-preview" data-ccia-mat-preview-dialog aria-label="Visualização do material">
                <div class="ccia-mat-preview-head"><strong data-ccia-mat-preview-title>Material</strong><button type="button" data-ccia-mat-close aria-label="Fechar visualização">×</button></div>
                <iframe title="Visualizar PDF CCIA" referrerpolicy="same-origin" data-ccia-mat-frame></iframe>
                <div class="ccia-mat-preview-actions"><a data-ccia-mat-download href="#">Baixar PDF</a><a data-ccia-mat-open-tab href="#" target="_blank" rel="noopener noreferrer">Abrir em nova aba</a></div>
            </dialog>
            <?php if ($recent): ?><div class="ccia-mat-mine"><h3>Minhas contribuições recentes</h3><div class="ccia-mat-mine-list">
                <?php foreach ($recent as $p): ?><p><strong><?php echo esc_html($p->post_title); ?></strong> <span><?php echo esc_html($p->post_status === 'publish' ? 'Publicado' : ($p->post_status === 'pending' ? 'Aguardando revisão' : 'Ocultado')); ?></span></p><?php endforeach; ?>
            </div></div><?php endif; ?>
        </section>
        <?php return (string) ob_get_clean();
    }

    public static function admin_menu(): void {
        add_menu_page('Materiais colaborativos CCIA', 'Materiais CCIA', self::CAP, 'ccia-materiais', [__CLASS__, 'admin_page'], 'dashicons-welcome-learn-more', 29);
    }

    public static function admin_page(): void {
        if (!current_user_can(self::CAP)) { wp_die('Sem permissão.', 'CCIA', ['response' => 403]); }
        $status = isset($_GET['situacao']) ? sanitize_key(wp_unslash($_GET['situacao'])) : 'denuncias';
        if (!in_array($status, ['denuncias', 'resolvidas', 'pending', 'publish', 'draft'], true)) { $status = 'denuncias'; }
        if (in_array($status, ['denuncias', 'resolvidas'], true)) { self::reports_admin_page($status); return; }
        $pg = isset($_GET['pg']) ? max(1, absint($_GET['pg'])) : 1;
        $query = new WP_Query(['post_type' => self::CPT, 'post_status' => $status, 'posts_per_page' => 30, 'paged' => $pg, 'orderby' => 'date', 'order' => 'DESC']);
        $counts = wp_count_posts(self::CPT);
        echo '<div class="wrap"><h1>Biblioteca Colaborativa CCIA — Moderação</h1><p>Materiais novos são publicados imediatamente e podem ser denunciados. Use Ocultar para tirar do catálogo sem apagar o registro; apenas administradores podem excluir definitivamente.</p>';
        $report_counts = wp_count_posts(self::REPORT_CPT);
        $tabs = ['denuncias' => 'Denúncias (' . (int) ($report_counts->pending ?? 0) . ')',
            'resolvidas' => 'Resolvidas (' . (int) ($report_counts->publish ?? 0) . ')',
            'publish' => 'Publicados', 'draft' => 'Ocultados', 'pending' => 'Pendentes antigas'];
        echo '<nav class="nav-tab-wrapper">';
        foreach ($tabs as $id => $label) {
            echo '<a class="nav-tab ' . ($id === $status ? 'nav-tab-active' : '') . '" href="' . esc_url(add_query_arg(['page' => 'ccia-materiais', 'situacao' => $id], admin_url('admin.php'))) . '">' . esc_html($label . ' (' . (int) ($counts->{$id} ?? 0) . ')') . '</a>';
        }
        echo '</nav><table class="widefat striped" style="margin-top:16px"><thead><tr><th>Material</th><th>Autor (interno)</th><th>Detalhes</th><th>Ações</th></tr></thead><tbody>';
        if (!$query->posts) { echo '<tr><td colspan="4">Nenhum material nesta situação.</td></tr>'; }
        foreach ($query->posts as $p) {
            $id = (int) $p->ID;
            $user = get_userdata($p->post_author);
            $kind = (string) get_post_meta($id, '_ccia_mat_kind', true);
            $type = (string) get_post_meta($id, '_ccia_mat_type', true);
            $subject = (string) get_post_meta($id, '_ccia_mat_subject_name', true);
            $teacher = (string) get_post_meta($id, '_ccia_mat_teacher', true);
            $link = (string) get_post_meta($id, '_ccia_mat_url', true);
            echo '<tr><td><strong>' . esc_html($p->post_title) . '</strong><p>' . esc_html($p->post_content) . '</p></td>';
            echo '<td>' . esc_html($user ? $user->display_name . ' (' . $user->user_email . ')' : 'Conta indisponível') . '</td>';
            echo '<td>' . esc_html($subject . ' · ' . (self::TYPES[$type] ?? $type) . ($teacher ? ' · ' . $teacher : '')) . '</td><td>';
            if ($kind === 'pdf' && self::path($id)) { echo '<a class="button" href="' . esc_url(self::pdf_url($id)) . '" target="_blank" rel="noopener noreferrer">Visualizar PDF</a> '; }
            if ($kind === 'link' && self::valid_url($link)) { echo '<a class="button" href="' . esc_url($link) . '" target="_blank" rel="noopener noreferrer nofollow">Ver link externo</a> '; }
            if ($p->post_status === 'pending') {
                foreach (['aprovar' => 'Aprovar', 'recusar' => 'Recusar'] as $decision => $label) {
                    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin:3px">';
                    echo '<input type="hidden" name="action" value="ccia_moderar_material"><input type="hidden" name="id" value="' . esc_attr((string) $id) . '"><input type="hidden" name="decisao" value="' . esc_attr($decision) . '">';
                    wp_nonce_field('ccia_moderar_material_' . $id);
                    echo '<button class="button ' . ($decision === 'aprovar' ? 'button-primary' : '') . '">' . esc_html($label) . '</button></form>';
                }
            }
            if (in_array($p->post_status, ['publish', 'draft'], true)) {
                $decision = $p->post_status === 'publish' ? 'ocultar' : 'restaurar';
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin:3px">';
                echo '<input type="hidden" name="action" value="ccia_moderar_material"><input type="hidden" name="id" value="' . esc_attr((string) $id) . '"><input type="hidden" name="decisao" value="' . esc_attr($decision) . '">';
                wp_nonce_field('ccia_moderar_material_' . $id);
                echo '<button class="button">' . ($decision === 'ocultar' ? 'Ocultar' : 'Restaurar') . '</button></form>';
            }
            if (current_user_can('manage_options')) {
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'Excluir permanentemente este material e seu arquivo?\')" style="display:inline-block;margin:3px">';
                echo '<input type="hidden" name="action" value="ccia_excluir_material"><input type="hidden" name="id" value="' . esc_attr((string) $id) . '">';
                wp_nonce_field('ccia_excluir_material_' . $id);
                echo '<button class="button" style="color:#b32d2e;border-color:#b32d2e">Excluir</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        if ($query->max_num_pages > 1) {
            echo '<p class="tablenav-pages">';
            if ($pg > 1) { echo '<a class="button" href="' . esc_url(add_query_arg(['page'=>'ccia-materiais','situacao'=>$status,'pg'=>$pg-1],admin_url('admin.php'))) . '">Anterior</a> '; }
            echo esc_html($pg . ' de ' . (int) $query->max_num_pages);
            if ($pg < (int) $query->max_num_pages) { echo ' <a class="button" href="' . esc_url(add_query_arg(['page'=>'ccia-materiais','situacao'=>$status,'pg'=>$pg+1],admin_url('admin.php'))) . '">Próxima</a>'; }
            echo '</p>';
        }
        echo '<p>Os PDFs ficam criptografados em wp-content. Preserve os arquivos e os salts do WordPress nos backups.</p></div>';
    }

    public static function moderate(): void {
        if (!current_user_can(self::CAP)) { wp_die('Sem permissão.', 'CCIA', ['response' => 403]); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Método não permitido.', 'CCIA', ['response' => 405]); }
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        check_admin_referer('ccia_moderar_material_' . $id);
        $decision = isset($_POST['decisao']) ? sanitize_key(wp_unslash($_POST['decisao'])) : '';
        $post = get_post($id);
        if (!$post || $post->post_type !== self::CPT || !in_array($decision, ['aprovar','recusar','ocultar','restaurar'], true) ||
            !(($post->post_status === 'pending' && in_array($decision, ['aprovar', 'recusar'], true)) ||
            ($post->post_status === 'publish' && $decision === 'ocultar') ||
            ($post->post_status === 'draft' && $decision === 'restaurar'))) {
            wp_die('Material inválido ou já revisado.', 'CCIA', ['response' => 400]);
        }
        if (in_array($decision, ['aprovar', 'restaurar'], true)) {
            $kind = get_post_meta($id, '_ccia_mat_kind', true);
            if ($kind === 'pdf' && !self::path($id)) { wp_die('Arquivo protegido ausente. Aprovação bloqueada.', 'CCIA', ['response' => 409]); }
            if ($kind === 'link' && !self::valid_url((string) get_post_meta($id, '_ccia_mat_url', true))) {
                wp_die('Link inválido. Aprovação bloqueada.', 'CCIA', ['response' => 409]);
            }
        }
        $new = wp_update_post(['ID' => $id, 'post_status' => in_array($decision, ['aprovar', 'restaurar'], true) ? 'publish' : 'draft'], true);
        if (!$new || is_wp_error($new)) { wp_die('Erro na moderação.', 'CCIA', ['response' => 500]); }
        update_post_meta($id, '_ccia_mat_moderador', get_current_user_id());
        update_post_meta($id, '_ccia_mat_data_moderacao', current_time('mysql'));
        wp_safe_redirect(add_query_arg(['page' => 'ccia-materiais', 'situacao' => in_array($decision, ['aprovar', 'restaurar'], true) ? 'publish' : 'draft', 'revisao' => 'ok'], admin_url('admin.php')));
        exit;
    }

    /** Recebe denúncia de uma conta permitida, sem expor identidade publicamente. */
    public static function report(): void {
        if (!self::allowed()) { self::deny(); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Método não permitido.', 'CCIA', ['response' => 405]); }
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        check_admin_referer('ccia_denunciar_material_' . $id);
        $post = get_post($id);
        $reason = isset($_POST['motivo']) && is_string($_POST['motivo']) ? sanitize_key(wp_unslash($_POST['motivo'])) : '';
        $details = isset($_POST['detalhes']) && is_string($_POST['detalhes'])
            ? trim(sanitize_textarea_field(wp_unslash($_POST['detalhes']))) : '';
        if (!$post || $post->post_type !== self::CPT || $post->post_status !== 'publish' ||
            !isset(self::REASONS[$reason]) || self::size($details) > 700) { self::bounce('denuncia_invalida'); }
        $uid = get_current_user_id();
        $already = get_posts(['post_type' => self::REPORT_CPT, 'post_status' => 'pending',
            'author' => $uid, 'post_parent' => $id, 'posts_per_page' => 1, 'fields' => 'ids']);
        if ($already) { self::bounce('denuncia_repetida'); }
        $key = 'ccia_mat_reports_' . $uid;
        if ((int) get_transient($key) >= 8) { self::bounce('denuncia_limite'); }
        $report_id = wp_insert_post([
            'post_type' => self::REPORT_CPT, 'post_status' => 'pending', 'post_author' => $uid,
            'post_parent' => $id, 'post_title' => 'Denúncia: ' . $post->post_title,
        ], true);
        if (is_wp_error($report_id) || !$report_id) { self::bounce('erro'); }
        update_post_meta($report_id, '_ccia_mat_reason', $reason);
        update_post_meta($report_id, '_ccia_mat_details', $details);
        set_transient($key, (int) get_transient($key) + 1, HOUR_IN_SECONDS);
        self::bounce('denuncia_enviada');
    }

    private static function resolve_reports_for_material(int $material_id, string $result): void {
        $ids = get_posts(['post_type' => self::REPORT_CPT, 'post_status' => 'pending',
            'post_parent' => $material_id, 'posts_per_page' => -1, 'fields' => 'ids']);
        foreach ($ids as $rid) {
            $rid = (int) $rid;
            update_post_meta($rid, '_ccia_mat_report_result', $result);
            update_post_meta($rid, '_ccia_mat_report_moderator', get_current_user_id());
            update_post_meta($rid, '_ccia_mat_report_date', current_time('mysql'));
            wp_update_post(['ID' => $rid, 'post_status' => 'publish']);
        }
    }

    public static function review_report(): void {
        if (!current_user_can(self::CAP)) { wp_die('Sem permissão.', 'CCIA', ['response' => 403]); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Método não permitido.', 'CCIA', ['response' => 405]); }
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        check_admin_referer('ccia_revisar_denuncia_' . $id);
        $decision = isset($_POST['decisao']) ? sanitize_key(wp_unslash($_POST['decisao'])) : '';
        $report = get_post($id);
        if (!$report || $report->post_type !== self::REPORT_CPT || $report->post_status !== 'pending' ||
            !in_array($decision, ['ocultar', 'descartar'], true)) { wp_die('Denúncia inválida ou já resolvida.', 'CCIA', ['response' => 400]); }
        if ($decision === 'ocultar') {
            $material = get_post((int) $report->post_parent);
            if (!$material || $material->post_type !== self::CPT) {
                wp_die('Material não encontrado. Use Descartar para encerrar o registro.', 'CCIA', ['response' => 404]);
            }
            if ($material->post_status === 'publish') {
                $done = wp_update_post(['ID' => $material->ID, 'post_status' => 'draft'], true);
                if (is_wp_error($done) || !$done) { wp_die('Falha ao ocultar material.', 'CCIA', ['response' => 500]); }
            }
            self::resolve_reports_for_material((int) $material->ID, 'material_ocultado');
        } else {
            update_post_meta($id, '_ccia_mat_report_result', 'sem_acao');
            update_post_meta($id, '_ccia_mat_report_moderator', get_current_user_id());
            update_post_meta($id, '_ccia_mat_report_date', current_time('mysql'));
            $done = wp_update_post(['ID' => $id, 'post_status' => 'publish'], true);
            if (is_wp_error($done) || !$done) { wp_die('Falha ao concluir denúncia.', 'CCIA', ['response' => 500]); }
        }
        wp_safe_redirect(add_query_arg(['page' => 'ccia-materiais', 'situacao' => 'denuncias', 'revisao' => 'ok'], admin_url('admin.php')));
        exit;
    }

    private static function reports_admin_page(string $status): void {
        $open = $status === 'denuncias';
        $page = isset($_GET['pg']) ? max(1, absint($_GET['pg'])) : 1;
        $query = new WP_Query(['post_type' => self::REPORT_CPT, 'post_status' => $open ? 'pending' : 'publish',
            'posts_per_page' => 30, 'paged' => $page, 'orderby' => 'date', 'order' => 'DESC']);
        $counts = wp_count_posts(self::CPT);
        $report_counts = wp_count_posts(self::REPORT_CPT);
        $tabs = ['denuncias' => 'Denúncias (' . (int) ($report_counts->pending ?? 0) . ')',
            'resolvidas' => 'Resolvidas (' . (int) ($report_counts->publish ?? 0) . ')',
            'publish' => 'Publicados (' . (int) ($counts->publish ?? 0) . ')',
            'draft' => 'Ocultados (' . (int) ($counts->draft ?? 0) . ')',
            'pending' => 'Pendentes antigas (' . (int) ($counts->pending ?? 0) . ')'];
        echo '<div class="wrap"><h1>Biblioteca Colaborativa CCIA — Denúncias</h1><p>Materiais novos são publicados imediatamente. Analise a denúncia, o arquivo ou o link antes de decidir. Ocultar retira o material da biblioteca, sem apagar o PDF; a exclusão definitiva está na aba Ocultados e é restrita a administradores.</p>';
        echo '<nav class="nav-tab-wrapper">';
        foreach ($tabs as $tab => $label) {
            echo '<a class="nav-tab ' . ($tab === $status ? 'nav-tab-active' : '') . '" href="' . esc_url(add_query_arg(['page' => 'ccia-materiais', 'situacao' => $tab], admin_url('admin.php'))) . '">' . esc_html($label) . '</a>';
        }
        echo '</nav><table class="widefat striped" style="margin-top:16px"><thead><tr><th>Material</th><th>Denúncia</th><th>Enviada por (interno)</th><th>Ações</th></tr></thead><tbody>';
        if (!$query->posts) { echo '<tr><td colspan="4">Nenhuma denúncia nesta situação.</td></tr>'; }
        foreach ($query->posts as $r) {
            $id = (int) $r->ID;
            $material = get_post((int) $r->post_parent);
            $reporter = get_userdata((int) $r->post_author);
            $reason = (string) get_post_meta($id, '_ccia_mat_reason', true);
            $details = (string) get_post_meta($id, '_ccia_mat_details', true);
            $kind = $material ? (string) get_post_meta($material->ID, '_ccia_mat_kind', true) : '';
            $url = $material ? (string) get_post_meta($material->ID, '_ccia_mat_url', true) : '';
            echo '<tr><td><strong>' . esc_html($material ? $material->post_title : $r->post_title . ' (material excluído)') . '</strong><p>' . esc_html($material ? 'Situação: ' . ($material->post_status === 'publish' ? 'Publicado' : 'Ocultado') : 'Registro excluído') . '</p></td>';
            echo '<td><strong>' . esc_html(self::REASONS[$reason] ?? 'Outro motivo') . '</strong><p style="white-space:pre-wrap">' . esc_html($details) . '</p>';
            if (!$open) { echo '<small>Resultado: ' . esc_html((string) get_post_meta($id, '_ccia_mat_report_result', true)) . '</small>'; }
            echo '</td><td>' . esc_html($reporter ? $reporter->display_name . ' (' . $reporter->user_email . ')' : 'Conta indisponível') . '</td><td>';
            if ($material && $kind === 'pdf' && self::path((int) $material->ID)) {
                echo '<a class="button" target="_blank" rel="noopener noreferrer" href="' . esc_url(self::pdf_url((int) $material->ID)) . '">Ver PDF</a> ';
            } elseif ($material && $kind === 'link' && self::valid_url($url)) {
                echo '<a class="button" target="_blank" rel="noopener noreferrer nofollow" href="' . esc_url($url) . '">Ver link</a> ';
            }
            if ($open) {
                foreach (['ocultar' => 'Ocultar material', 'descartar' => 'Descartar denúncia'] as $decision => $label) {
                    if (!$material && $decision === 'ocultar') { continue; }
                    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin:3px">';
                    echo '<input type="hidden" name="action" value="ccia_revisar_denuncia"><input type="hidden" name="id" value="' . esc_attr((string) $id) . '"><input type="hidden" name="decisao" value="' . esc_attr($decision) . '">';
                    wp_nonce_field('ccia_revisar_denuncia_' . $id);
                    echo '<button class="button ' . ($decision === 'ocultar' ? 'button-primary' : '') . '">' . esc_html($label) . '</button></form>';
                }
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        if ($query->max_num_pages > 1) {
            echo '<p class="tablenav-pages">';
            if ($page > 1) { echo '<a class="button" href="' . esc_url(add_query_arg(['page'=>'ccia-materiais','situacao'=>$status,'pg'=>$page-1],admin_url('admin.php'))) . '">Anterior</a> '; }
            echo esc_html($page . ' de ' . (int) $query->max_num_pages);
            if ($page < (int) $query->max_num_pages) { echo ' <a class="button" href="' . esc_url(add_query_arg(['page'=>'ccia-materiais','situacao'=>$status,'pg'=>$page+1],admin_url('admin.php'))) . '">Próxima</a>'; }
            echo '</p>';
        }
        echo '</div>';
    }

    public static function delete(): void {
        if (!current_user_can('manage_options')) { wp_die('Somente administradores podem excluir definitivamente.', 'CCIA', ['response' => 403]); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Método não permitido.', 'CCIA', ['response' => 405]); }
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        check_admin_referer('ccia_excluir_material_' . $id);
        $post = get_post($id);
        if (!$post || $post->post_type !== self::CPT) { wp_die('Registro não encontrado.', 'CCIA', ['response' => 404]); }
        if ((string) get_post_meta($id, '_ccia_mat_kind', true) === 'pdf') {
            $name = (string) get_post_meta($id, '_ccia_mat_file', true);
            if (!preg_match('/\A[a-f0-9]{40}\.bin\z/', $name)) { wp_die('Nome de arquivo inválido.', 'CCIA', ['response' => 409]); }
            $dir = self::storage();
            if (!$dir) { wp_die('Armazenamento privado indisponível.', 'CCIA', ['response' => 409]); }
            $file = $dir . DIRECTORY_SEPARATOR . $name;
            if (is_file($file) && !@unlink($file)) { wp_die('Falha ao excluir arquivo.', 'CCIA', ['response' => 500]); }
        }
        // Preserva as denúncias resolvidas como trilha interna de moderação.
        self::resolve_reports_for_material($id, 'material_excluido');
        if (!wp_delete_post($id, true)) { wp_die('Falha ao remover registro.', 'CCIA', ['response' => 500]); }
        wp_safe_redirect(add_query_arg(['page' => 'ccia-materiais', 'situacao' => $post->post_status, 'excluido' => 'ok'], admin_url('admin.php')));
        exit;
    }
}
