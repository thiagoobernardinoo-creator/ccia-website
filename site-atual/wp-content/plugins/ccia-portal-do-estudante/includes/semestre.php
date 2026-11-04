<?php
/** Meu Semestre — painel de disciplinas em andamento e seletor recolhido. */
if (!defined('ABSPATH')) { exit; }

final class CCIA_Meu_Semestre {
    private const META = '_ccia_meu_semestre_v1';
    private const PROGRESS_META = '_ccia_progresso_academico_v1';
    private const PROFESSOR_META = '_ccia_professores_semestre_v1';
    private const PROFESSOR_CATALOG = 'ccia_professores_conhecidos_v1';
    private const NONCE = 'ccia_meu_semestre_salvar_v1';

    public static function init(): void {
        add_shortcode('ccia_meu_semestre', [__CLASS__, 'render']);
        add_action('wp_ajax_ccia_semestre_alterar', [__CLASS__, 'save_ajax']);
        add_action('wp_ajax_ccia_semestre_finalizar', [__CLASS__, 'finish_ajax']);
        add_action('wp_ajax_ccia_semestre_professor', [__CLASS__, 'professor_ajax']);
        add_action('wp_ajax_ccia_semestre_sugestoes_prof', [__CLASS__, 'professor_suggestions_ajax']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue']);
    }

    private static function authorized(): bool {
        if (!is_user_logged_in()) { return false; }
        if (current_user_can('manage_options')) { return true; }
        $user = wp_get_current_user();
        return in_array('ccia_estudante', (array) $user->roles, true)
            && get_user_meta($user->ID, '_ccia_email_verificado', true) === '1';
    }

    public static function enqueue(): void {
        wp_enqueue_style('ccia-meu-semestre', plugin_dir_url(dirname(__FILE__)) . 'assets/semestre.css', [], '1.0.2');
        wp_enqueue_script('ccia-meu-semestre', plugin_dir_url(dirname(__FILE__)) . 'assets/semestre.js', [], '1.0.2', true);
        wp_localize_script('ccia-meu-semestre', 'CCIA_SEMESTRE', [
            'url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(self::NONCE),
        ]);
    }

    private static function period(): string {
        $default = wp_date('Y') . '-' . ((int) wp_date('n') <= 6 ? '1' : '2');
        $period = isset($_GET['ccia_semestre']) && is_string($_GET['ccia_semestre'])
            ? sanitize_text_field(wp_unslash($_GET['ccia_semestre'])) : $default;
        return preg_match('/\A20\d{2}-[12]\z/', $period) ? $period : $default;
    }

    private static function course(): string {
        $course = isset($_GET['ccia_semestre_curso']) && is_string($_GET['ccia_semestre_curso'])
            ? sanitize_key(wp_unslash($_GET['ccia_semestre_curso'])) : '';
        if (!in_array($course, ['bcc', 'bcdia'], true)) {
            $course = (string) get_user_meta(get_current_user_id(), '_ccia_curso_preferido', true);
        }
        return in_array($course, ['bcc', 'bcdia'], true) ? $course : 'bcc';
    }

    private static function current_saved(int $user_id, string $period, string $course): array {
        $all = get_user_meta($user_id, self::META, true);
        $row = is_array($all) && isset($all[$period][$course]) && is_array($all[$period][$course])
            ? $all[$period][$course] : [];
        return [
            'fixed' => isset($row['fixed']) && is_array($row['fixed']) ? $row['fixed'] : [],
            'options' => isset($row['options']) && is_array($row['options']) ? $row['options'] : [],
        ];
    }

    /** Docente do estudante, separado do histórico de aprovações e do registro de presença. */
    public static function professor_for(int $user_id, string $period, string $course, string $kind, string $id): string {
        $all = get_user_meta($user_id, self::PROFESSOR_META, true);
        return is_array($all) ? (string) ($all[$period][$course][$kind . ':' . $id] ?? '') : '';
    }

    private static function clean_professor($raw): string {
        if (!is_string($raw)) { return ''; }
        return trim((string) preg_replace('/\s+/u', ' ', sanitize_text_field(wp_unslash($raw))));
    }

    /** Professores conhecidos por disciplina. Não contém dados de estudantes. */
    private static function professor_catalog_key(string $course, string $kind, string $id): string {
        return $course . '|' . $kind . '|' . $id;
    }

    /** Igualdade conservadora: ignora maiúsculas, acentos e o prefixo Prof(a). */
    private static function professor_comparison_key(string $name): string {
        $name = remove_accents(function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name));
        $name = preg_replace('/^(?:professora?|profa?)\.?\s+/u', '', $name);
        return trim((string) preg_replace('/[^a-z0-9]+/u', ' ', (string) $name));
    }

    private static function known_professors(int $user_id, string $period, string $course, string $kind, string $id): array {
        $all = get_option(self::PROFESSOR_CATALOG, []);
        $key = self::professor_catalog_key($course, $kind, $id);
        $names = is_array($all) && isset($all[$key]) && is_array($all[$key]) ? $all[$key] : [];
        // Inclui o docente do estudante, mesmo para cadastros anteriores à atualização.
        $current = self::professor_for($user_id, $period, $course, $kind, $id);
        if ($current !== '') { $names[] = $current; }
        // Inclui docentes já presentes em eventos (públicos ou pendentes) deste componente.
        $events = get_posts([
            'post_type' => 'ccia_cal_evento', 'post_status' => ['publish', 'pending'],
            'fields' => 'ids', 'numberposts' => 100, 'no_found_rows' => true,
            'meta_query' => ['relation' => 'AND',
                ['key' => '_ccia_cal_course', 'value' => $course],
                ['key' => '_ccia_cal_kind', 'value' => $kind],
                ['key' => '_ccia_cal_discipline', 'value' => $id],
            ],
        ]);
        foreach ($events as $event_id) {
            $name = (string) get_post_meta((int) $event_id, '_ccia_cal_professor', true);
            if ($name !== '') { $names[] = $name; }
        }
        $unique = [];
        foreach ($names as $name) {
            if (!is_string($name)) { continue; }
            $name = trim(sanitize_text_field($name));
            $normalized = self::professor_comparison_key($name);
            if ($normalized !== '' && strlen($name) <= 150 && !isset($unique[$normalized])) {
                $unique[$normalized] = $name;
            }
        }
        $names = array_values($unique);
        natcasesort($names);
        return array_slice(array_values($names), 0, 100);
    }

    /** Só unifica nomes comprovadamente iguais; nomes parecidos exigem seleção explícita. */
    private static function canonical_professor(int $user_id, string $period, string $course, string $kind, string $id, string $name): string {
        $key = self::professor_comparison_key($name);
        foreach (self::known_professors($user_id, $period, $course, $kind, $id) as $known) {
            if (self::professor_comparison_key($known) === $key) { return $known; }
        }
        return $name;
    }

    private static function register_professor(string $course, string $kind, string $id, string $name): void {
        $all = get_option(self::PROFESSOR_CATALOG, []);
        if (!is_array($all)) { $all = []; }
        $key = self::professor_catalog_key($course, $kind, $id);
        $names = isset($all[$key]) && is_array($all[$key]) ? $all[$key] : [];
        $normalized = self::professor_comparison_key($name);
        foreach ($names as $old) {
            if (is_string($old) && self::professor_comparison_key($old) === $normalized) { return; }
        }
        if (count($names) >= 100) { return; }
        $names[] = $name;
        $all[$key] = $names;
        update_option(self::PROFESSOR_CATALOG, $all, false);
    }

    public static function professor_suggestions_ajax(): void {
        if (!self::authorized() || !check_ajax_referer(self::NONCE, 'nonce', false)) {
            wp_send_json_error(['message' => 'Sessão expirada ou não autorizada.'], 403);
        }
        [$period, $course, $kind, $id] = self::valid_request();
        wp_send_json_success(['professors' => self::known_professors(get_current_user_id(), $period, $course, $kind, $id)]);
    }

    private static function save_professor(int $user_id, string $period, string $course, string $kind, string $id, string $name): bool {
        $raw = get_user_meta($user_id, self::PROFESSOR_META, true);
        $all = is_array($raw) ? $raw : [];
        $all[$period][$course][$kind . ':' . $id] = $name;
        $saved = update_user_meta($user_id, self::PROFESSOR_META, $all)
            || get_user_meta($user_id, self::PROFESSOR_META, true) === $all;
        if ($saved) { self::register_professor($course, $kind, $id, $name); }
        return $saved;
    }

    private static function validate_professor(string $name): void {
        $size = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
        if ($size < 2 || $size > 100) {
            wp_send_json_error(['message' => 'Informe o nome do(a) professor(a), de 2 a 100 caracteres.'], 400);
        }
    }

    public static function professor_ajax(): void {
        if (!self::authorized() || !check_ajax_referer(self::NONCE, 'nonce', false)) {
            wp_send_json_error(['message' => 'Sessão expirada ou não autorizada.'], 403);
        }
        [$period, $course, $kind, $id] = self::valid_request();
        $selected = self::current_saved(get_current_user_id(), $period, $course);
        if (empty($selected[$kind][$id])) {
            wp_send_json_error(['message' => 'Essa disciplina não está em Meu Semestre.'], 409);
        }
        $name = self::clean_professor($_POST['professor'] ?? '');
        self::validate_professor($name);
        $name = self::canonical_professor(get_current_user_id(), $period, $course, $kind, $id, $name);
        if (!self::save_professor(get_current_user_id(), $period, $course, $kind, $id, $name)) {
            wp_send_json_error(['message' => 'Não foi possível salvar o professor.'], 500);
        }
        wp_send_json_success(['professor' => $name]);
    }

    private static function valid_request(): array {
        $period = isset($_POST['period']) && is_string($_POST['period'])
            ? sanitize_text_field(wp_unslash($_POST['period'])) : '';
        $course = isset($_POST['course']) && is_string($_POST['course'])
            ? sanitize_key(wp_unslash($_POST['course'])) : '';
        $kind = isset($_POST['kind']) && is_string($_POST['kind'])
            ? sanitize_key(wp_unslash($_POST['kind'])) : '';
        $id = isset($_POST['id']) && is_string($_POST['id'])
            ? sanitize_key(wp_unslash($_POST['id'])) : '';
        if (!preg_match('/\A20\d{2}-[12]\z/', $period)
            || !in_array($course, ['bcc', 'bcdia'], true)
            || !in_array($kind, ['fixed', 'options'], true) || !$id) {
            wp_send_json_error(['message' => 'Dados do semestre inválidos.'], 400);
        }
        $catalog = CCIA_Progresso_Academico::evaluation_catalog($course);
        if (empty($catalog[$kind]) || !isset($catalog[$kind][$id])) {
            wp_send_json_error(['message' => 'Disciplina não localizada no currículo escolhido.'], 400);
        }
        return [$period, $course, $kind, $id];
    }

    private static function save_meta(int $user_id, array $all): bool {
        return update_user_meta($user_id, self::META, $all)
            || get_user_meta($user_id, self::META, true) === $all;
    }

    /** Remove apenas do semestre indicado, preservando os demais semestres e o histórico. */
    public static function clear_item_for_period(int $user_id, string $period, string $course, string $kind, string $id): bool {
        if (!preg_match('/\A20\d{2}-[12]\z/', $period)
            || !in_array($course, ['bcc', 'bcdia'], true)
            || !in_array($kind, ['fixed', 'options'], true)) { return false; }
        $raw = get_user_meta($user_id, self::META, true);
        if (!is_array($raw) || !isset($raw[$period][$course][$kind][$id])) { return true; }
        unset($raw[$period][$course][$kind][$id]);
        return self::save_meta($user_id, $raw);
    }

    public static function save_ajax(): void {
        if (!self::authorized()) {
            wp_send_json_error(['message' => 'Entre em uma conta institucional confirmada.'], 403);
        }
        if (!check_ajax_referer(self::NONCE, 'nonce', false)) {
            wp_send_json_error(['message' => 'Sessão expirada. Atualize a página.'], 403);
        }
        [$period, $course, $kind, $id] = self::valid_request();
        $selected = isset($_POST['selected']) && is_string($_POST['selected'])
            ? sanitize_key(wp_unslash($_POST['selected'])) : '';
        if (!in_array($selected, ['0', '1'], true)) {
            wp_send_json_error(['message' => 'Operação inválida.'], 400);
        }
        $user_id = get_current_user_id();
        $raw = get_user_meta($user_id, self::META, true);
        $all = is_array($raw) ? $raw : [];
        if (!isset($all[$period]) || !is_array($all[$period])) { $all[$period] = []; }
        if (!isset($all[$period][$course]) || !is_array($all[$period][$course])) { $all[$period][$course] = []; }
        if (!isset($all[$period][$course][$kind]) || !is_array($all[$period][$course][$kind])) {
            $all[$period][$course][$kind] = [];
        }
        if ($selected === '1') {
            $professor = self::clean_professor($_POST['professor'] ?? '');
            self::validate_professor($professor);
            $professor = self::canonical_professor($user_id, $period, $course, $kind, $id, $professor);
            if (!self::save_professor($user_id, $period, $course, $kind, $id, $professor)) {
                wp_send_json_error(['message' => 'Não foi possível salvar o professor.'], 500);
            }
            $all[$period][$course][$kind][$id] = 1;
        }
        else { unset($all[$period][$course][$kind][$id]); }
        if (!self::save_meta($user_id, $all)) {
            wp_send_json_error(['message' => 'Não foi possível salvar. Tente novamente.'], 500);
        }
        wp_send_json_success(['selected' => $selected === '1', 'id' => $id, 'professor' => $selected === '1' ? $professor : '']);
    }

    /** Concluir ou reprovar sincroniza o semestre com Minha Graduação. */
    public static function finish_ajax(): void {
        if (!self::authorized()) {
            wp_send_json_error(['message' => 'Entre em uma conta institucional confirmada.'], 403);
        }
        if (!check_ajax_referer(self::NONCE, 'nonce', false)) {
            wp_send_json_error(['message' => 'Sessão expirada. Atualize a página.'], 403);
        }
        [$period, $course, $kind, $id] = self::valid_request();
        $status = isset($_POST['status']) && is_string($_POST['status'])
            ? sanitize_key(wp_unslash($_POST['status'])) : '';
        if (!in_array($status, ['aprovada', 'reprovada'], true)) {
            wp_send_json_error(['message' => 'Situação da disciplina inválida.'], 400);
        }
        $user_id = get_current_user_id();
        $saved = self::current_saved($user_id, $period, $course);
        if (empty($saved[$kind][$id])) {
            wp_send_json_error(['message' => 'Esta disciplina não está selecionada neste semestre. Atualize a página.'], 409);
        }
        $old_progress = get_user_meta($user_id, self::PROGRESS_META, true);
        $all_progress = is_array($old_progress) ? $old_progress : [];
        if (!isset($all_progress[$course]) || !is_array($all_progress[$course])) { $all_progress[$course] = []; }
        if (!isset($all_progress[$course][$kind]) || !is_array($all_progress[$course][$kind])) {
            $all_progress[$course][$kind] = [];
        }
        $all_progress[$course][$kind][$id] = $status;
        if (!update_user_meta($user_id, self::PROGRESS_META, $all_progress)
            && get_user_meta($user_id, self::PROGRESS_META, true) !== $all_progress) {
            wp_send_json_error(['message' => 'Não foi possível atualizar Minha Graduação.'], 500);
        }
        if (!self::clear_item_for_period($user_id, $period, $course, $kind, $id)) {
            // Evita deixar uma atualização parcial se o segundo registro falhar.
            if (is_array($old_progress)) { update_user_meta($user_id, self::PROGRESS_META, $old_progress); }
            else { delete_user_meta($user_id, self::PROGRESS_META); }
            wp_send_json_error(['message' => 'Não foi possível concluir a movimentação. Atualize e tente novamente.'], 500);
        }
        wp_send_json_success(['id' => $id, 'kind' => $kind, 'course' => $course, 'status' => $status]);
    }

    private static function detail(array $row, string $kind, string $course): string {
        if ($kind === 'fixed') { return 'Obrigatória · ' . (int) ($row['semester'] ?? 0) . 'º período'; }
        if ($course === 'bcc') {
            return ($row['group'] ?? '') === 'tecnologica' ? 'Optativa · Formação Tecnológica' : 'Optativa · Formação Complementar';
        }
        return 'Optativa · BCDIA';
    }

    private static function picker_item(array $row, string $kind, bool $selected, string $course, array $absence, array $grades, string $professor): string {
        $name = (string) ($row['name'] ?? '');
        $id = (string) ($row['id'] ?? '');
        $detail = self::detail($row, $kind, $course);
        $html = '<div class="ccia-sem-item" data-sem-item data-kind="' . esc_attr($kind) . '" data-id="'
            . esc_attr($id) . '" data-name="' . esc_attr($name) . '" data-detail="' . esc_attr($detail)
            . '" data-professor="' . esc_attr($professor) . '" data-selected="' . ($selected ? '1' : '0')
            . '" data-faltas-total="' . (int) $absence['total']
            . '" data-faltas-per-day="' . (int) $absence['per_day']
            . '" data-faltas-absent="' . (int) $absence['absent']
            . '" data-notas-record="' . esc_attr(wp_json_encode($grades, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) . '">';
        $html .= '<div class="ccia-sem-item-name"><strong>' . esc_html($name) . '</strong><small>' . esc_html($detail) . '</small></div>';
        $html .= '<button type="button" data-sem-toggle' . ($selected ? ' disabled' : '') . '>'
            . '<span data-sem-button-label>' . ($selected ? 'Selecionada' : '+ Adicionar') . '</span></button></div>';
        return $html;
    }

    private static function selected_card(array $row, string $kind, string $course, array $absence, array $grades, string $professor): string {
        $id = (string) ($row['id'] ?? '');
        $name = (string) ($row['name'] ?? '');
        $detail = self::detail($row, $kind, $course);
        $html = '<article class="ccia-sem-card" data-sem-card data-kind="' . esc_attr($kind) . '" data-id="' . esc_attr($id) . '">';
        $html .= '<div class="ccia-sem-card-heading"><span class="ccia-sem-card-kicker">Em andamento</span>';
        $html .= '<h3>' . esc_html($name) . '</h3><p>' . esc_html($detail) . '</p>';
        $html .= '<div class="ccia-sem-prof"><span data-sem-prof-label>' . ($professor !== '' ? 'Professor(a): ' . esc_html($professor) : 'Professor(a) ainda não informado') . '</span>';
        $html .= '<button type="button" data-sem-edit-prof aria-label="Alterar professor(a) de ' . esc_attr($name) . '">' . ($professor !== '' ? 'Alterar' : 'Escolher') . '</button></div></div>';
        $html .= CCIA_Contador_Faltas::widget($absence);
        $html .= CCIA_Calculadora_Notas::widget($grades);
        $html .= '<div class="ccia-sem-card-actions"><button type="button" data-sem-finish="aprovada" class="ccia-sem-approved" aria-label="Concluir ' . esc_attr($name) . ' como aprovada">✓ Aprovada</button>';
        $html .= '<button type="button" data-sem-finish="reprovada" class="ccia-sem-failed" aria-label="Marcar ' . esc_attr($name) . ' como reprovada">Reprovada</button>';
        $html .= '<button type="button" data-sem-remove aria-label="Retirar ' . esc_attr($name) . ' do semestre">Retirar</button></div></article>';
        return $html;
    }

    public static function render(): string {
        if (!self::authorized()) {
            return '<section class="ccia-sem-locked">Entre em uma conta institucional confirmada para organizar seu semestre.</section>';
        }
        $period = self::period();
        $course = self::course();
        $catalog = CCIA_Progresso_Academico::evaluation_catalog($course);
        if (empty($catalog['fixed'])) {
            return '<section class="ccia-sem-locked">Não foi possível carregar as disciplinas. Verifique os plugins de fluxograma.</section>';
        }
        $saved = self::current_saved(get_current_user_id(), $period, $course);
        $total = 0;
        foreach (['fixed', 'options'] as $kind) {
            foreach (($catalog[$kind] ?? []) as $id => $_row) {
                if (!empty($saved[$kind][$id])) { $total++; }
            }
        }
        $html = '<section class="ccia-meu-semestre" id="ccia-meu-semestre" data-sem-root data-period="'
            . esc_attr($period) . '" data-course="' . esc_attr($course) . '">';
        $html .= '<header class="ccia-sem-header"><span class="ccia-sem-eyebrow">CCIA / ACADÊMICO / ORGANIZAÇÃO PESSOAL</span>';
        $html .= '<h2>Meu semestre<span class="ccia-sem-dot">.</span></h2>';
        $html .= '<p>Acompanhe apenas as disciplinas em andamento. Adicione matérias pelo catálogo e, ao finalizar uma, envie sua situação para Minha Graduação.</p></header>';
        $html .= '<form method="get" class="ccia-sem-settings">';
        $html .= '<label>Curso<select name="ccia_semestre_curso"><option value="bcc"' . selected($course, 'bcc', false)
            . '>BCC · Computação</option><option value="bcdia"' . selected($course, 'bcdia', false) . '>BCDIA · Dados e IA</option></select></label>';
        $html .= '<label>Período letivo<select name="ccia_semestre">';
        $year_now = (int) wp_date('Y');
        for ($year = max(2020, $year_now - 6); $year <= $year_now + 2; $year++) {
            foreach ([1, 2] as $half) {
                $val = $year . '-' . $half;
                $html .= '<option value="' . esc_attr($val) . '"' . selected($period, $val, false) . '>'
                    . esc_html($year . '/' . $half) . '</option>';
            }
        }
        $html .= '</select></label><button type="submit" class="ccia-sem-view">Ver semestre</button></form>';
        $html .= '<div class="ccia-sem-overview"><span><strong data-sem-total>' . (int) $total . '</strong> disciplina(s) em andamento</span>';
        $html .= '<span class="ccia-sem-sync" data-sem-status role="status" aria-live="polite">Alterações salvas automaticamente.</span></div>';

        $html .= '<div class="ccia-sem-cards" data-sem-cards>';
        foreach (['fixed', 'options'] as $kind) {
            foreach (($catalog[$kind] ?? []) as $row) {
                if (empty($saved[$kind][$row['id']])) { continue; }
                $html .= self::selected_card($row, $kind, $course, CCIA_Contador_Faltas::record(get_current_user_id(), $period, $course, $kind, $row['id']), CCIA_Calculadora_Notas::record(get_current_user_id(), $period, $course, $kind, $row['id']), self::professor_for(get_current_user_id(), $period, $course, $kind, $row['id']));
            }
        }
        $html .= '</div><div class="ccia-sem-zero" data-sem-zero' . ($total ? ' hidden' : '') . '>';
        $html .= '<strong>Nenhuma disciplina em andamento.</strong><p>Abra “Adicionar disciplina” para montar seu semestre.</p></div>';

        $html .= '<details class="ccia-sem-picker" data-sem-picker><summary><span>+ Adicionar disciplina</span><small>Pesquisar no catálogo ' . ($course === 'bcc' ? 'BCC' : 'BCDIA') . '</small></summary>';
        $html .= '<div class="ccia-sem-picker-body"><div class="ccia-sem-filters"><label class="ccia-sem-search"><span class="screen-reader-text">Pesquisar disciplina</span>';
        $html .= '<input type="search" data-sem-search placeholder="Digite o nome da disciplina..." autocomplete="off"></label>';
        $html .= '<div class="ccia-sem-filterbuttons" role="group" aria-label="Filtrar catálogo">';
        $html .= '<button type="button" class="is-active" data-sem-filter="all" aria-pressed="true">Todas</button>';
        $html .= '<button type="button" data-sem-filter="fixed" aria-pressed="false">Obrigatórias</button>';
        $html .= '<button type="button" data-sem-filter="options" aria-pressed="false">Optativas</button></div></div>';
        $html .= '<div class="ccia-sem-list" data-sem-list>';
        foreach (['fixed', 'options'] as $kind) {
            $items = $catalog[$kind] ?? [];
            if (!$items) { continue; }
            $html .= '<div class="ccia-sem-group" data-sem-group="' . esc_attr($kind) . '">';
            $html .= '<h3>' . ($kind === 'fixed' ? 'Disciplinas obrigatórias' : 'Disciplinas optativas') . '</h3>';
            foreach ($items as $row) {
                if (!is_array($row) || empty($row['id']) || empty($row['name'])) { continue; }
                $html .= self::picker_item($row, $kind, !empty($saved[$kind][$row['id']]), $course, CCIA_Contador_Faltas::record(get_current_user_id(), $period, $course, $kind, $row['id']), CCIA_Calculadora_Notas::record(get_current_user_id(), $period, $course, $kind, $row['id']), self::professor_for(get_current_user_id(), $period, $course, $kind, $row['id']));
            }
            $html .= '</div>';
        }
        $html .= '<p class="ccia-sem-empty" data-sem-empty hidden>Nenhuma disciplina disponível com essa pesquisa.</p></div></div></details>';
        $html .= '<dialog class="ccia-sem-prof-dialog" data-sem-prof-dialog aria-labelledby="ccia-sem-prof-title"><form method="dialog" data-sem-prof-form>';
        $html .= '<span class="ccia-sem-prof-eyebrow">MEU SEMESTRE / DOCENTE</span><h3 id="ccia-sem-prof-title">Qual é o seu professor?</h3>';
        $html .= '<p data-sem-prof-subject></p><label>Professor(a)<input type="text" name="professor" minlength="2" maxlength="100" placeholder="Ex.: Maria Silva" autocomplete="off" required></label>';
        $html .= '<div class="ccia-sem-prof-suggestions" data-sem-prof-suggestions hidden><strong>Professores parecidos já cadastrados</strong><div data-sem-prof-choices></div><button type="button" data-sem-prof-different hidden>É outro professor: manter o nome digitado</button></div>';
        $html .= '<p class="ccia-sem-prof-tip">Se o nome já estiver cadastrado, selecione a sugestão para que as datas sejam compartilhadas com a turma correta.</p>';
        $html .= '<div class="ccia-sem-prof-buttons"><button type="button" data-sem-prof-cancel>Cancelar</button><button type="submit" data-sem-prof-submit>Salvar professor(a)</button></div>';
        $html .= '<p data-sem-prof-msg role="status"></p></form></dialog>';
        $html .= CCIA_Calendario_Academico::render($period, $course);
        $html .= '<p class="ccia-sem-footnote">Aprovar ou reprovar aqui atualiza Minha Graduação. Retirar apenas remove a disciplina do semestre, sem mudar seu histórico. Estas informações são pessoais e não substituem os registros da UFSCar.</p>';
        $html .= '<noscript><p>Ative o JavaScript para editar as disciplinas.</p></noscript></section>';
        return $html;
    }
}
