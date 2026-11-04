<?php
/** Calendário comunitário de provas, trabalhos e atividades — V1.0. */
if (!defined('ABSPATH')) { exit; }

final class CCIA_Calendario_Academico {
    private const CPT = 'ccia_cal_evento';
    private const SEM_META = '_ccia_meu_semestre_v1';
    private const TURMA_META = '_ccia_cal_turmas_v1';
    private const NONCE = 'ccia_calendario_v1';
    private const EVENT_TYPES = ['prova' => 'Prova', 'trabalho' => 'Trabalho', 'atividade' => 'Atividade'];

    public static function init(): void {
        add_action('init', [__CLASS__, 'register_type']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue']);
        add_action('wp_ajax_ccia_cal_feed', [__CLASS__, 'ajax_feed']);
        add_action('wp_ajax_ccia_cal_turma', [__CLASS__, 'ajax_turma']);
        add_action('wp_ajax_ccia_cal_criar', [__CLASS__, 'ajax_create']);
        add_action('wp_ajax_ccia_cal_apagar', [__CLASS__, 'ajax_delete']);
        add_action('admin_menu', [__CLASS__, 'admin_menu']);
        add_action('admin_post_ccia_cal_moderar', [__CLASS__, 'admin_moderate']);
    }

    public static function register_type(): void {
        register_post_type(self::CPT, [
            'labels' => ['name' => 'Datas acadêmicas CCIA', 'singular_name' => 'Data acadêmica'],
            'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true,
            'show_ui' => false, 'show_in_rest' => false, 'supports' => ['title', 'author'],
            'map_meta_cap' => true,
        ]);
    }

    public static function enqueue(): void {
        wp_enqueue_style('ccia-calendario', plugin_dir_url(dirname(__FILE__)) . 'assets/calendario.css', [], '1.0.2');
        wp_enqueue_script('ccia-calendario', plugin_dir_url(dirname(__FILE__)) . 'assets/calendario.js', [], '1.0.2', true);
        wp_localize_script('ccia-calendario', 'CCIA_CALENDARIO', [
            'ajaxUrl' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce(self::NONCE),
        ]);
    }

    private static function authorized(): bool {
        if (!is_user_logged_in()) { return false; }
        if (current_user_can('manage_options')) { return true; }
        $user = wp_get_current_user();
        return in_array('ccia_estudante', (array) $user->roles, true)
            && get_user_meta($user->ID, '_ccia_email_verificado', true) === '1';
    }

    private static function require_user(): void {
        if (!self::authorized()) { wp_send_json_error(['message' => 'Entre em uma conta institucional confirmada.'], 403); }
        if (!check_ajax_referer(self::NONCE, 'nonce', false)) { wp_send_json_error(['message' => 'Sessão expirada. Atualize a página.'], 403); }
    }

    private static function context(): array {
        $period = isset($_POST['period']) && is_string($_POST['period']) ? sanitize_text_field(wp_unslash($_POST['period'])) : '';
        $course = isset($_POST['course']) && is_string($_POST['course']) ? sanitize_key(wp_unslash($_POST['course'])) : '';
        if (!preg_match('/\A20\d{2}-[12]\z/', $period) || !in_array($course, ['bcc', 'bcdia'], true)) {
            wp_send_json_error(['message' => 'Curso ou período inválido.'], 400);
        }
        return [$period, $course];
    }

    private static function selected(int $user_id, string $period, string $course): array {
        $all = get_user_meta($user_id, self::SEM_META, true);
        $row = is_array($all) ? ($all[$period][$course] ?? []) : [];
        if (!is_array($row)) { return []; }
        $catalog = CCIA_Progresso_Academico::evaluation_catalog($course);
        $selected = [];
        foreach (['fixed', 'options'] as $kind) {
            foreach (($row[$kind] ?? []) as $id => $on) {
                if (!$on || empty($catalog[$kind][$id]['name'])) { continue; }
                $selected[$kind . ':' . $id] = [
                    'kind' => $kind, 'id' => (string) $id,
                    'name' => (string) $catalog[$kind][$id]['name'],
                ];
            }
        }
        return $selected;
    }

    private static function length(string $value): int {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    private static function turma_normalize(string $turma): string {
        $turma = remove_accents(function_exists('mb_strtolower') ? mb_strtolower(trim($turma), 'UTF-8') : strtolower(trim($turma)));
        $turma = preg_replace('/^(?:professora?|profa?)[.\s]+/u', '', $turma);
        return trim((string) preg_replace('/[^a-z0-9]+/u', ' ', (string) $turma));
    }

    private static function user_turmas(int $user_id, string $period, string $course): array {
        $raw = get_user_meta($user_id, self::TURMA_META, true);
        $data = is_array($raw) ? ($raw[$period][$course] ?? []) : [];
        return is_array($data) ? $data : [];
    }

    private static function validate_item(string $kind, string $id, array $selected): string {
        if (!in_array($kind, ['fixed', 'options'], true) || !$id || !isset($selected[$kind . ':' . $id])) {
            wp_send_json_error(['message' => 'Selecione uma disciplina de Meu Semestre.'], 400);
        }
        return $kind . ':' . $id;
    }

    public static function ajax_turma(): void {
        self::require_user();
        [$period, $course] = self::context();
        $uid = get_current_user_id();
        $selected = self::selected($uid, $period, $course);
        $kind = isset($_POST['kind']) ? sanitize_key(wp_unslash($_POST['kind'])) : '';
        $id = isset($_POST['id']) ? sanitize_key(wp_unslash($_POST['id'])) : '';
        $key = self::validate_item($kind, $id, $selected);
        $turma = isset($_POST['turma']) ? sanitize_text_field(wp_unslash($_POST['turma'])) : '';
        $turma = trim(preg_replace('/\s+/u', ' ', $turma));
        if (self::length($turma) > 40) { wp_send_json_error(['message' => 'A identificação da turma deve ter até 40 caracteres.'], 400); }
        $raw = get_user_meta($uid, self::TURMA_META, true);
        $all = is_array($raw) ? $raw : [];
        if ($turma === '') { unset($all[$period][$course][$key]); }
        else { $all[$period][$course][$key] = $turma; }
        if (!update_user_meta($uid, self::TURMA_META, $all) && get_user_meta($uid, self::TURMA_META, true) !== $all) {
            wp_send_json_error(['message' => 'Não foi possível salvar a turma.'], 500);
        }
        wp_send_json_success(['turma' => $turma]);
    }

    private static function valid_date(string $date, string $period): bool {
        if (!preg_match('/\A(20\d{2})-(\d{2})-(\d{2})\z/', $date, $m)) { return false; }
        $year = (int) substr($period, 0, 4);
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            && (int) $m[1] >= $year - 1 && (int) $m[1] <= $year + 2;
    }

    public static function ajax_create(): void {
        self::require_user();
        [$period, $course] = self::context();
        $uid = get_current_user_id();
        $selected = self::selected($uid, $period, $course);
        $kind = isset($_POST['kind']) ? sanitize_key(wp_unslash($_POST['kind'])) : '';
        $id = isset($_POST['id']) ? sanitize_key(wp_unslash($_POST['id'])) : '';
        $key = self::validate_item($kind, $id, $selected);
        $title = isset($_POST['title']) ? trim(sanitize_text_field(wp_unslash($_POST['title']))) : '';
        $type = isset($_POST['type']) ? sanitize_key(wp_unslash($_POST['type'])) : '';
        $date = isset($_POST['date']) ? sanitize_text_field(wp_unslash($_POST['date'])) : '';
        $time = isset($_POST['time']) ? sanitize_text_field(wp_unslash($_POST['time'])) : '';
        $notes = isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash($_POST['notes'])) : '';
        $scope = isset($_POST['scope']) ? sanitize_key(wp_unslash($_POST['scope'])) : '';
        // Nomes curtos como P1, P2, PF, T1 e até uma letra são válidos.
        if ($title === '' || self::length($title) > 100) {
            wp_send_json_error(['message' => $title === '' ? 'Digite um título para o compromisso.' : 'O título pode ter até 100 caracteres.'], 400);
        }
        if (!isset(self::EVENT_TYPES[$type])) {
            wp_send_json_error(['message' => 'Selecione um tipo de compromisso válido.'], 400);
        }
        if (!self::valid_date($date, $period) || ($time !== '' && !preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $time))) {
            wp_send_json_error(['message' => 'Data ou horário inválido.'], 400);
        }
        if (self::length($notes) > 450 || !in_array($scope, ['pessoal', 'comunidade'], true)) {
            wp_send_json_error(['message' => 'Descrição ou visibilidade inválida.'], 400);
        }
        $professor = CCIA_Meu_Semestre::professor_for($uid, $period, $course, $kind, $id);
        if ($scope === 'comunidade' && $professor === '') {
            wp_send_json_error(['message' => 'Informe o professor dessa disciplina em Meu Semestre antes de compartilhar uma data.'], 400);
        }
        if (!current_user_can('manage_options')) {
            $limit_key = 'ccia_cal_rate_' . $uid;
            $count = (int) get_transient($limit_key);
            if ($count >= 15) { wp_send_json_error(['message' => 'Limite de contribuições atingido. Tente novamente mais tarde.'], 429); }
            set_transient($limit_key, $count + 1, HOUR_IN_SECONDS);
        }
        // Publicação imediata apenas para datas pessoais; contribuições são sempre moderadas.
        $created = wp_insert_post([
            'post_type' => self::CPT, 'post_title' => $title, 'post_author' => $uid,
            'post_status' => $scope === 'pessoal' ? 'publish' : 'pending',
            'post_content' => '',
        ], true);
        if (is_wp_error($created) || !$created) {
            wp_send_json_error(['message' => 'Não foi possível criar o compromisso.'], 500);
        }
        foreach ([
            'period' => $period, 'course' => $course, 'kind' => $kind, 'discipline' => $id,
            'discipline_name' => $selected[$key]['name'], 'professor' => $professor, 'scope' => $scope,
            'event_type' => $type, 'event_date' => $date, 'event_time' => $time,
            'notes' => $notes,
        ] as $field => $value) { update_post_meta($created, '_ccia_cal_' . $field, $value); }
        wp_send_json_success(['message' => $scope === 'pessoal' ? 'Compromisso pessoal salvo.' : 'Data enviada à moderação do CCIA.']);
    }

    private static function get_visible(int $uid, string $period, string $course, array $selected, array $turmas): array {
        if (!$selected) { return []; }
        $posts = get_posts([
            'post_type' => self::CPT, 'post_status' => ['publish', 'pending'],
            'numberposts' => 500, 'orderby' => 'date', 'order' => 'DESC',
            'meta_query' => ['relation' => 'AND',
                ['key' => '_ccia_cal_period', 'value' => $period],
                ['key' => '_ccia_cal_course', 'value' => $course],
            ],
        ]);
        $events = [];
        foreach ($posts as $post) {
            $id = (int) $post->ID;
            $kind = (string) get_post_meta($id, '_ccia_cal_kind', true);
            $discipline = (string) get_post_meta($id, '_ccia_cal_discipline', true);
            $key = $kind . ':' . $discipline;
            if (!isset($selected[$key])) { continue; }
            $scope = (string) get_post_meta($id, '_ccia_cal_scope', true);
            $own = (int) $post->post_author === $uid;
            $pending = $post->post_status === 'pending';
            if ($scope === 'pessoal') {
                if (!$own) { continue; }
            } elseif ($scope === 'comunidade') {
                if ($pending && !$own) { continue; }
                $event_professor = (string) get_post_meta($id, '_ccia_cal_professor', true);
                if ($event_professor !== '') {
                    $current_professor = CCIA_Meu_Semestre::professor_for($uid, $period, $course, $kind, $discipline);
                    if ($current_professor === '' || self::turma_normalize($current_professor) !== self::turma_normalize($event_professor)) { continue; }
                } else {
                    // Datas enviadas antes da V1.0.1 continuam acessíveis via turma legada.
                    $old_turma = isset($turmas[$key]) ? self::turma_normalize((string) $turmas[$key]) : '';
                    $event_turma = self::turma_normalize((string) get_post_meta($id, '_ccia_cal_turma', true));
                    if ($old_turma === '' || $event_turma === '' || $old_turma !== $event_turma) { continue; }
                }
            } else { continue; }
            $events[] = [
                'id' => $id, 'title' => get_the_title($post),
                'type' => (string) get_post_meta($id, '_ccia_cal_event_type', true),
                'date' => (string) get_post_meta($id, '_ccia_cal_event_date', true),
                'time' => (string) get_post_meta($id, '_ccia_cal_event_time', true),
                'notes' => (string) get_post_meta($id, '_ccia_cal_notes', true),
                'scope' => $scope, 'professor' => (string) get_post_meta($id, '_ccia_cal_professor', true),
                'turma' => (string) get_post_meta($id, '_ccia_cal_turma', true),
                'discipline' => $selected[$key]['name'], 'kind' => $kind,
                'disciplineId' => $discipline, 'pending' => $pending,
                'own' => $own, 'canDelete' => $own && ($scope === 'pessoal' || $pending),
            ];
        }
        usort($events, static function ($a, $b): int {
            return strcmp($a['date'] . $a['time'], $b['date'] . $b['time']);
        });
        return $events;
    }

    public static function ajax_feed(): void {
        self::require_user();
        [$period, $course] = self::context();
        $uid = get_current_user_id();
        $selected = self::selected($uid, $period, $course);
        $turmas = self::user_turmas($uid, $period, $course);
        $items = [];
        foreach ($selected as $key => $item) {
            $item['professor'] = CCIA_Meu_Semestre::professor_for($uid, $period, $course, $item['kind'], $item['id']);
            $items[] = $item;
        }
        wp_send_json_success([
            'subjects' => $items,
            'events' => self::get_visible($uid, $period, $course, $selected, $turmas),
        ]);
    }

    public static function ajax_delete(): void {
        self::require_user();
        [$period, $course] = self::context();
        $uid = get_current_user_id();
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $post = $id ? get_post($id) : null;
        if (!$post || $post->post_type !== self::CPT || (int) $post->post_author !== $uid
            || get_post_meta($id, '_ccia_cal_period', true) !== $period
            || get_post_meta($id, '_ccia_cal_course', true) !== $course) {
            wp_send_json_error(['message' => 'Compromisso não encontrado.'], 404);
        }
        $scope = get_post_meta($id, '_ccia_cal_scope', true);
        if ($scope !== 'pessoal' && !($scope === 'comunidade' && $post->post_status === 'pending')) {
            wp_send_json_error(['message' => 'Uma data comunitária já aprovada só pode ser removida pela moderação.'], 403);
        }
        if (!wp_delete_post($id, true)) { wp_send_json_error(['message' => 'Falha ao excluir.'], 500); }
        wp_send_json_success(['message' => 'Compromisso removido.']);
    }

    public static function render(string $period, string $course): string {
        if (!self::authorized()) { return ''; }
        ob_start(); ?>
        <section class="ccia-cal" data-cal-root data-period="<?php echo esc_attr($period); ?>" data-course="<?php echo esc_attr($course); ?>" aria-label="Calendário acadêmico do estudante">
            <header class="ccia-cal-head">
                <div><span class="ccia-cal-kicker">CCIA / ACADÊMICO / MEU SEMESTRE</span>
                    <h2>Calendário acadêmico<span>.</span></h2>
                    <p>Provas, trabalhos e atividades das suas turmas, além de compromissos só seus.</p></div>
                <button type="button" class="ccia-cal-add" data-cal-open-form>+ Adicionar data</button>
            </header>
            <div class="ccia-cal-feedback" data-cal-message role="status" aria-live="polite">Carregando seu calendário...</div>
            <p class="ccia-cal-context">As datas compartilhadas são organizadas por <strong>disciplina e professor</strong>. Para escolher ou alterar o docente, use o cartão da disciplina em <strong>Meu Semestre</strong>.</p>
            <form class="ccia-cal-form" data-cal-form hidden>
                <div class="ccia-cal-formhead"><strong>Adicionar compromisso</strong><button type="button" data-cal-close-form aria-label="Fechar formulário">×</button></div>
                <div class="ccia-cal-fields">
                    <label>Disciplina<select name="kind_id" data-cal-subject required></select></label>
                    <label>Tipo<select name="type" required><option value="prova">Prova</option><option value="trabalho">Trabalho</option><option value="atividade">Atividade</option></select></label>
                    <label class="ccia-cal-titlefield">Título<input type="text" name="title" placeholder="Ex.: P2, entrega do projeto..." maxlength="100" required></label>
                    <label>Data<input type="date" name="date" required></label>
                    <label>Horário (opcional)<input type="time" name="time"></label>
                    <label>Visibilidade<select name="scope"><option value="comunidade">Compartilhar com minha turma (revisão do CCIA)</option><option value="pessoal">Somente eu</option></select></label>
                    <label class="ccia-cal-titlefield">Observações (opcional)<textarea name="notes" maxlength="450" rows="2" placeholder="Ex.: conteúdo da prova ou instruções do trabalho"></textarea></label>
                </div>
                <p class="ccia-cal-hint">Datas comunitárias são verificadas pela equipe antes de aparecer para outras pessoas. Dados pessoais ficam visíveis apenas na sua conta.</p>
                <button type="submit" class="ccia-cal-submit">Salvar data</button>
            </form>
            <div class="ccia-cal-layout">
                <div class="ccia-cal-month">
                    <div class="ccia-cal-monthbar"><div class="ccia-cal-month-nav"><button type="button" data-cal-prev aria-label="Mês anterior">‹</button><h3 data-cal-month-label></h3><button type="button" data-cal-next aria-label="Próximo mês">›</button></div><button type="button" data-cal-today>Hoje</button></div>
                    <div class="ccia-cal-weekdays" aria-hidden="true"><span>Seg</span><span>Ter</span><span>Qua</span><span>Qui</span><span>Sex</span><span>Sáb</span><span>Dom</span></div>
                    <div class="ccia-cal-days" data-cal-days role="group" aria-label="Datas do mês"></div>
                </div>
                <aside class="ccia-cal-upcoming"><div class="ccia-cal-sidehead"><h3 data-cal-list-title>Próximas datas</h3><div class="ccia-cal-filters"><button type="button" data-cal-filter="all" class="is-active">Todas</button><button type="button" data-cal-filter="comunidade">Turma</button><button type="button" data-cal-filter="pessoal">Pessoais</button></div></div><div data-cal-event-list class="ccia-cal-event-list"></div></aside>
            </div>
            <p class="ccia-cal-foot">Datas enviadas por estudantes precisam ser conferidas no plano de ensino ou com o docente. O calendário não substitui os canais oficiais.</p>
        </section>
        <?php return (string) ob_get_clean();
    }

    public static function admin_menu(): void {
        add_menu_page('Calendário CCIA — Moderação', 'Calendário CCIA', 'manage_options', 'ccia-calendario', [__CLASS__, 'admin_page'], 'dashicons-calendar-alt', 27);
    }

    public static function admin_moderate(): void {
        if (!current_user_can('manage_options')) { wp_die('Acesso negado.', 'CCIA', ['response' => 403]); }
        $id = isset($_POST['event_id']) ? absint($_POST['event_id']) : 0;
        if (!$id || !isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'ccia_cal_moderar_' . $id)) {
            wp_die('A solicitação expirou.', 'CCIA', ['response' => 403]);
        }
        $action = isset($_POST['decision']) ? sanitize_key(wp_unslash($_POST['decision'])) : '';
        $post = get_post($id);
        if (!$post || $post->post_type !== self::CPT || get_post_meta($id, '_ccia_cal_scope', true) !== 'comunidade') {
            wp_die('Registro inválido.', 'CCIA', ['response' => 400]);
        }
        $statuses = ['approve' => 'publish', 'reject' => 'draft', 'pending' => 'pending', 'delete' => 'trash'];
        if (!isset($statuses[$action])) { wp_die('Ação inválida.', 'CCIA', ['response' => 400]); }
        $updated = wp_update_post(['ID' => $id, 'post_status' => $statuses[$action]], true);
        if (is_wp_error($updated)) { wp_die('Falha ao atualizar.', 'CCIA', ['response' => 500]); }
        wp_safe_redirect(add_query_arg('ccia_cal_moderado', '1', admin_url('admin.php?page=ccia-calendario')));
        exit;
    }

    public static function admin_page(): void {
        if (!current_user_can('manage_options')) { return; }
        $tab = isset($_GET['situacao']) ? sanitize_key(wp_unslash($_GET['situacao'])) : 'pending';
        $statuses = ['pending' => 'Aguardando análise', 'publish' => 'Aprovadas', 'draft' => 'Recusadas'];
        if (!isset($statuses[$tab])) { $tab = 'pending'; }
        echo '<div class="wrap"><h1>Calendário CCIA — Moderação</h1><p>Datas comunitárias são visíveis aos colegas somente após aprovação. Confira a fonte, a disciplina e o professor antes de publicar.</p>';
        echo '<nav class="nav-tab-wrapper">';
        foreach ($statuses as $status => $label) {
            $count_query = new WP_Query(['post_type' => self::CPT, 'post_status' => $status, 'posts_per_page' => 1, 'fields' => 'ids', 'meta_query' => [['key' => '_ccia_cal_scope', 'value' => 'comunidade']]]);
            echo '<a class="nav-tab ' . ($tab === $status ? 'nav-tab-active' : '') . '" href="' . esc_url(add_query_arg('situacao', $status, admin_url('admin.php?page=ccia-calendario'))) . '">' . esc_html($label) . ' (' . (int) $count_query->found_posts . ')</a>';
        }
        echo '</nav>';
        if (isset($_GET['ccia_cal_moderado'])) { echo '<div class="notice notice-success"><p>Registro atualizado.</p></div>'; }
        $page = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        $query = new WP_Query([
            'post_type' => self::CPT, 'post_status' => $tab, 'posts_per_page' => 40, 'paged' => $page,
            'meta_query' => [['key' => '_ccia_cal_scope', 'value' => 'comunidade']],
        ]);
        echo '<table class="widefat striped" style="margin-top:16px"><thead><tr><th>Compromisso</th><th>Disciplina / Professor(a)</th><th>Origem</th><th>Informações</th><th>Ações</th></tr></thead><tbody>';
        if (!$query->have_posts()) { echo '<tr><td colspan="5">Não há datas nesta situação.</td></tr>'; }
        foreach ($query->posts as $post) {
            $id = (int) $post->ID; $author = get_userdata((int) $post->post_author);
            $date = (string) get_post_meta($id, '_ccia_cal_event_date', true);
            $time = (string) get_post_meta($id, '_ccia_cal_event_time', true);
            $discipline = (string) get_post_meta($id, '_ccia_cal_discipline_name', true);
            $turma = (string) get_post_meta($id, '_ccia_cal_turma', true);
            $professor = (string) get_post_meta($id, '_ccia_cal_professor', true);
            $course = (string) get_post_meta($id, '_ccia_cal_course', true);
            $period = (string) get_post_meta($id, '_ccia_cal_period', true);
            $notes = (string) get_post_meta($id, '_ccia_cal_notes', true);
            echo '<tr><td><strong>' . esc_html(get_the_title($post)) . '</strong><br><small>' . esc_html($date . ' ' . $time) . '</small></td>';
            echo '<td>' . esc_html($discipline) . '<br><small>' . esc_html(($professor !== '' ? $professor : ($turma !== '' ? 'Turma legada: ' . $turma : 'Não informado')) . ' · ' . strtoupper($course) . ' · ' . str_replace('-', '/', $period)) . '</small></td>';
            echo '<td>' . esc_html($author ? $author->display_name : 'Conta não localizada') . '<br><small>' . esc_html($author ? $author->user_email : '') . '</small></td>';
            echo '<td>' . esc_html($notes) . '</td><td>';
            foreach (['approve' => 'Aprovar', 'reject' => 'Recusar', 'pending' => 'Reabrir', 'delete' => 'Lixeira'] as $decision => $label) {
                if (($tab === 'pending' && $decision === 'pending') || ($tab === 'publish' && $decision === 'approve') || ($tab === 'draft' && $decision === 'reject')) { continue; }
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin:0 5px 5px 0">';
                echo '<input type="hidden" name="action" value="ccia_cal_moderar"><input type="hidden" name="event_id" value="' . $id . '">';
                echo '<input type="hidden" name="decision" value="' . esc_attr($decision) . '">';
                wp_nonce_field('ccia_cal_moderar_' . $id);
                echo '<button type="submit" class="button" onclick="return confirm(\'Confirmar esta ação?\')">' . esc_html($label) . '</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        if ($query->max_num_pages > 1) {
            echo '<p>' . wp_kses_post(paginate_links(['base' => add_query_arg(['situacao' => $tab, 'paged' => '%#%'], admin_url('admin.php?page=ccia-calendario')), 'format' => '', 'current' => $page, 'total' => $query->max_num_pages])) . '</p>';
        }
        echo '</div>';
    }
}
