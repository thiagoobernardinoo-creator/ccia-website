<?php
/** Biblioteca de provas com revisão prévia. Arquivos fora da pasta pública WordPress. */
if (!defined('ABSPATH')) { exit; }

final class CCIA_Biblioteca_Provas {
    private const CPT = 'ccia_prova';
    private const CAP = 'ccia_moderar_provas';
    private const MAX_BYTES = 8388608; // 8 MiB.

    public static function init(): void {
        add_action('init', [__CLASS__, 'register_type']);
        add_action('init', [__CLASS__, 'ensure_roles'], 20);
        add_shortcode('ccia_biblioteca_provas', [__CLASS__, 'render']);
        add_action('admin_post_ccia_enviar_prova', [__CLASS__, 'handle_upload']);
        add_action('admin_post_nopriv_ccia_enviar_prova', [__CLASS__, 'deny_upload']);
        add_action('admin_post_ccia_baixar_prova', [__CLASS__, 'handle_download']);
        add_action('admin_post_nopriv_ccia_baixar_prova', [__CLASS__, 'deny_download']);
        add_action('admin_post_ccia_moderar_prova', [__CLASS__, 'handle_moderation']);
        add_action('admin_post_ccia_excluir_prova', [__CLASS__, 'handle_delete']);
        add_action('admin_menu', [__CLASS__, 'admin_menu']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'assets']);
    }

    public static function register_type(): void {
        register_post_type(self::CPT, [
            'labels' => ['name' => 'Provas CCIA', 'singular_name' => 'Prova CCIA'],
            'public' => false,
            'publicly_queryable' => false,
            'exclude_from_search' => true,
            'show_ui' => false,
            'show_in_rest' => false,
            'rewrite' => false,
            'query_var' => false,
            'supports' => ['title', 'author'],
        ]);
    }

    /** A substituição do ZIP pode não executar activation_hook; configuração versionada. */
    public static function ensure_roles(): void {
        if (get_option('ccia_provas_roles_v05') === '1') { return; }
        $administrator = get_role('administrator');
        if ($administrator) { $administrator->add_cap(self::CAP); }
        $reviewer = get_role('ccia_revisor_provas');
        if (!$reviewer) {
            add_role('ccia_revisor_provas', 'Revisor de Provas CCIA', ['read' => true, self::CAP => true]);
        } else { $reviewer->add_cap(self::CAP); }
        update_option('ccia_provas_roles_v05', '1', false);
    }

    private static function allowed(): bool {
        if (!is_user_logged_in()) { return false; }
        if (current_user_can(self::CAP) || current_user_can('manage_options')) { return true; }
        $u = wp_get_current_user();
        if (!in_array('ccia_estudante', (array) $u->roles, true)) { return false; }
        $parts = explode('@', strtolower((string) $u->user_email));
        return count($parts) === 2 && $parts[1] === 'estudante.ufscar.br' &&
            get_user_meta($u->ID, '_ccia_email_verificado', true) === '1';
    }

    private static function root(): string {
        // FALHA FECHADA: não usar uploads públicos como fallback.
        $web_root = realpath(ABSPATH);
        if (!$web_root || !is_dir($web_root)) { return ''; }
        $name = 'ccia-arquivos-privados-' . substr(hash('sha256', $web_root), 0, 12);
        $folder = dirname($web_root) . DIRECTORY_SEPARATOR . $name;
        if (!is_dir($folder) && !wp_mkdir_p($folder)) { return ''; }
        $path = realpath($folder);
        if (!$path || !is_dir($path) || !is_writable($path)) { return ''; }
        $root_norm = rtrim(wp_normalize_path($web_root), '/') . '/';
        $path_norm = rtrim(wp_normalize_path($path), '/') . '/';
        if (strpos($path_norm, $root_norm) === 0 || $path_norm === $root_norm) { return ''; }
        return $path;
    }

    /** Alternativa para ambientes locais que não permitem escrever acima do WordPress.
     *  PDFs na pasta wp-content ficam SEMPRE criptografados; nunca guardamos PDF aberto ali.
     */
    private static function encrypted_root(): string {
        if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt') ||
            !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) { return ''; }
        $content = realpath(WP_CONTENT_DIR);
        if (!$content || !is_dir($content)) { return ''; }
        $folder = $content . DIRECTORY_SEPARATOR . 'ccia-provas-criptografadas';
        if (!is_dir($folder) && !wp_mkdir_p($folder)) { return ''; }
        $path = realpath($folder);
        if (!$path || !is_dir($path) || !is_writable($path) ||
            wp_normalize_path(dirname($path)) !== wp_normalize_path($content)) { return ''; }
        // Defesa adicional quando o servidor respeita os arquivos de configuração.
        $guards = [
            'index.php' => '<?php http_response_code(403); exit;',
            '.htaccess' => "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
            'web.config' => '<?xml version="1.0" encoding="UTF-8"?><configuration><system.webServer><security><requestFiltering><hiddenSegments><add segment="ccia-provas-criptografadas" /></hiddenSegments></requestFiltering></security></system.webServer></configuration>',
        ];
        foreach ($guards as $name => $data) {
            if (!is_file($path . DIRECTORY_SEPARATOR . $name)) {
                @file_put_contents($path . DIRECTORY_SEPARATOR . $name, $data, LOCK_EX);
            }
        }
        return $path;
    }

    private static function file_key(): string {
        // As chaves ficam fora do diretório de arquivos. Preservar os salts nos backups.
        return hash('sha256', 'CCIA_PROVAS_V1|' . wp_salt('auth') . '|' . wp_salt('secure_auth'), true);
    }

    private static function encrypt_pdf(string $pdf): ?string {
        $nonce = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($pdf, 'aes-256-gcm', self::file_key(), OPENSSL_RAW_DATA,
            $nonce, $tag, 'CCIA_PROVAS_V1', 16);
        if ($ciphertext === false || strlen($tag) !== 16) { return null; }
        return 'CCIAB1' . $nonce . $tag . $ciphertext;
    }

    private static function decrypt_pdf(string $blob): ?string {
        if (strlen($blob) < 39 || substr($blob, 0, 6) !== 'CCIAB1') { return null; }
        $plain = openssl_decrypt(substr($blob, 34), 'aes-256-gcm', self::file_key(),
            OPENSSL_RAW_DATA, substr($blob, 6, 12), substr($blob, 18, 16), 'CCIA_PROVAS_V1');
        return is_string($plain) && substr($plain, 0, 5) === '%PDF-' ? $plain : null;
    }

    private static function file_for(int $id): string {
        $filename = (string) get_post_meta($id, '_ccia_prova_file', true);
        if (!preg_match('/\A[a-f0-9]{40}\.(?:pdf|bin)\z/', $filename)) { return ''; }
        $encrypted = substr($filename, -4) === '.bin';
        $dir = $encrypted ? self::encrypted_root() : self::root();
        if (!$dir) { return ''; }
        $path = $dir . DIRECTORY_SEPARATOR . $filename;
        return is_file($path) && is_readable($path) ? $path : '';
    }

    private static function subjects(): array {
        $courses = ['bcc' => [], 'bcdia' => []];
        foreach (['bcc', 'bcdia'] as $course) {
            $base = WP_PLUGIN_DIR . '/ccia-fluxograma-' . $course . '/assets/data/';
            $raw = $base . $course . '.json';
            $opt = $base . 'optativas.json';
            if (!is_readable($raw) || !is_readable($opt)) { continue; }
            $curr = json_decode((string) file_get_contents($raw), true);
            $catalog = json_decode((string) file_get_contents($opt), true);
            if (!is_array($curr) || !is_array($catalog)) { continue; }
            $names = [];
            foreach (($curr['disciplinas'] ?? []) as $item) {
                if (!empty($item['nome'])) { $names[] = (string) $item['nome']; }
            }
            foreach (['formacao_tecnologica', 'formacao_complementar'] as $group) {
                foreach (($catalog[$group] ?? []) as $item) {
                    if (!empty($item['nome'])) { $names[] = (string) $item['nome']; }
                }
            }
            $names = array_values(array_unique($names));
            sort($names, SORT_NATURAL | SORT_FLAG_CASE);
            $courses[$course] = $names;
        }
        return $courses;
    }

    public static function assets(): void {
        wp_enqueue_style('ccia-provas', plugin_dir_url(dirname(__DIR__) . '/ccia-portal-do-estudante.php') . 'assets/provas.css', [], '0.5.4');
        wp_enqueue_script('ccia-provas', plugin_dir_url(dirname(__DIR__) . '/ccia-portal-do-estudante.php') . 'assets/provas.js', [], '0.5.4', true);
        wp_localize_script('ccia-provas', 'CCIA_PROVAS_DATA', ['subjects' => self::subjects()]);
    }

    public static function deny_upload(): void {
        wp_die('Faça login com sua conta institucional confirmada.', 'CCIA', ['response' => 403]);
    }
    public static function deny_download(): void {
        wp_die('Entre na sua conta para baixar provas.', 'CCIA', ['response' => 403]);
    }

    private static function redirect_status(string $code): void {
        $url = wp_get_referer();
        $url = wp_validate_redirect($url ?: '', home_url('/'));
        $url = remove_query_arg('ccia_prova', $url);
        wp_safe_redirect(add_query_arg('ccia_prova', $code, $url));
        exit;
    }

    public static function handle_upload(): void {
        if (!self::allowed()) { wp_die('E-mail institucional não verificado ou acesso não autorizado.', 'CCIA', ['response' => 403]); }
        check_admin_referer('ccia_enviar_prova', 'ccia_prova_nonce');
        if (!empty($_POST['ccia_prova_website'])) { self::redirect_status('enviada'); }
        $course = isset($_POST['ccia_prova_curso']) ? sanitize_key(wp_unslash($_POST['ccia_prova_curso'])) : '';
        $subject = isset($_POST['ccia_prova_disciplina']) ? sanitize_text_field(wp_unslash($_POST['ccia_prova_disciplina'])) : '';
        $year = isset($_POST['ccia_prova_ano']) ? absint($_POST['ccia_prova_ano']) : 0;
        $type = isset($_POST['ccia_prova_tipo']) ? sanitize_key(wp_unslash($_POST['ccia_prova_tipo'])) : '';
        $teacher = isset($_POST['ccia_prova_professor']) ? sanitize_text_field(wp_unslash($_POST['ccia_prova_professor'])) : '';
        $teacher = function_exists('mb_substr') ? mb_substr($teacher, 0, 100) : substr($teacher, 0, 100);
        $teacher = trim((string) (preg_replace('/\s+/u', ' ', $teacher) ?? $teacher));
        $notes = isset($_POST['ccia_prova_observacoes']) ? sanitize_textarea_field(wp_unslash($_POST['ccia_prova_observacoes'])) : '';
        $notes = function_exists('mb_substr') ? mb_substr($notes, 0, 500) : substr($notes, 0, 500);
        $types = self::types();
        $subjects = self::subjects();
        if (!isset($subjects[$course]) || !$subjects[$course] || !in_array($subject, $subjects[$course], true) ||
            !isset($types[$type]) || $year < 2000 || $year > ((int) gmdate('Y') + 1)) {
            self::redirect_status('dados');
        }
        // Obrigatório também no servidor: não confiar apenas no required do navegador.
        if ($teacher === '') { self::redirect_status('professor'); }
        if (empty($_POST['ccia_prova_permissao'])) { self::redirect_status('permissao'); }
        if (empty($_FILES['ccia_prova_pdf']) || !is_array($_FILES['ccia_prova_pdf'])) { self::redirect_status('arquivo'); }
        $file = $_FILES['ccia_prova_pdf'];
        if (is_array($file['name'] ?? null) || (int) ($file['error'] ?? -1) !== UPLOAD_ERR_OK ||
            (int) ($file['size'] ?? 0) < 1 || (int) ($file['size'] ?? 0) > self::MAX_BYTES ||
            strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'pdf' ||
            !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            self::redirect_status('arquivo');
        }
        $tmp = (string) $file['tmp_name'];
        $handle = @fopen($tmp, 'rb');
        $signature = $handle ? fread($handle, 5) : '';
        if ($handle) { fclose($handle); }
        if ($signature !== '%PDF-') { self::redirect_status('arquivo'); }
        if (class_exists('finfo')) {
            $fi = new finfo(FILEINFO_MIME_TYPE);
            $mime = $fi->file($tmp);
            if ($mime !== 'application/pdf' && $mime !== 'application/x-pdf') { self::redirect_status('arquivo'); }
        }
        $dir = self::root();
        $encrypted = false;
        if (!$dir) { $dir = self::encrypted_root(); $encrypted = true; }
        if (!$dir) { self::redirect_status('armazenamento'); }
        $filename = bin2hex(random_bytes(20)) . ($encrypted ? '.bin' : '.pdf');
        $dest = $dir . DIRECTORY_SEPARATOR . $filename;
        if ($encrypted) {
            $plain = @file_get_contents($tmp);
            $sealed = is_string($plain) ? self::encrypt_pdf($plain) : null;
            unset($plain);
            if ($sealed === null) { self::redirect_status('armazenamento'); }
            $written = @file_put_contents($dest, $sealed, LOCK_EX);
            if ($written !== strlen($sealed)) { @unlink($dest); self::redirect_status('armazenamento'); }
            unset($sealed);
        } elseif (!move_uploaded_file($tmp, $dest)) { self::redirect_status('armazenamento'); }
        @chmod($dest, 0600);
        $title = $subject . ' — ' . $types[$type] . ' (' . $year . ')';
        $id = wp_insert_post([
            'post_type' => self::CPT,
            'post_status' => 'pending',
            'post_title' => wp_strip_all_tags($title),
            'post_author' => get_current_user_id(),
            'post_content' => '',
        ], true);
        if (is_wp_error($id) || !$id) {
            @unlink($dest);
            self::redirect_status('erro');
        }
        foreach ([
            '_ccia_prova_file' => $filename,
            '_ccia_prova_curso' => $course,
            '_ccia_prova_disciplina' => $subject,
            '_ccia_prova_ano' => (string) $year,
            '_ccia_prova_tipo' => $type,
            '_ccia_prova_professor' => $teacher,
            '_ccia_prova_observacoes' => $notes,
        ] as $meta_key => $meta_value) {
            update_post_meta((int) $id, $meta_key, $meta_value);
        }
        self::redirect_status('enviada');
    }

    private static function types(): array {
        return [
            'p1' => 'P1', 'p2' => 'P2', 'p3' => 'P3', 'p4' => 'P4',
            'substitutiva' => 'Substitutiva', 'recuperacao' => 'Recuperação',
            'lista' => 'Lista de exercícios', 'outro' => 'Outro',
        ];
    }

    /** A mesma autorização protege a pré-visualização e o download explícito. */
    private static function download_url(int $id, bool $preview = false): string {
        return wp_nonce_url(add_query_arg([
            'action' => 'ccia_baixar_prova',
            'id' => $id,
            'visualizar' => $preview ? '1' : '0',
        ], admin_url('admin-post.php')), 'ccia_baixar_prova_' . $id);
    }

    public static function handle_download(): void {
        if (!self::allowed()) { self::deny_download(); }
        $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
        check_admin_referer('ccia_baixar_prova_' . $id);
        $post = get_post($id);
        if (!$post || $post->post_type !== self::CPT) { wp_die('Documento indisponível.', 'CCIA', ['response' => 404]); }
        if ($post->post_status !== 'publish' && !current_user_can(self::CAP) && !current_user_can('manage_options')) {
            wp_die('A prova ainda não foi aprovada.', 'CCIA', ['response' => 403]);
        }
        $path = self::file_for($id);
        if (!$path) { wp_die('Arquivo indisponível.', 'CCIA', ['response' => 404]); }
        $encrypted = substr($path, -4) === '.bin';
        $plain = null;
        if ($encrypted) {
            $blob = @file_get_contents($path);
            $plain = is_string($blob) ? self::decrypt_pdf($blob) : null;
            unset($blob);
            if ($plain === null) { wp_die('Não foi possível abrir o arquivo protegido.', 'CCIA', ['response' => 404]); }
        }
        while (ob_get_level() > 0) { ob_end_clean(); }
        nocache_headers();
        // No modo visualizar, o visualizador nativo do navegador abre o PDF
        // no modal/aba, sem disparar a ação de salvar em Downloads.
        $preview = isset($_GET['visualizar']) && $_GET['visualizar'] === '1';
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . ($preview ? 'inline' : 'attachment') . '; filename="prova-ccia-' . $id . '.pdf"');
        header('Content-Length: ' . (string) ($encrypted ? strlen($plain) : filesize($path)));
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: same-origin');
        if ($encrypted) { echo $plain; } else { readfile($path); }
        exit;
    }

    private static function notice(): string {
        $code = isset($_GET['ccia_prova']) ? sanitize_key(wp_unslash($_GET['ccia_prova'])) : '';
        $messages = [
            'enviada' => 'Recebemos sua contribuição! A equipe do CCIA fará a análise antes de disponibilizá-la.',
            'dados' => 'Confira curso, disciplina, ano e tipo de avaliação.',
            'professor' => 'Informe o nome do(a) professor(a) responsável pela avaliação.',
            'arquivo' => 'Envie um PDF válido com até 8 MB.',
            'permissao' => 'Confirme que você tem autorização para compartilhar o material e que removeu dados pessoais.',
            'armazenamento' => 'Não foi possível gravar o PDF em local protegido. Avise a equipe do CCIA.',
            'erro' => 'Não foi possível registrar a prova. Tente novamente.',
        ];
        return isset($messages[$code]) ? '<p class="ccia-prova-notice" role="status">' . esc_html($messages[$code]) . '</p>' : '';
    }

    public static function render(): string {
        if (!self::allowed()) {
            return '<section class="ccia-provas-library"><div class="ccia-provas-locked"><span class="ccia-provas-eyebrow">PORTAL DO ESTUDANTE</span><h2>Biblioteca de provas antigas</h2><p>Entre na sua conta institucional confirmada para consultar ou enviar provas. Os materiais enviados por estudantes passam por aprovação do CCIA.</p><p>Se você já tem uma conta, acesse a página Entrar no CCIA.</p></div></section>';
        }
        $subjects = self::subjects();
        $course = isset($_GET['ccia_busca_curso']) ? sanitize_key(wp_unslash($_GET['ccia_busca_curso'])) : '';
        if ($course && !in_array($course, ['bcc', 'bcdia'], true)) { $course = ''; }
        $year_filter = isset($_GET['ccia_filtro_ano']) ? absint($_GET['ccia_filtro_ano']) : 0;
        $type_filter = isset($_GET['ccia_filtro_tipo']) ? sanitize_key(wp_unslash($_GET['ccia_filtro_tipo'])) : '';
        $teacher_filter = isset($_GET['ccia_filtro_professor']) ? sanitize_text_field(wp_unslash($_GET['ccia_filtro_professor'])) : '';
        $teacher_filter = trim(function_exists('mb_substr') ? mb_substr($teacher_filter, 0, 80) : substr($teacher_filter, 0, 80));
        if ($year_filter && ($year_filter < 2000 || $year_filter > (int)gmdate('Y')+1)) { $year_filter = 0; }
        if ($type_filter && !isset(self::types()[$type_filter])) { $type_filter = ''; }
        $query = isset($_GET['ccia_busca']) ? sanitize_text_field(wp_unslash($_GET['ccia_busca'])) : '';
        $query = function_exists('mb_substr') ? mb_substr($query, 0, 80) : substr($query, 0, 80);
        $pg = isset($_GET['ccia_pg']) ? max(1, absint($_GET['ccia_pg'])) : 1;
        $args = ['post_type' => self::CPT, 'post_status' => 'publish', 'posts_per_page' => 20, 'paged' => $pg,
                 'orderby' => 'date', 'order' => 'DESC', 's' => $query];
        if ($course || $year_filter || $type_filter || $teacher_filter !== '') {
            $args['meta_query'] = ['relation' => 'AND'];
            if ($course) { $args['meta_query'][] = ['key' => '_ccia_prova_curso', 'value' => $course]; }
            if ($year_filter) { $args['meta_query'][] = ['key' => '_ccia_prova_ano', 'value' => (string) $year_filter]; }
            if ($type_filter) { $args['meta_query'][] = ['key' => '_ccia_prova_tipo', 'value' => $type_filter]; }
            if ($teacher_filter !== '') { $args['meta_query'][] = [
                'key' => '_ccia_prova_professor', 'value' => $teacher_filter, 'compare' => 'LIKE'
            ]; }
        }
        $approved = new WP_Query($args);
        $recent = get_posts(['post_type' => self::CPT, 'post_status' => ['pending', 'draft', 'publish'],
                             'author' => get_current_user_id(), 'posts_per_page' => 15, 'orderby' => 'date', 'order' => 'DESC']);
        $types = self::types();
        ob_start(); ?>
        <section class="ccia-provas-library" aria-label="Biblioteca de provas antigas">
            <div class="ccia-provas-header"><span class="ccia-provas-eyebrow">CCIA · ACERVO COLABORATIVO</span><h2>Provas antigas, organizadas por disciplina.</h2><p>Encontre avaliações de outras turmas e contribua com o acervo. Publicamos apenas materiais revisados pela equipe do CCIA.</p></div>
            <?php echo self::notice(); // Escaping executado em notice(). ?>
            <div class="ccia-provas-grid">
                <div class="ccia-provas-section">
                    <h3>Explorar o acervo</h3>
                    <form method="get" class="ccia-provas-search" action="<?php echo esc_url(get_permalink()); ?>">
                        <?php if (!get_option('permalink_structure') && is_page()): ?><input type="hidden" name="page_id" value="<?php echo esc_attr((string) get_queried_object_id()); ?>"><?php endif; ?>
                        <label>Pesquisar disciplina ou avaliação<input name="ccia_busca" type="search" value="<?php echo esc_attr($query); ?>" placeholder="Ex.: Banco de Dados, P1..."></label>
                        <label>Professor(a)<input name="ccia_filtro_professor" type="search" maxlength="80" value="<?php echo esc_attr($teacher_filter); ?>" placeholder="Buscar pelo nome do docente"></label>
                        <label>Curso<select name="ccia_busca_curso"><option value="">Ambos os cursos</option><option value="bcc" <?php selected($course, 'bcc'); ?>>BCC</option><option value="bcdia" <?php selected($course, 'bcdia'); ?>>BCDIA</option></select></label>
                        <label>Ano<select name="ccia_filtro_ano"><option value="">Todos os anos</option><?php for ($y=(int)gmdate('Y')+1; $y>=2000; $y--): ?><option value="<?php echo esc_attr((string)$y); ?>" <?php selected($year_filter, $y); ?>><?php echo esc_html((string)$y); ?></option><?php endfor; ?></select></label>
                        <label>Tipo<select name="ccia_filtro_tipo"><option value="">Todos os tipos</option><?php foreach (self::types() as $key => $value): ?><option value="<?php echo esc_attr($key); ?>" <?php selected($type_filter, $key); ?>><?php echo esc_html($value); ?></option><?php endforeach; ?></select></label>
                        <button type="submit">Buscar</button>
                        <?php if ($query || $course || $year_filter || $type_filter || $teacher_filter !== ''): ?><a class="ccia-provas-clear" href="<?php echo esc_url(get_permalink()); ?>">Limpar</a><?php endif; ?>
                    </form>
                    <p class="ccia-provas-count"><?php echo esc_html(number_format_i18n($approved->found_posts)); ?> arquivo(s) aprovado(s)</p>
                    <?php if ($approved->have_posts()): ?>
                    <div class="ccia-provas-results">
                        <?php while ($approved->have_posts()): $approved->the_post(); $id = get_the_ID();
                            $item_course = (string) get_post_meta($id, '_ccia_prova_curso', true);
                            $teacher = (string) get_post_meta($id, '_ccia_prova_professor', true);
                            $meta = strtoupper($item_course) . ' · ' . (string) get_post_meta($id, '_ccia_prova_ano', true);
                            if ($teacher) { $meta .= ' · ' . $teacher; }
                        ?>
                        <article class="ccia-provas-row">
                            <div><strong><?php echo esc_html(get_the_title()); ?></strong><small><?php echo esc_html($meta); ?></small></div>
                            <div class="ccia-provas-file-actions">
                                <a class="ccia-provas-view" href="<?php echo esc_url(self::download_url($id, true)); ?>" target="_blank" rel="noopener noreferrer" data-ccia-prova-preview data-ccia-prova-title="<?php echo esc_attr(get_the_title()); ?>" data-ccia-prova-download="<?php echo esc_url(self::download_url($id)); ?>">Visualizar</a>
                                <a class="ccia-provas-download" href="<?php echo esc_url(self::download_url($id)); ?>">Baixar PDF</a>
                            </div>
                        </article>
                        <?php endwhile; wp_reset_postdata(); ?>
                    </div>
                    <?php else: ?><p class="ccia-provas-empty">Nenhuma prova encontrada. Experimente outro termo ou curso.</p><?php endif; ?>
                    <?php if ($approved->max_num_pages > 1): ?><nav class="ccia-provas-pagination" aria-label="Páginas das provas">
                        <?php $last = (int)$approved->max_num_pages;
                        if ($pg > 1) { echo '<a href="' . esc_url(add_query_arg(['ccia_pg'=>$pg-1], remove_query_arg('ccia_pg'))) . '">Anterior</a>'; }
                        for ($i=max(1,$pg-2);$i<=min($last,$pg+2);$i++) {
                            $url = add_query_arg(['ccia_pg' => $i], remove_query_arg('ccia_pg'));
                            echo '<a class="' . ($i === $pg ? 'is-active' : '') . '" href="' . esc_url($url) . '">' . esc_html((string) $i) . '</a>';
                        }
                        if ($pg < $last) { echo '<a href="' . esc_url(add_query_arg(['ccia_pg'=>$pg+1], remove_query_arg('ccia_pg'))) . '">Próxima</a>'; }
                        ?>
                    </nav><?php endif; ?>
                </div>
                <div class="ccia-provas-section">
                    <h3>Enviar uma prova</h3>
                    <p class="ccia-provas-muted">PDF de até 8 MB. Os arquivos enviados ficam privados até a aprovação.</p>
                    <?php if (!$subjects['bcc'] && !$subjects['bcdia']): ?>
                        <p class="ccia-provas-empty">Não foi possível carregar as disciplinas. Confira se os plugins BCC e BCDIA estão ativos.</p>
                    <?php else: ?>
                    <form class="ccia-provas-upload" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="ccia_enviar_prova">
                        <?php wp_nonce_field('ccia_enviar_prova', 'ccia_prova_nonce'); ?>
                        <div class="ccia-provas-hp" aria-hidden="true"><label>Website <input name="ccia_prova_website" type="text" tabindex="-1" autocomplete="off"></label></div>
                        <label>Curso<select name="ccia_prova_curso" data-ccia-prova-course required><option value="">Selecione</option><option value="bcc">Ciência da Computação (BCC)</option><option value="bcdia">Ciência de Dados e IA (BCDIA)</option></select></label>
                        <label>Disciplina<select name="ccia_prova_disciplina" data-ccia-prova-subject required disabled><option value="">Selecione primeiro o curso</option></select></label>
                        <div class="ccia-provas-form-row"><label>Ano<input type="number" name="ccia_prova_ano" value="<?php echo esc_attr(gmdate('Y')); ?>" min="2000" max="<?php echo esc_attr((string)((int)gmdate('Y')+1)); ?>" required></label>
                        <label>Avaliação<select name="ccia_prova_tipo" required><option value="">Selecione</option><?php foreach ($types as $key => $value): ?><option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($value); ?></option><?php endforeach; ?></select></label></div>
                        <label>Professor(a) <span class="ccia-provas-required">obrigatório</span><input type="text" name="ccia_prova_professor" maxlength="100" placeholder="Nome do(a) professor(a) que aplicou a prova" autocomplete="off" required></label>
                        <label>Observações <span class="ccia-provas-optional">opcional</span><textarea name="ccia_prova_observacoes" maxlength="500" rows="2" placeholder="Informações úteis para a revisão"></textarea></label>
                        <label>Arquivo PDF<input type="file" name="ccia_prova_pdf" accept="application/pdf,.pdf" required></label>
                        <label class="ccia-provas-consent"><input type="checkbox" name="ccia_prova_permissao" value="1" required><span>Confirmo que tenho autorização para compartilhar este material e que removi nomes, RA, notas e outros dados pessoais.</span></label>
                        <button type="submit">Enviar para análise</button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            <dialog class="ccia-provas-preview" id="ccia-provas-preview" aria-labelledby="ccia-provas-preview-heading">
                <div class="ccia-provas-preview-head">
                    <div class="ccia-provas-preview-description">
                        <span class="ccia-provas-eyebrow">ACERVO CCIA · VISUALIZAÇÃO</span>
                        <h3 id="ccia-provas-preview-heading">Pré-visualização da prova</h3>
                    </div>
                    <button type="button" class="ccia-provas-preview-close" data-ccia-preview-close aria-label="Fechar visualização">×</button>
                </div>
                <iframe id="ccia-provas-preview-frame" title="Visualização do PDF da prova" referrerpolicy="same-origin"></iframe>
                <div class="ccia-provas-preview-footer">
                    <span>Use o visualizador para ler sem salvar o arquivo no computador.</span>
                    <div class="ccia-provas-preview-links">
                        <a id="ccia-provas-preview-tab" href="#" target="_blank" rel="noopener noreferrer">Abrir em nova aba</a>
                        <a id="ccia-provas-preview-download" href="#">Baixar PDF</a>
                    </div>
                </div>
            </dialog>
            <?php if ($recent): ?><div class="ccia-provas-section ccia-provas-my"><h3>Meus envios recentes</h3><div class="ccia-provas-results">
                <?php foreach ($recent as $p):
                    $state = $p->post_status === 'publish' ? 'Aprovada' : ($p->post_status === 'pending' ? 'Aguardando análise' : 'Não aprovada'); ?>
                    <div class="ccia-provas-row"><div><strong><?php echo esc_html($p->post_title); ?></strong><small><?php echo esc_html(date_i18n('d/m/Y', strtotime($p->post_date))); ?></small></div><span class="ccia-provas-status"><?php echo esc_html($state); ?></span></div>
                <?php endforeach; ?></div></div><?php endif; ?>
        </section>
        <?php return (string) ob_get_clean();
    }

    public static function admin_menu(): void {
        add_menu_page('Moderação de provas CCIA', 'Provas CCIA', self::CAP, 'ccia-provas', [__CLASS__, 'admin_page'], 'dashicons-media-document', 28);
    }

    public static function admin_page(): void {
        if (!current_user_can(self::CAP)) { wp_die('Acesso não autorizado.'); }
        $show = isset($_GET['situacao']) ? sanitize_key(wp_unslash($_GET['situacao'])) : 'pending';
        if (!in_array($show, ['pending', 'publish', 'draft'], true)) { $show = 'pending'; }
        $page_num = isset($_GET['pg']) ? max(1, absint($_GET['pg'])) : 1;
        $query = new WP_Query(['post_type' => self::CPT, 'post_status' => $show, 'posts_per_page' => 50,
            'paged' => $page_num, 'orderby' => 'date', 'order' => 'DESC']);
        $rows = $query->posts;
        $counts = wp_count_posts(self::CPT);
        $titles = ['pending' => 'Aguardando análise', 'publish' => 'Aprovadas', 'draft' => 'Recusadas'];
        echo '<div class="wrap"><h1>Biblioteca CCIA — Moderação de provas</h1>';
        echo '<p>Somente arquivos aprovados são oferecidos aos estudantes. Revise legibilidade, dados pessoais, autorização de compartilhamento, disciplina e identificação do material.</p>';
        if (!self::root() && !self::encrypted_root()) { echo '<div class="notice notice-error"><p>Não foi possível criar um local seguro para os PDFs. Verifique as permissões de escrita do servidor e o suporte a OpenSSL.</p></div>'; }
        elseif (!self::root()) { echo '<div class="notice notice-info"><p>Este ambiente utiliza armazenamento criptografado dentro de wp-content. Antes de migrar o site, preserve os arquivos privados e as chaves de segurança do WordPress.</p></div>'; }
        $result = isset($_GET['ccia_revisao']) ? sanitize_key(wp_unslash($_GET['ccia_revisao'])) : '';
        if ($result === 'ok') { echo '<div class="notice notice-success"><p>Decisão registrada.</p></div>'; }
        $deleted = isset($_GET['ccia_exclusao']) ? sanitize_key(wp_unslash($_GET['ccia_exclusao'])) : '';
        if ($deleted === 'ok') { echo '<div class="notice notice-success"><p>A prova e seu arquivo privado foram excluídos definitivamente.</p></div>'; }
        echo '<nav class="nav-tab-wrapper">';
        foreach ($titles as $key => $text) {
            $count = (int) ($counts->{$key} ?? 0);
            echo '<a class="nav-tab ' . ($key === $show ? 'nav-tab-active' : '') . '" href="' . esc_url(add_query_arg(['page' => 'ccia-provas', 'situacao' => $key], admin_url('admin.php'))) . '">' . esc_html($text . ' (' . $count . ')') . '</a>';
        }
        echo '</nav><table class="widefat striped" style="margin-top:16px"><thead><tr><th>Prova</th><th>Enviada por</th><th>Detalhes</th><th>Arquivo e ações</th></tr></thead><tbody>';
        if (!$rows) { echo '<tr><td colspan="4">Não há materiais nesta situação.</td></tr>'; }
        foreach ($rows as $p) {
            $id = (int) $p->ID;
            $u = get_userdata((int)$p->post_author);
            $course = strtoupper((string) get_post_meta($id, '_ccia_prova_curso', true));
            $teacher = (string) get_post_meta($id, '_ccia_prova_professor', true);
            $notes = (string) get_post_meta($id, '_ccia_prova_observacoes', true);
            $details = $course . ' · ' . (string) get_post_meta($id, '_ccia_prova_ano', true);
            if ($teacher) { $details .= ' · Prof(a): ' . $teacher; }
            if ($notes) { $details .= ' · ' . $notes; }
            echo '<tr><td><strong>' . esc_html($p->post_title) . '</strong><br><small>' . esc_html(date_i18n('d/m/Y H:i', strtotime($p->post_date))) . '</small></td>';
            echo '<td>' . esc_html($u ? $u->display_name : 'Conta indisponível') . '</td>';
            echo '<td>' . esc_html($details) . '</td><td>';
            if (self::file_for($id)) {
                echo '<a class="button" target="_blank" rel="noopener noreferrer" href="' . esc_url(self::download_url($id, true)) . '">Visualizar PDF</a> ';
                echo '<a class="button" href="' . esc_url(self::download_url($id)) . '">Baixar PDF</a> ';
            }
            if ($p->post_status === 'pending') {
                // Permite completar o professor em envios antigos antes da aprovação.
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin:3px;max-width:240px;vertical-align:top">';
                echo '<input type="hidden" name="action" value="ccia_moderar_prova"><input type="hidden" name="id" value="' . esc_attr((string)$id) . '"><input type="hidden" name="decisao" value="aprovar">';
                wp_nonce_field('ccia_moderar_prova_' . $id);
                echo '<label style="display:block;margin-bottom:5px">Professor(a) — obrigatório para aprovar<br><input type="text" name="ccia_prova_professor" maxlength="100" value="' . esc_attr($teacher) . '" placeholder="Nome do docente" required style="width:100%;min-width:175px"></label>';
                echo '<button class="button button-primary" type="submit">Aprovar</button></form>';
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin:3px;vertical-align:bottom">';
                echo '<input type="hidden" name="action" value="ccia_moderar_prova"><input type="hidden" name="id" value="' . esc_attr((string)$id) . '"><input type="hidden" name="decisao" value="recusar">';
                wp_nonce_field('ccia_moderar_prova_' . $id);
                echo '<button class="button" type="submit">Recusar</button></form>';
            }
            // Exclusão permanente restrita a administradores, com nonce e confirmação.
            // Revisores comuns continuam podendo aprovar/recusar, mas não apagar o acervo.
            if (current_user_can('manage_options')) {
                $confirmation = "return confirm('Excluir esta prova DEFINITIVAMENTE, incluindo o arquivo PDF privado? Esta ação não poderá ser desfeita.')";
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"'
                    . ' onsubmit="' . esc_attr($confirmation) . '"'
                    . ' style="display:inline-block;margin:3px;vertical-align:bottom">';
                echo '<input type="hidden" name="action" value="ccia_excluir_prova">'
                    . '<input type="hidden" name="id" value="' . esc_attr((string)$id) . '">';
                wp_nonce_field('ccia_excluir_prova_' . $id);
                echo '<button class="button" type="submit" style="color:#b32d2e;border-color:#b32d2e">Excluir definitivamente</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table><p>Exibindo até 50 registros por página. Os arquivos são guardados fora da pasta pública ou criptografados no ambiente local.</p>';
        if ($query->max_num_pages > 1) {
            echo '<p class="tablenav-pages">';
            if ($page_num > 1) { echo '<a class="button" href="' . esc_url(add_query_arg(['page'=>'ccia-provas','situacao'=>$show,'pg'=>$page_num-1],admin_url('admin.php'))) . '">Anterior</a> '; }
            echo esc_html($page_num . ' de ' . (int)$query->max_num_pages);
            if ($page_num < (int)$query->max_num_pages) { echo ' <a class="button" href="' . esc_url(add_query_arg(['page'=>'ccia-provas','situacao'=>$show,'pg'=>$page_num+1],admin_url('admin.php'))) . '">Próxima</a>'; }
            echo '</p>';
        }
        echo '</div>';
    }

    /** Remove o registro e o arquivo privado correspondente. Não afeta contas ou progresso. */
    public static function handle_delete(): void {
        if (!current_user_can('manage_options')) {
            wp_die('Somente administradores podem excluir provas definitivamente.', 'CCIA', ['response' => 403]);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die('Método não permitido.', 'CCIA', ['response' => 405]);
        }
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        check_admin_referer('ccia_excluir_prova_' . $id);
        $post = get_post($id);
        if (!$post || $post->post_type !== self::CPT || !in_array($post->post_status, ['pending', 'publish', 'draft'], true)) {
            wp_die('Prova não encontrada ou já removida.', 'CCIA', ['response' => 404]);
        }

        $filename = (string) get_post_meta($id, '_ccia_prova_file', true);
        if ($filename !== '') {
            // Validar o nome impede que metadados alterados removam arquivos arbitrários.
            if (!preg_match('/\A[a-f0-9]{40}\.(?:pdf|bin)\z/', $filename)) {
                wp_die('O registro contém um caminho de arquivo inválido. Exclusão interrompida.', 'CCIA', ['response' => 409]);
            }
            $dir = substr($filename, -4) === '.bin' ? self::encrypted_root() : self::root();
            if (!$dir) {
                wp_die('Armazenamento privado indisponível. Exclusão interrompida.', 'CCIA', ['response' => 409]);
            }
            $path = $dir . DIRECTORY_SEPARATOR . $filename;
            // Arquivo já ausente: o registro ainda pode ser limpo sem expor documentos.
            if (file_exists($path) && (!is_file($path) || !@unlink($path))) {
                wp_die('Não foi possível apagar o arquivo privado. A prova não foi excluída.', 'CCIA', ['response' => 500]);
            }
        }
        // Exclusão definitiva também remove os metadados vinculados à prova.
        $deleted = wp_delete_post($id, true);
        if (!$deleted) {
            wp_die('Não foi possível remover o registro. O PDF já pode ter sido apagado.', 'CCIA', ['response' => 500]);
        }
        wp_safe_redirect(add_query_arg([
            'page' => 'ccia-provas',
            'situacao' => $post->post_status,
            'ccia_exclusao' => 'ok',
        ], admin_url('admin.php')));
        exit;
    }

    public static function handle_moderation(): void {
        if (!current_user_can(self::CAP)) { wp_die('Permissão insuficiente.', 'CCIA', ['response' => 403]); }
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        check_admin_referer('ccia_moderar_prova_' . $id);
        $decision = isset($_POST['decisao']) ? sanitize_key(wp_unslash($_POST['decisao'])) : '';
        $post = get_post($id);
        if (!$post || $post->post_type !== self::CPT || $post->post_status !== 'pending' ||
            !in_array($decision, ['aprovar', 'recusar'], true)) { wp_die('Registro inválido ou já revisado.', 'CCIA', ['response' => 400]); }
        if ($decision === 'aprovar') {
            // O professor é obrigatório inclusive na aprovação de envios anteriores à V0.5.2.
            $teacher = isset($_POST['ccia_prova_professor']) && is_string($_POST['ccia_prova_professor'])
                ? sanitize_text_field(wp_unslash($_POST['ccia_prova_professor'])) : '';
            $teacher = function_exists('mb_substr') ? mb_substr($teacher, 0, 100) : substr($teacher, 0, 100);
            $teacher = trim((string) (preg_replace('/\s+/u', ' ', $teacher) ?? $teacher));
            if ($teacher === '') { wp_die('Informe o nome do professor antes de aprovar a prova.', 'CCIA', ['response' => 400]); }
            if (!self::file_for($id)) { wp_die('O arquivo privado não está disponível. Não foi aprovado.', 'CCIA', ['response' => 409]); }
            update_post_meta($id, '_ccia_prova_professor', $teacher);
        }
        $status = $decision === 'aprovar' ? 'publish' : 'draft';
        $changed = wp_update_post(['ID' => $id, 'post_status' => $status], true);
        if (is_wp_error($changed) || !$changed) { wp_die('Não foi possível salvar a decisão.', 'CCIA', ['response' => 500]); }
        update_post_meta($id, '_ccia_prova_moderador', get_current_user_id());
        update_post_meta($id, '_ccia_prova_moderacao_data', current_time('mysql'));
        if ($decision === 'recusar') {
            $file = self::file_for($id);
            if ($file) { @unlink($file); }
            delete_post_meta($id, '_ccia_prova_file');
        }
        wp_safe_redirect(add_query_arg(['page' => 'ccia-provas', 'situacao' => 'pending', 'ccia_revisao' => 'ok'], admin_url('admin.php')));
        exit;
    }
}
