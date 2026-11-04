<?php
/** Avaliações estudantis por disciplina e docente. Comentários privados até aprovação. */
if (!defined('ABSPATH')) { exit; }

final class CCIA_Avaliacoes_Materias {
    private const CPT = 'ccia_avaliacao';
    private const CAP = 'ccia_moderar_avaliacoes';

    public static function init(): void {
        add_action('init', [__CLASS__, 'register_type']);
        add_action('init', [__CLASS__, 'ensure_roles'], 20);
        add_shortcode('ccia_avaliacao_materias', [__CLASS__, 'render']);
        add_action('admin_post_ccia_avaliar_materia', [__CLASS__, 'save']);
        add_action('admin_post_nopriv_ccia_avaliar_materia', [__CLASS__, 'deny']);
        add_action('admin_post_ccia_moderar_avaliacao', [__CLASS__, 'moderate']);
        add_action('admin_menu', [__CLASS__, 'admin_menu']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'assets']);
    }

    public static function register_type(): void {
        register_post_type(self::CPT, [
            'labels' => ['name' => 'Avaliações CCIA', 'singular_name' => 'Avaliação CCIA'],
            'public' => false,
            'publicly_queryable' => false,
            'exclude_from_search' => true,
            'show_ui' => false,
            'show_in_rest' => false,
            'rewrite' => false,
            'query_var' => false,
            'supports' => ['title', 'author', 'editor'],
        ]);
    }

    public static function ensure_roles(): void {
        if (get_option('ccia_avaliacoes_roles_v06') === '1') { return; }
        $admin = get_role('administrator');
        if ($admin) { $admin->add_cap(self::CAP); }
        $role = get_role('ccia_revisor_avaliacoes');
        if (!$role) { add_role('ccia_revisor_avaliacoes', 'Revisor de Avaliações CCIA', ['read' => true, self::CAP => true]); }
        else { $role->add_cap(self::CAP); }
        update_option('ccia_avaliacoes_roles_v06', '1', false);
    }

    private static function allowed(): bool {
        if (!is_user_logged_in()) { return false; }
        if (current_user_can('manage_options') || current_user_can(self::CAP)) { return true; }
        $user = wp_get_current_user();
        $email = strtolower((string) $user->user_email);
        return in_array('ccia_estudante', (array) $user->roles, true)
            && substr($email, -strlen('@estudante.ufscar.br')) === '@estudante.ufscar.br'
            && get_user_meta($user->ID, '_ccia_email_verificado', true) === '1';
    }

    private static function catalog(string $course): array {
        return CCIA_Progresso_Academico::evaluation_catalog($course);
    }

    /**
     * Um catálogo de avaliações para os dois cursos, sem alterar os catálogos
     * e históricos individuais dos estudantes.
     *
     * Por segurança, a correspondência automática exige ID E nome idênticos
     * nas disciplinas obrigatórias de ambos os currículos. Optativas que apenas
     * se parecem com obrigatórias não são fundidas sem equivalência confirmada.
     */
    private static function shared_subjects(): array {
        static $shared = null;
        if ($shared !== null) { return $shared; }
        $bcc = self::catalog('bcc');
        $bcdia = self::catalog('bcdia');
        $shared = [];
        foreach (($bcc['fixed'] ?? []) as $id => $item) {
            $other = $bcdia['fixed'][$id] ?? null;
            if (!$other || empty($item['name']) || empty($other['name'])) { continue; }
            $a = trim(preg_replace('/\s+/u', ' ', strtolower(remove_accents($item['name']))));
            $b = trim(preg_replace('/\s+/u', ' ', strtolower(remove_accents($other['name']))));
            if ($a === $b) { $shared[$id] = true; }
        }
        return $shared;
    }

    /** Chave única do conteúdo avaliado; estável entre vistas BCC/BCDIA. */
    private static function subject_key(string $course, string $group, string $id): string {
        if ($group === 'fixed' && isset(self::shared_subjects()[$id])) {
            return 'compartilhada:fixed:' . $id;
        }
        return 'curriculo:' . $course . ':' . $group . ':' . $id;
    }

    /** Identificadores curricularmente distintos, mesmo quando a avaliação é compartilhada. */
    private static function subject_badges(string $course, string $group, string $id, array $item): array {
        if ($group === 'fixed' && isset(self::shared_subjects()[$id])) {
            return ['Obrigatória BCC', 'Obrigatória BCDIA'];
        }
        $prefix = $course === 'bcc' ? 'BCC' : 'BCDIA';
        if ($group === 'fixed') { return ['Obrigatória ' . $prefix]; }
        if ($course === 'bcc') {
            return [($item['group'] ?? '') === 'complementar'
                ? 'Optativa 2 · Formação Complementar BCC'
                : 'Optativa 1 · Formação Tecnológica BCC'];
        }
        return ['Optativa BCDIA'];
    }

    private static function group_label(string $course, string $group, array $item = []): string {
        if ($group === 'fixed') { return 'Obrigatória'; }
        if ($course === 'bcc') {
            return ($item['group'] ?? '') === 'complementar' ? 'Optativa 2 · Formação Complementar' : 'Optativa 1 · Formação Tecnológica';
        }
        return 'Optativa';
    }

    private static function category(string $course, string $group, array $item): string {
        if ($group === 'fixed') { return 'obrigatoria'; }
        if ($course === 'bcc') { return ($item['group'] ?? '') === 'complementar' ? 'optativa2' : 'optativa1'; }
        return 'optativa1';
    }

    private static function key(string $professor): string {
        $norm = strtolower(remove_accents(trim($professor)));
        $norm = preg_replace('/\s+/', ' ', $norm);
        return hash('sha256', $norm);
    }

    private static function profile_status(string $course, string $group, string $subject): string {
        return CCIA_Progresso_Academico::evaluation_status(get_current_user_id(), $course, $group, $subject);
    }

    private static function base_url(): string {
        $id = get_queried_object_id();
        return $id ? get_permalink($id) : home_url('/');
    }

    private static function bounce(string $status, string $course = 'bcc'): void {
        $url = wp_get_referer();
        $url = wp_validate_redirect($url ?: '', self::base_url());
        $url = remove_query_arg('ccia_av_status', $url);
        $url = add_query_arg(['ccia_av_status' => $status, 'ccia_av_curso' => $course], $url);
        wp_safe_redirect($url . '#ccia-avaliacoes');
        exit;
    }

    public static function deny(): void {
        wp_die('É necessário entrar com uma conta institucional confirmada.', 'CCIA', ['response' => 403]);
    }

    private static function find_existing(int $user_id, string $course, string $group, string $subject_id, string $profkey): ?WP_Post {
        $target = self::subject_key($course, $group, $subject_id);
        // Inclui registros da V0.6.2 ainda sem chave compartilhada; não migra
        // nem elimina registros antigos automaticamente.
        $rows = get_posts([
            'post_type' => self::CPT, 'post_status' => ['publish', 'pending', 'draft'],
            'author' => $user_id, 'posts_per_page' => -1,
            'orderby' => 'modified', 'order' => 'DESC', 'suppress_filters' => false,
        ]);
        foreach ($rows as $row) {
            if (!($row instanceof WP_Post)) { continue; }
            $r = self::review_meta($row);
            if ($r['profkey'] === $profkey
                && $target === self::subject_key($r['course'], $r['group'], $r['subject'])) {
                return $row;
            }
        }
        return null;
    }

    public static function save(): void {
        if (!self::allowed()) { self::deny(); }
        if (!isset($_POST['ccia_av_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ccia_av_nonce'])), 'ccia_avaliar_materia')) {
            wp_die('A sessão expirou. Atualize a página.', 'CCIA', ['response' => 403]);
        }
        $course = isset($_POST['ccia_av_curso']) ? sanitize_key(wp_unslash($_POST['ccia_av_curso'])) : '';
        $group = isset($_POST['ccia_av_grupo']) ? sanitize_key(wp_unslash($_POST['ccia_av_grupo'])) : '';
        $id = isset($_POST['ccia_av_disciplina']) ? sanitize_key(wp_unslash($_POST['ccia_av_disciplina'])) : '';
        if (!in_array($course, ['bcc', 'bcdia'], true) || !in_array($group, ['fixed', 'options'], true)) { self::bounce('invalida', 'bcc'); }
        $curriculum = self::catalog($course);
        if (empty($curriculum[$group][$id])) { self::bounce('disciplina', $course); }
        if (!in_array(self::profile_status($course, $group, $id), ['aprovada', 'reprovada'], true)) {
            self::bounce('progresso', $course);
        }
        $teacher = isset($_POST['ccia_av_professor']) ? sanitize_text_field(wp_unslash($_POST['ccia_av_professor'])) : '';
        $teacher = trim(preg_replace('/\s+/', ' ', $teacher));
        $n = function_exists('mb_strlen') ? mb_strlen($teacher) : strlen($teacher);
        if ($n < 2 || $n > 100) { self::bounce('professor', $course); }
        $difficulty = isset($_POST['ccia_av_dificuldade']) ? absint($_POST['ccia_av_dificuldade']) : 0;
        $quality = isset($_POST['ccia_av_qualidade']) ? absint($_POST['ccia_av_qualidade']) : 0;
        if ($difficulty < 1 || $difficulty > 5 || $quality < 1 || $quality > 5) { self::bounce('notas', $course); }
        $comment = isset($_POST['ccia_av_comentario']) ? sanitize_textarea_field(wp_unslash($_POST['ccia_av_comentario'])) : '';
        $comment = trim($comment);
        $len = function_exists('mb_strlen') ? mb_strlen($comment) : strlen($comment);
        if ($len > 1500) { self::bounce('comentario', $course); }
        if (!empty($_POST['ccia_av_web'])) { self::bounce('recebida', $course); }
        $user_id = get_current_user_id();
        $pkey = self::key($teacher);
        $existing = self::find_existing($user_id, $course, $group, $id, $pkey);
        // Restringe envios excessivos mesmo por contas verificadas.
        $rate_key = 'ccia_av_rate_' . hash_hmac('sha256', (string) $user_id, wp_salt('auth'));
        $rate = (int) get_transient($rate_key);
        if ($rate >= 12) { self::bounce('limite', $course); }
        $item = $curriculum[$group][$id];
        $post_data = [
            'post_type' => self::CPT, 'post_status' => 'pending',
            'post_author' => $user_id,
            'post_title' => $item['name'] . ' — ' . $teacher,
            'post_content' => $comment,
        ];
        if ($existing) { $post_data['ID'] = $existing->ID; }
        $saved = $existing ? wp_update_post(wp_slash($post_data), true) : wp_insert_post(wp_slash($post_data), true);
        if (is_wp_error($saved) || !$saved) { self::bounce('erro', $course); }
        $meta = [
            '_ccia_av_curso' => $course, '_ccia_av_grupo' => $group,
            '_ccia_av_chave_materia' => self::subject_key($course, $group, $id),
            '_ccia_av_disciplina' => $id, '_ccia_av_professor' => $teacher,
            '_ccia_av_profkey' => $pkey, '_ccia_av_dificuldade' => $difficulty,
            '_ccia_av_qualidade' => $quality, '_ccia_av_situacao' => self::profile_status($course, $group, $id),
        ];
        foreach ($meta as $k => $v) { update_post_meta($saved, $k, $v); }
        set_transient($rate_key, $rate + 1, HOUR_IN_SECONDS);
        self::bounce($existing ? 'atualizada' : 'recebida', $course);
    }

    private static function pseudonym(int $review_id): string {
        $animals = ['Capivara', 'Coruja', 'Arara', 'Lontra', 'Tucano', 'Quati', 'Lobo-guará', 'Tatu', 'Tamanduá', 'Jaguatirica', 'Mico', 'Anta'];
        $colors = ['do Cerrado', 'do Campus', 'Celeste', 'de Bronze', 'da Mata', 'de Pixel', 'Estelar', 'Veloz'];
        $hash = hash_hmac('sha256', 'avaliacao|' . $review_id, wp_salt('auth'));
        $x = hexdec(substr($hash, 0, 4));
        $y = hexdec(substr($hash, 4, 4));
        return $animals[$x % count($animals)] . ' ' . $colors[$y % count($colors)];
    }

    private static function notices(): string {
        $code = isset($_GET['ccia_av_status']) ? sanitize_key(wp_unslash($_GET['ccia_av_status'])) : '';
        $messages = [
            'recebida' => 'Avaliação enviada! A equipe do CCIA fará a revisão antes de publicá-la.',
            'atualizada' => 'Avaliação atualizada e enviada novamente para revisão.',
            'invalida' => 'Confira os dados enviados.',
            'disciplina' => 'Disciplina não encontrada no currículo cadastrado.',
            'progresso' => 'Marque a disciplina como Aprovada ou Reprovada em Minha Graduação antes de avaliá-la.',
            'professor' => 'Informe o nome do(a) professor(a), com 2 a 100 caracteres.',
            'notas' => 'Selecione notas de 1 a 5 para dificuldade e qualidade.',
            'comentario' => 'O comentário deve ter no máximo 1.500 caracteres.',
            'limite' => 'Muitos envios recentes. Tente novamente mais tarde.',
            'erro' => 'Não foi possível salvar sua avaliação. Tente novamente.',
        ];
        return isset($messages[$code]) ? '<p class="ccia-av-notice" role="status">' . esc_html($messages[$code]) . '</p>' : '';
    }

    public static function assets(): void {
        // Os arquivos podem ser enfileirados globalmente, mas só atuam se encontrarem a raiz do shortcode.
        $base = plugin_dir_url(dirname(__DIR__) . '/ccia-portal-do-estudante.php');
        wp_enqueue_style('ccia-avaliacoes', $base . 'assets/avaliacoes.css', [], '0.6.3');
        wp_enqueue_script('ccia-avaliacoes', $base . 'assets/avaliacoes.js', [], '0.6.3', true);
    }

    private static function get_reviews(): array {
        // O filtro de curso atua sobre o catálogo exibido, não sobre a origem
        // da avaliação. Uma avaliação publicada é visível em ambos os cursos
        // quando a chave da disciplina é compartilhada.
        return get_posts([
            'post_type' => self::CPT, 'post_status' => 'publish', 'posts_per_page' => -1,
            'orderby' => 'modified', 'order' => 'DESC', 'suppress_filters' => false,
        ]);
    }

    private static function my_reviews(): array {
        return get_posts([
            'post_type' => self::CPT, 'post_status' => ['publish', 'pending', 'draft'],
            'author' => get_current_user_id(), 'posts_per_page' => -1,
            'orderby' => 'modified', 'order' => 'DESC', 'suppress_filters' => false,
        ]);
    }

    private static function review_meta(WP_Post $review): array {
        return [
            'id' => $review->ID,
            'author' => (int) $review->post_author,
            'course' => (string) get_post_meta($review->ID, '_ccia_av_curso', true),
            'group' => (string) get_post_meta($review->ID, '_ccia_av_grupo', true),
            'subject' => (string) get_post_meta($review->ID, '_ccia_av_disciplina', true),
            'teacher' => (string) get_post_meta($review->ID, '_ccia_av_professor', true),
            'profkey' => (string) get_post_meta($review->ID, '_ccia_av_profkey', true),
            'difficulty' => (int) get_post_meta($review->ID, '_ccia_av_dificuldade', true),
            'quality' => (int) get_post_meta($review->ID, '_ccia_av_qualidade', true),
            'comment' => $review->post_content,
            'status' => $review->post_status,
        ];
    }

    private static function stars(int $value): string {
        return '<span class="ccia-av-stars" aria-label="' . esc_attr($value . ' de 5 estrelas') . '">' . str_repeat('★', $value) . '<span>' . str_repeat('☆', 5 - $value) . '</span></span>';
    }

    /** Estrelas proporcionais à média, mantendo o número como informação complementar. */
    private static function average_stars(float $average, string $tone): string {
        $score = max(0.0, min(5.0, $average));
        $pct = (int) round(($score / 5.0) * 100);
        $klass = $tone === 'dificuldade' ? 'ccia-av-avg-difficulty' : 'ccia-av-avg-quality';
        return '<span class="ccia-av-avg-stars ' . $klass . '" role="img" aria-label="' . esc_attr(number_format($score, 1, ',', '.') . ' de 5 estrelas') . '"><span aria-hidden="true" class="ccia-av-avg-track">★★★★★</span><span aria-hidden="true" class="ccia-av-avg-fill" style="width:' . esc_attr((string)$pct) . '%">★★★★★</span></span>';
    }

    private static function status_label(string $status): string {
        return ['pending' => 'Em análise', 'publish' => 'Publicada', 'draft' => 'Recusada'][$status] ?? 'Em análise';
    }

    public static function render(): string {
        if (!self::allowed()) {
            return '<section class="ccia-av-root ccia-av-locked"><span class="ccia-av-kicker">PORTAL DO ESTUDANTE</span><h2>Avaliação de matérias</h2><p>Entre com sua conta institucional confirmada para consultar as avaliações e compartilhar experiências.</p><a class="ccia-av-primary" href="' . esc_url(home_url('/entrar-no-ccia/')) . '">Entrar no CCIA</a></section>';
        }
        $course = isset($_GET['ccia_av_curso']) ? sanitize_key(wp_unslash($_GET['ccia_av_curso'])) : '';
        if (!in_array($course, ['bcc', 'bcdia'], true)) {
            $course = get_user_meta(get_current_user_id(), '_ccia_curso_preferido', true);
            if (!in_array($course, ['bcc', 'bcdia'], true)) { $course = 'bcc'; }
        }
        $catalog = self::catalog($course);
        $here = self::base_url();
        if (empty($catalog['fixed']) && empty($catalog['options'])) {
            return '<section class="ccia-av-root ccia-av-locked"><h2>Avaliação de matérias</h2><p>Não foi possível localizar os currículos BCC/BCDIA. Confira se os plugins de fluxogramas estão instalados.</p></section>';
        }
        $visible_subjects = [];
        foreach (['fixed', 'options'] as $group) {
            foreach (($catalog[$group] ?? []) as $id => $_item) {
                $visible_subjects[self::subject_key($course, $group, $id)] = true;
            }
        }
        $published = [];
        $seen_public = [];
        foreach (self::get_reviews() as $post) {
            $r = self::review_meta($post);
            $key = self::subject_key($r['course'], $r['group'], $r['subject']);
            if (!isset($visible_subjects[$key])) { continue; }
            // Evita somar duas avaliações legadas do mesmo aluno e professor
            // em uma disciplina que passou a ser compartilhada.
            $seen_key = $key . '|' . $r['profkey'] . '|' . $r['author'];
            if (isset($seen_public[$seen_key])) { continue; }
            $seen_public[$seen_key] = true;
            $published[$key][$r['profkey']][] = $r;
        }
        $mine = [];
        $seen_mine = [];
        foreach (self::my_reviews() as $post) {
            $r = self::review_meta($post);
            $key = self::subject_key($r['course'], $r['group'], $r['subject']);
            if (!isset($visible_subjects[$key])) { continue; }
            $seen_key = $key . '|' . $r['profkey'];
            if (isset($seen_mine[$seen_key])) { continue; }
            $seen_mine[$seen_key] = true;
            $mine[$key][] = $r;
        }
        ob_start(); ?>
        <section class="ccia-av-root" id="ccia-avaliacoes" aria-label="Avaliação de matérias">
            <?php echo self::notices(); // escaping em notices(). ?>
            <header class="ccia-av-heading">
                <div class="ccia-av-heading-copy">
                    <span class="ccia-av-overline">CCIA <span aria-hidden="true">/</span> ACADÊMICO <span aria-hidden="true">/</span> AVALIAÇÕES</span>
                    <h1>Avaliação de matérias<span class="ccia-av-fullstop">.</span></h1>
                    <p>Conheça experiências de outros estudantes e compartilhe sua avaliação das disciplinas que cursou.</p>
                </div>
            </header>
            <div class="ccia-av-toolbar">
                <nav class="ccia-av-courses" aria-label="Selecionar curso"><a class="<?php echo $course === 'bcc' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('ccia_av_curso','bcc',$here) . '#ccia-avaliacoes'); ?>">BCC · Computação</a><a class="<?php echo $course === 'bcdia' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('ccia_av_curso','bcdia',$here) . '#ccia-avaliacoes'); ?>">BCDIA · Dados e IA</a></nav>
                <label class="ccia-av-search"><span aria-hidden="true">⌕</span><span class="screen-reader-text">Pesquisar disciplinas e professores</span><input type="search" data-ccia-av-search placeholder="Pesquisar disciplina ou professor..." autocomplete="off"></label>
                <div class="ccia-av-chips" role="group" aria-label="Filtros de disciplina">
                    <button type="button" class="is-active" data-ccia-av-filter="todas">Todas</button>
                    <button type="button" data-ccia-av-filter="minhas">Minhas avaliações</button>
                    <button type="button" data-ccia-av-filter="obrigatoria">Obrigatória</button>
                    <button type="button" data-ccia-av-filter="optativa1"><?php echo $course === 'bcc' ? 'Optativa 1' : 'Optativas'; ?></button>
                    <?php if ($course === 'bcc'): ?><button type="button" data-ccia-av-filter="optativa2">Optativa 2</button><?php endif; ?>
                </div>
                <p class="ccia-av-count" data-ccia-av-count aria-live="polite"></p>
            </div>
            <div class="ccia-av-list" data-ccia-av-list>
                <?php foreach (['fixed','options'] as $group): foreach ($catalog[$group] as $subject_id => $item):
                    $key = self::subject_key($course, $group, $subject_id);
                    $category = self::category($course, $group, $item);
                    $badges = self::subject_badges($course, $group, $subject_id, $item);
                    $eligible = self::profile_status($course, $group, $subject_id) !== '';
                    $teachers = $published[$key] ?? [];
                    $own = $mine[$key] ?? [];
                    $teacher_names = array_map(function($rows) { return $rows[0]['teacher']; }, $teachers);
                    $search = remove_accents($item['name'] . ' ' . implode(' ', $teacher_names) . ' ' . implode(' ', array_column($own, 'teacher')));
                ?>
                <article class="ccia-av-card" data-ccia-av-card data-category="<?php echo esc_attr($category); ?>" data-mine="<?php echo $own ? '1' : '0'; ?>" data-search="<?php echo esc_attr(strtolower($search)); ?>">
                    <div class="ccia-av-card-top"><div class="ccia-av-card-heading"><div class="ccia-av-badges"><?php foreach ($badges as $badge): ?><span class="ccia-av-pill"><?php echo esc_html($badge); ?></span><?php endforeach; ?></div><h3><?php echo esc_html($item['name']); ?></h3></div><div class="ccia-av-card-actions"><?php if ($eligible): ?><button type="button" class="ccia-av-action" data-ccia-av-new data-course="<?php echo esc_attr($course); ?>" data-group="<?php echo esc_attr($group); ?>" data-id="<?php echo esc_attr($subject_id); ?>" data-title="<?php echo esc_attr($item['name']); ?>">Avaliar <span aria-hidden="true">↗</span></button><?php else: ?><a class="ccia-av-secondary" href="<?php echo esc_url(home_url('/minha-conta/#ccia-progresso')); ?>">Marcar como cursada</a><?php endif; ?></div></div>
                    <?php if ($teachers): ?><div class="ccia-av-teachers">
                        <?php foreach ($teachers as $teacher_key => $reviews):
                            $quantity = count($reviews); $sum1=0; $sum2=0;
                            foreach ($reviews as $r) { $sum1 += $r['difficulty']; $sum2 += $r['quality']; }
                            $rating1 = number_format($sum1/$quantity, 1, ',', '.');
                            $rating2 = number_format($sum2/$quantity, 1, ',', '.');
                            $tpl_id = 'ccia-av-comments-' . esc_attr($course . '-' . $group . '-' . $subject_id . '-' . substr($teacher_key,0,12));
                        ?><div class="ccia-av-teacher"><div class="ccia-av-teacher-title"><strong><?php echo esc_html($reviews[0]['teacher']); ?></strong><span><?php echo esc_html((string)$quantity); ?> <?php echo $quantity===1?'avaliação':'avaliações'; ?></span></div>
                            <div class="ccia-av-rating"><div class="ccia-av-metric"><span>Dificuldade</span><span class="ccia-av-starline"><?php echo self::average_stars($sum1 / $quantity, 'dificuldade'); ?><strong><?php echo esc_html($rating1); ?></strong></span></div><div class="ccia-av-metric"><span>Qualidade</span><span class="ccia-av-starline"><?php echo self::average_stars($sum2 / $quantity, 'qualidade'); ?><strong><?php echo esc_html($rating2); ?></strong></span></div><button type="button" data-ccia-av-comments="<?php echo esc_attr($tpl_id); ?>" data-title="<?php echo esc_attr($item['name']); ?>" data-teacher="<?php echo esc_attr($reviews[0]['teacher']); ?>">Comentários <span aria-hidden="true">↗</span></button></div>
                            <template id="<?php echo esc_attr($tpl_id); ?>"><?php foreach ($reviews as $r): ?><div class="ccia-av-comment"><div class="ccia-av-comment-header"><strong><?php echo esc_html(self::pseudonym($r['id'])); ?></strong><span>Dificuldade <?php echo self::stars($r['difficulty']); ?> · Qualidade <?php echo self::stars($r['quality']); ?></span></div><?php if ($r['comment']): ?><p><?php echo nl2br(esc_html($r['comment'])); ?></p><?php else: ?><p class="ccia-av-muted">Avaliação sem comentário escrito.</p><?php endif; ?></div><?php endforeach; ?></template>
                        </div><?php endforeach; ?>
                    </div><?php else: ?><p class="ccia-av-no-reviews">Sem avaliações publicadas. Seja a primeira pessoa a compartilhar sua experiência.</p><?php endif; ?>
                    <?php if ($own): ?><div class="ccia-av-mine"><strong>Minhas contribuições</strong><?php foreach ($own as $r): ?><div class="ccia-av-my-row"><span><?php echo esc_html($r['teacher']); ?> · <?php echo esc_html(self::status_label($r['status'])); ?></span><?php if ($eligible || self::profile_status($r['course'], $r['group'], $r['subject']) !== ''): ?><button type="button" data-ccia-av-edit data-course="<?php echo esc_attr($r['course']); ?>" data-group="<?php echo esc_attr($r['group']); ?>" data-id="<?php echo esc_attr($r['subject']); ?>" data-title="<?php echo esc_attr($item['name']); ?>" data-teacher="<?php echo esc_attr($r['teacher']); ?>" data-difficulty="<?php echo esc_attr((string)$r['difficulty']); ?>" data-quality="<?php echo esc_attr((string)$r['quality']); ?>" data-comment="<?php echo esc_attr($r['comment']); ?>">Editar</button><?php endif; ?></div><?php endforeach; ?></div><?php endif; ?>
                </article>
                <?php endforeach; endforeach; ?>
            </div>
            <p class="ccia-av-empty" data-ccia-av-empty hidden>Nenhuma disciplina corresponde à busca ou ao filtro selecionado.</p>
            <p class="ccia-av-footnote">Comentários publicados usam pseudônimos. A equipe do CCIA verifica as contribuições antes da publicação. O histórico de disciplinas é informado pelo próprio estudante.</p>
            <dialog class="ccia-av-dialog" data-ccia-av-form-dialog aria-label="Avaliar uma matéria"><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ccia-av-form">
                <input type="hidden" name="action" value="ccia_avaliar_materia"><input type="hidden" name="ccia_av_curso" data-av-form-course value="<?php echo esc_attr($course); ?>"><input type="hidden" name="ccia_av_grupo" data-av-form-group><input type="hidden" name="ccia_av_disciplina" data-av-form-subject><?php wp_nonce_field('ccia_avaliar_materia', 'ccia_av_nonce'); ?>
                <div class="ccia-av-dialog-head"><div><span class="ccia-av-kicker">CONTRIBUIR COM A COMUNIDADE</span><h3 data-av-form-title>Avaliar matéria</h3></div><button type="button" data-ccia-av-close aria-label="Fechar">×</button></div>
                <label>Professor(a) <span>*</span><input name="ccia_av_professor" data-av-form-teacher type="text" minlength="2" maxlength="100" required placeholder="Nome do professor que ministrou sua turma"></label>
                <div class="ccia-av-form-columns">
                    <fieldset class="ccia-av-rating-field"><legend>Dificuldade <span>*</span></legend><div class="ccia-av-pick-stars" aria-label="Dificuldade, de 1 a 5 estrelas"><?php for($i=5;$i>=1;$i--): ?><input type="radio" name="ccia_av_dificuldade" value="<?php echo $i; ?>" id="ccia-av-dif-<?php echo $i; ?>" required><label for="ccia-av-dif-<?php echo $i; ?>" title="<?php echo $i; ?> estrela(s)">★<span class="screen-reader-text"><?php echo $i; ?> de 5 estrelas</span></label><?php endfor; ?></div><small>1 = fácil · 5 = muito difícil</small></fieldset>
                    <fieldset class="ccia-av-rating-field"><legend>Qualidade <span>*</span></legend><div class="ccia-av-pick-stars ccia-av-pick-quality" aria-label="Qualidade, de 1 a 5 estrelas"><?php for($i=5;$i>=1;$i--): ?><input type="radio" name="ccia_av_qualidade" value="<?php echo $i; ?>" id="ccia-av-qual-<?php echo $i; ?>" required><label for="ccia-av-qual-<?php echo $i; ?>" title="<?php echo $i; ?> estrela(s)">★<span class="screen-reader-text"><?php echo $i; ?> de 5 estrelas</span></label><?php endfor; ?></div><small>1 = ruim · 5 = excelente</small></fieldset>
                </div>
                <label>Seu comentário <small>opcional · até 1.500 caracteres</small><textarea name="ccia_av_comentario" data-av-form-comment maxlength="1500" rows="5" placeholder="Conte como foi a disciplina, a didática, os materiais e as avaliações."></textarea></label>
                <div class="ccia-av-hp" aria-hidden="true"><label>Website<input name="ccia_av_web" type="text" autocomplete="off" tabindex="-1"></label></div>
                <p class="ccia-av-fineprint">Sua identidade não é exibida publicamente, mas poderá ser consultada pela moderação do CCIA. Uma edição volta para análise antes de ser publicada.</p><div class="ccia-av-dialog-footer"><button type="button" class="ccia-av-secondary" data-ccia-av-close>Cancelar</button><button type="submit" class="ccia-av-primary">Enviar para análise</button></div>
            </form></dialog>
            <dialog class="ccia-av-dialog ccia-av-comments-dialog" data-ccia-av-comments-dialog aria-label="Experiências dos estudantes"><div class="ccia-av-dialog-head"><div><span class="ccia-av-kicker">EXPERIÊNCIAS DA COMUNIDADE</span><h3 data-ccia-comments-title></h3><p data-ccia-comments-professor></p></div><button type="button" data-ccia-av-close aria-label="Fechar">×</button></div><div data-ccia-comments-body class="ccia-av-comments-body"></div><div class="ccia-av-dialog-footer"><button type="button" class="ccia-av-secondary" data-ccia-av-close>Fechar</button></div></dialog>
        </section>
        <?php return (string) ob_get_clean();
    }

    public static function admin_menu(): void {
        add_menu_page('Avaliações CCIA', 'Avaliações CCIA', self::CAP, 'ccia-avaliacoes', [__CLASS__, 'admin_page'], 'dashicons-star-filled', 25);
    }

    public static function admin_page(): void {
        if (!current_user_can(self::CAP)) { wp_die('Acesso não autorizado.', 'CCIA', ['response' => 403]); }
        $status = isset($_GET['situacao']) ? sanitize_key(wp_unslash($_GET['situacao'])) : 'pending';
        if (!in_array($status, ['pending','publish','draft'],true)) { $status='pending'; }
        $page = isset($_GET['pg']) ? max(1,absint($_GET['pg'])) : 1;
        $query = new WP_Query(['post_type'=>self::CPT,'post_status'=>$status,'posts_per_page'=>30,'paged'=>$page,'orderby'=>'date','order'=>'DESC']);
        $status_labels = ['pending'=>'Aguardando análise','publish'=>'Aprovadas','draft'=>'Recusadas'];
        echo '<div class="wrap"><h1>CCIA — Moderação de avaliações</h1><p>A identidade do autor é visível somente à equipe autorizada. Verifique ofensas, dados pessoais e coerência da avaliação antes de aprovar.</p>';
        $notice = isset($_GET['resultado']) ? sanitize_key(wp_unslash($_GET['resultado'])) : '';
        if ($notice==='ok') { echo '<div class="notice notice-success"><p>A avaliação foi atualizada.</p></div>'; }
        if ($notice==='erro') { echo '<div class="notice notice-error"><p>Não foi possível atualizar a avaliação.</p></div>'; }
        echo '<nav class="nav-tab-wrapper">';
        foreach ($status_labels as $key=>$label) {
            $count = (int) (wp_count_posts(self::CPT)->$key ?? 0);
            echo '<a class="nav-tab ' . ($status===$key?'nav-tab-active':'') . '" href="' . esc_url(add_query_arg(['page'=>'ccia-avaliacoes','situacao'=>$key],admin_url('admin.php'))) . '">' . esc_html($label) . ' (' . esc_html((string)$count) . ')</a>';
        }
        echo '</nav><table class="widefat striped" style="margin-top:18px"><thead><tr><th>Disciplina / professor(a)</th><th>Autor (privado)</th><th>Notas / comentário</th><th>Ações</th></tr></thead><tbody>';
        if (!$query->have_posts()) { echo '<tr><td colspan="4">Nenhuma avaliação nesta situação.</td></tr>'; }
        foreach ($query->posts as $post) {
            $r = self::review_meta($post); $user = get_user_by('id', $post->post_author);
            echo '<tr><td><strong>' . esc_html($post->post_title) . '</strong><br><small>' . esc_html(strtoupper((string)get_post_meta($post->ID,'_ccia_av_curso',true))) . ' (origem) · ' . esc_html($r['group']) . ' · ' . esc_html((string)get_post_meta($post->ID,'_ccia_av_situacao',true)) . '</small></td>';
            echo '<td>' . ($user ? esc_html($user->display_name) . '<br><small>' . esc_html($user->user_email) . '</small>' : 'Conta excluída') . '</td>';
            echo '<td><strong>Dificuldade:</strong> ' . esc_html((string)$r['difficulty']) . '/5 · <strong>Qualidade:</strong> ' . esc_html((string)$r['quality']) . '/5<br>' . nl2br(esc_html($r['comment'] ?: 'Sem comentário')) . '</td><td>';
            foreach (['aprovar'=>'Aprovar','recusar'=>'Recusar'] as $action=>$label) {
                if (($action==='aprovar' && $status==='publish') || ($action==='recusar' && $status==='draft')) { continue; }
                echo '<form style="display:inline-block;margin:0 8px 6px 0" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="ccia_moderar_avaliacao"><input type="hidden" name="avaliacao_id" value="' . esc_attr((string)$post->ID) . '"><input type="hidden" name="decisao" value="' . esc_attr($action) . '">';
                wp_nonce_field('ccia_moderar_avaliacao_' . $post->ID, 'ccia_mod_nonce');
                echo '<button type="submit" class="button ' . ($action==='aprovar'?'button-primary':'') . '">' . esc_html($label) . '</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        if ($query->max_num_pages>1) {
            echo '<div class="tablenav"><div class="tablenav-pages">';
            for ($i=1; $i<=$query->max_num_pages; $i++) { echo '<a style="margin:0 4px" href="' . esc_url(add_query_arg(['page'=>'ccia-avaliacoes','situacao'=>$status,'pg'=>$i],admin_url('admin.php'))) . '">' . esc_html((string)$i) . '</a>'; }
            echo '</div></div>';
        }
        echo '</div>';
    }

    public static function moderate(): void {
        if (!current_user_can(self::CAP)) { wp_die('Acesso não autorizado.', 'CCIA', ['response' => 403]); }
        $id = isset($_POST['avaliacao_id']) ? absint($_POST['avaliacao_id']) : 0;
        if (!$id || !isset($_POST['ccia_mod_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ccia_mod_nonce'])), 'ccia_moderar_avaliacao_' . $id)) {
            wp_die('Operação não autorizada.', 'CCIA', ['response' => 403]);
        }
        $decision = isset($_POST['decisao']) ? sanitize_key(wp_unslash($_POST['decisao'])) : '';
        if (!in_array($decision, ['aprovar','recusar'],true)) { wp_die('Decisão inválida.', 'CCIA', ['response'=>400]); }
        $post = get_post($id);
        if (!$post || $post->post_type!==self::CPT) { wp_die('Avaliação não encontrada.','CCIA',['response'=>404]); }
        $updated = wp_update_post(['ID'=>$id,'post_status'=>$decision==='aprovar'?'publish':'draft'],true);
        $result = !is_wp_error($updated) && $updated ? 'ok' : 'erro';
        wp_safe_redirect(add_query_arg(['page'=>'ccia-avaliacoes','situacao'=>'pending','resultado'=>$result],admin_url('admin.php')));
        exit;
    }
}
