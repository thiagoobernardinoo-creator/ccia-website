<?php
/** Acompanhamento acadêmico pessoal — sem integração com histórico oficial. */
if (!defined('ABSPATH')) { exit; }

final class CCIA_Progresso_Academico {
    private const META = '_ccia_progresso_academico_v1';
    private const META_COURSE = '_ccia_curso_preferido';
    private const ALLOWED = ['' => true, 'aprovada' => true, 'reprovada' => true];

    public static function init(): void {
        add_shortcode('ccia_minha_graduacao', [__CLASS__, 'render']);
        add_action('admin_post_ccia_salvar_progresso', [__CLASS__, 'save']);
        add_action('admin_post_nopriv_ccia_salvar_progresso', [__CLASS__, 'deny_save']);
        add_action('wp_ajax_ccia_atualizar_item_progresso', [__CLASS__, 'save_item_ajax']);
    }

    private static function authorized(): bool {
        if (!is_user_logged_in()) { return false; }
        if (current_user_can('manage_options')) { return true; }
        $user = wp_get_current_user();
        return in_array('ccia_estudante', (array) $user->roles, true) &&
            get_user_meta($user->ID, '_ccia_email_verificado', true) === '1';
    }

    public static function deny_save(): void {
        wp_die('É necessário entrar na sua conta para salvar o progresso.', 'CCIA', ['response' => 403]);
    }

    private static function source(string $course, string $kind): array {
        $file = $course === 'bcc' ? 'bcc' : 'bcdia';
        $filename = $kind === 'disciplinas' ? $file . '.json' : 'optativas.json';
        // Lemos a mesma fonte utilizada pelos fluxogramas que já estão instalados.
        $path = WP_PLUGIN_DIR . '/ccia-fluxograma-' . $file . '/assets/data/' . $filename;
        if (!is_readable($path)) { return []; }
        $data = json_decode((string) file_get_contents($path), true);
        return is_array($data) ? $data : [];
    }

    private static function course_data(string $course): array {
        $raw_fixed = self::source($course, 'disciplinas');
        $raw_options = self::source($course, 'optativas');
        if (empty($raw_fixed['disciplinas']) || !$raw_options) { return []; }
        $fixed = [];
        foreach ($raw_fixed['disciplinas'] as $row) {
            if (!is_array($row)) { continue; }
            $is_fixed = $course === 'bcc' ? empty($row['optativa']) : (($row['natureza'] ?? '') === 'Obrigatória');
            if (!$is_fixed || empty($row['id']) || empty($row['nome'])) { continue; }
            $id = sanitize_key((string) $row['id']);
            if (!$id || isset($fixed[$id])) { continue; }
            $fixed[$id] = [
                'id' => $id,
                'name' => (string) $row['nome'],
                'semester' => max(1, (int) ($row['perfil'] ?? 1)),
                'credits' => (int) ($row['creditos'] ?? 0),
                'hours' => (int) ($row['horas'] ?? 0),
            ];
        }
        $options = [];
        $catalogs = $course === 'bcc' ? ['tecnologica' => 'formacao_tecnologica', 'complementar' => 'formacao_complementar'] : ['geral' => 'formacao_tecnologica'];
        foreach ($catalogs as $group => $field) {
            foreach (($raw_options[$field] ?? []) as $row) {
                if (!is_array($row) || empty($row['nome'])) { continue; }
                // Para BCDIA, a lista de 28 optativas é a única que gera horas optativas.
                $id = 'o_' . substr(hash('sha256', $group . '|' . strtolower(remove_accents(trim((string) $row['nome'])))), 0, 20);
                $options[$id] = [
                    'id' => $id,
                    'name' => (string) $row['nome'],
                    'group' => $group,
                    'credits' => max(0, (int) ($row['creditos'] ?? 0)),
                    'hours' => max(0, (int) ($row['horas'] ?? ((int) ($row['creditos'] ?? 0) * 15))),
                    'semester' => (int) ($row['perfil_referencia'] ?? 0),
                ];
            }
        }
        return ['fixed' => $fixed, 'options' => $options];
    }

    /** Catálogo da avaliação: mesmas IDs e grupos utilizados pelo progresso pessoal. */
    public static function evaluation_catalog(string $course): array {
        if (!in_array($course, ['bcc', 'bcdia'], true)) { return []; }
        return self::course_data($course);
    }

    /** Somente o progresso do próprio usuário autenticado é consultado. */
    public static function evaluation_status(int $user_id, string $course, string $kind, string $id): string {
        if ($user_id <= 0 || $user_id !== get_current_user_id()) { return ''; }
        if (!in_array($course, ['bcc', 'bcdia'], true) || !in_array($kind, ['fixed', 'options'], true)) { return ''; }
        $data = self::progress($user_id, $course);
        $status = (string) ($data[$kind][$id] ?? '');
        return in_array($status, ['aprovada', 'reprovada'], true) ? $status : '';
    }

    /** Estados compartilhados pelo painel Minha Graduação e pelos dois fluxogramas. */
    public static function flow_context(): array {
        if (!self::authorized()) { return ['active' => false]; }
        $result = ['active' => true, 'courses' => []];
        foreach (['bcc', 'bcdia'] as $course) {
            $curriculum = self::course_data($course);
            if (!$curriculum) { continue; }
            $progress = self::progress(get_current_user_id(), $course);
            $fixed = [];
            $options = [];
            $names = [];
            foreach ($curriculum['fixed'] as $id => $_item) {
                $value = (string) ($progress['fixed'][$id] ?? '');
                if ($value === 'aprovada' || $value === 'reprovada') { $fixed[$id] = $value; }
            }
            foreach ($curriculum['options'] as $id => $item) {
                $names[] = ['id' => $id, 'name' => $item['name']];
                $value = (string) ($progress['options'][$id] ?? '');
                if ($value === 'aprovada' || $value === 'reprovada') { $options[$id] = $value; }
            }
            $result['courses'][$course] = ['fixed' => $fixed, 'options' => $options, 'optionNames' => $names];
        }
        return $result;
    }

    private static function progress(int $user_id, string $course): array {
        $all = get_user_meta($user_id, self::META, true);
        $data = is_array($all) && isset($all[$course]) && is_array($all[$course]) ? $all[$course] : [];
        return [
            'fixed' => isset($data['fixed']) && is_array($data['fixed']) ? $data['fixed'] : [],
            'options' => isset($data['options']) && is_array($data['options']) ? $data['options'] : [],
        ];
    }

    public static function save(): void {
        if (!self::authorized()) { wp_die('Acesso não autorizado.', 'CCIA', ['response' => 403]); }
        if (!isset($_POST['ccia_progresso_nonce']) || !wp_verify_nonce(
            sanitize_text_field(wp_unslash($_POST['ccia_progresso_nonce'])), 'ccia_salvar_progresso'
        )) { wp_die('Sessão expirada. Atualize a página e tente novamente.', 'CCIA', ['response' => 403]); }
        $course = isset($_POST['ccia_curso']) ? sanitize_key(wp_unslash($_POST['ccia_curso'])) : '';
        if (!in_array($course, ['bcc', 'bcdia'], true)) { wp_die('Curso inválido.', 'CCIA', ['response' => 400]); }
        $data = self::course_data($course);
        if (!$data) { wp_die('Matriz curricular não encontrada. Nenhuma informação foi alterada.', 'CCIA', ['response' => 503]); }
        $raw = isset($_POST['ccia_estado']) && is_array($_POST['ccia_estado']) ? wp_unslash($_POST['ccia_estado']) : [];
        $clean = ['fixed' => [], 'options' => []];
        foreach (['fixed', 'options'] as $group) {
            if (isset($raw[$group]) && !is_array($raw[$group])) { continue; }
            $posted = isset($raw[$group]) ? $raw[$group] : [];
            foreach ($data[$group] as $id => $_item) {
                $status = isset($posted[$id]) && is_string($posted[$id]) ? sanitize_key($posted[$id]) : '';
                if (!isset(self::ALLOWED[$status])) { continue; }
                if ($status !== '') { $clean[$group][$id] = $status; }
            }
        }
        $user_id = get_current_user_id();
        $old = get_user_meta($user_id, self::META, true);
        $all = is_array($old) ? $old : [];
        $all[$course] = $clean; // Preserva integralmente as marcações do outro curso.
        update_user_meta($user_id, self::META, $all);
        update_user_meta($user_id, self::META_COURSE, $course);
        $referer = wp_get_referer();
        $target = wp_validate_redirect($referer ?: '', home_url('/'));
        $target = remove_query_arg(['ccia_salvo', 'ccia_curso'], $target);
        $target = add_query_arg(['ccia_salvo' => '1', 'ccia_curso' => $course], $target);
        wp_safe_redirect($target . '#ccia-progresso');
        exit;
    }

    /** Persistência individual via AJAX, com acesso e IDs verificados no servidor. */
    public static function save_item_ajax(): void {
    if (!self::authorized()) {
        wp_send_json_error(['message' => 'Entre na sua conta confirmada para salvar o progresso.'], 403);
    }
    if (!check_ajax_referer('ccia_atualizar_item_progresso', 'nonce', false)) {
        wp_send_json_error(['message' => 'Sessão expirada. Recarregue a página para continuar.'], 403);
    }
    $course = isset($_POST['curso']) && is_string($_POST['curso']) ? sanitize_key(wp_unslash($_POST['curso'])) : '';
    $kind = isset($_POST['grupo']) && is_string($_POST['grupo']) ? sanitize_key(wp_unslash($_POST['grupo'])) : '';
    $id = isset($_POST['id']) && is_string($_POST['id']) ? sanitize_key(wp_unslash($_POST['id'])) : '';
    $status = isset($_POST['situacao']) && is_string($_POST['situacao']) ? sanitize_key(wp_unslash($_POST['situacao'])) : '';
    if (!in_array($course, ['bcc', 'bcdia'], true) || !in_array($kind, ['fixed', 'options'], true) || !array_key_exists($status, self::ALLOWED)) {
        wp_send_json_error(['message' => 'Dados inválidos. Nenhuma alteração foi gravada.'], 400);
    }
    $curriculum = self::course_data($course);
    if (empty($curriculum[$kind]) || !isset($curriculum[$kind][$id])) {
        wp_send_json_error(['message' => 'Disciplina não encontrada na matriz.'], 400);
    }
    $user_id = get_current_user_id();
    $old = get_user_meta($user_id, self::META, true);
    $all = is_array($old) ? $old : [];
    if (!isset($all[$course]) || !is_array($all[$course])) { $all[$course] = []; }
    if (!isset($all[$course][$kind]) || !is_array($all[$course][$kind])) { $all[$course][$kind] = []; }
    if ($status === '') { unset($all[$course][$kind][$id]); }
    else { $all[$course][$kind][$id] = $status; }
    // Mantém intactas outras disciplinas e os registros do outro curso.
    if (!update_user_meta($user_id, self::META, $all) && get_user_meta($user_id, self::META, true) !== $all) {
        wp_send_json_error(['message' => 'Falha ao salvar. Tente novamente.'], 500);
    }
    update_user_meta($user_id, self::META_COURSE, $course);
    // Se uma matéria do semestre ativo for marcada como concluída em Minha Graduação,
    // a mesma matéria sai da lista de disciplinas em andamento.
    $sem_period = isset($_POST['semestre_periodo']) && is_string($_POST['semestre_periodo'])
        ? sanitize_text_field(wp_unslash($_POST['semestre_periodo'])) : '';
    if (!preg_match('/\A20\d{2}-[12]\z/', $sem_period)) {
        $sem_period = wp_date('Y') . '-' . ((int) wp_date('n') <= 6 ? '1' : '2');
    }
    $sem_cleared = $status === '' ? true : CCIA_Meu_Semestre::clear_item_for_period($user_id, $sem_period, $course, $kind, $id);
    wp_send_json_success(['id' => $id, 'situacao' => $status, 'semestreCleared' => $sem_cleared]);
}

    private static function metric(string $title, int $value, int $target, string $unit, string $key, string $help = ''): string {
        $pct = $target > 0 ? min(100, round(100 * $value / $target, 1)) : 0;
        $html = '<div class="ccia-prog-metric" data-ccia-meter="' . esc_attr($key) . '" data-target="' . esc_attr((string) $target) . '">';
        $html .= '<div class="ccia-prog-metric-head"><strong>' . esc_html($title) . '</strong><span><b data-ccia-value>' . esc_html((string) $value) . '</b> / ' . esc_html((string) $target) . ' ' . esc_html($unit) . '</span></div>';
        $html .= '<div class="ccia-prog-track" role="progressbar" aria-label="' . esc_attr($title) . '" aria-valuemin="0" aria-valuemax="' . esc_attr((string) $target) . '" aria-valuenow="' . esc_attr((string) min($value, $target)) . '"><span data-ccia-bar style="width:' . esc_attr((string) $pct) . '%"></span></div>';
        if ($help) { $html .= '<p class="ccia-prog-note">' . esc_html($help) . '</p>'; }
        return $html . '</div>';
    }

    /** Busca e filtros visuais: ocultar linhas nunca altera suas marcações. */
    private static function filter_bar(string $kind, string $course, int $total): string {
        $is_options = $kind === 'options';
        $hint = $is_options ? 'Buscar optativa por nome' : 'Buscar disciplina por nome';
        $html = '<div class="ccia-prog-filterbar" data-ccia-filters="' . esc_attr($kind) . '">';
        $html .= '<label class="ccia-prog-search"><span class="ccia-prog-search-icon" aria-hidden="true"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg></span><span class="screen-reader-text">' . esc_html($hint) . '</span>';
        $html .= '<input type="search" data-ccia-search autocomplete="off" placeholder="' . esc_attr($hint . '…') . '" aria-label="' . esc_attr($hint) . '"></label>';
        $html .= '<div class="ccia-prog-filter-options">';
        if ($is_options && $course === 'bcc') {
            $html .= '<label class="ccia-prog-filter-select"><span class="screen-reader-text">Grupo de optativas</span><select data-ccia-group aria-label="Filtrar grupo de optativas"><option value="all">Todos os grupos</option><option value="tecnologica">Formação Tecnológica</option><option value="complementar">Formação Complementar</option></select></label>';
        }
        $html .= '<label class="ccia-prog-filter-select"><span class="screen-reader-text">Situação das disciplinas</span><select data-ccia-status aria-label="Filtrar por situação"><option value="all">Todas as situações</option><option value="aprovada">Aprovadas</option><option value="reprovada">Reprovadas</option><option value="not-started">Sem marcação</option></select></label>';
        $html .= '</div><div class="ccia-prog-filter-meta"><span data-ccia-count role="status" aria-live="polite">Pesquise para encontrar uma disciplina.</span><div class="ccia-prog-filter-actions"><button type="button" data-ccia-show-all class="ccia-prog-show-all">Ver todas</button><button type="button" data-ccia-clear class="ccia-prog-clear" hidden>Limpar filtros</button></div></div>';
        $html .= '</div>';
        return $html;
    }

    private static function select(array $item, string $group, string $value): string {
    // O antigo estado "cursando" fica sem seleção; seus créditos nunca são contabilizados.
    $value = isset(self::ALLOWED[$value]) ? $value : '';
    $html = '<div class="ccia-prog-item" data-ccia-item data-kind="' . esc_attr($group) . '" data-id="' . esc_attr($item['id']) . '" data-status="' . esc_attr($value) . '" data-credits="' . esc_attr((string) $item['credits']) . '" data-hours="' . esc_attr((string) $item['hours']) . '" data-group="' . esc_attr($item['group'] ?? '') . '">';
    $html .= '<span class="ccia-prog-item-copy"><strong>' . esc_html($item['name']) . '</strong><small>';
    $parts = [];
    if ($group === 'fixed') { $parts[] = esc_html((string) $item['semester']) . 'º período'; }
    elseif (!empty($item['semester'])) { $parts[] = 'Referência: ' . esc_html((string) $item['semester']) . 'º período'; }
    if ($group === 'options' && $item['credits']) { $parts[] = esc_html((string) $item['credits']) . ' créditos'; }
    if ($group === 'options' && $item['hours']) { $parts[] = esc_html((string) $item['hours']) . ' h'; }
    $html .= implode(' · ', $parts) . '</small></span>';
    $html .= '<div class="ccia-prog-item-controls"><div class="ccia-prog-status-buttons" role="group" aria-label="Situação de ' . esc_attr($item['name']) . '">';
    foreach (['aprovada' => 'Aprovada', 'reprovada' => 'Reprovada'] as $key => $label) {
        $html .= '<button type="button" class="ccia-prog-state" data-ccia-state="' . esc_attr($key) . '" aria-pressed="' . ($value === $key ? 'true' : 'false') . '">' . esc_html($label) . '</button>';
    }
    $html .= '</div><span class="ccia-prog-item-saved" data-ccia-item-status aria-hidden="true"></span></div></div>';
    return $html;
}

    public static function render(): string {
        if (!self::authorized()) {
            return '<section class="ccia-conta"><h2>Entre para acompanhar sua graduação.</h2><p>Esta área exige uma conta CCIA com e-mail institucional confirmado.</p></section>';
        }
        $chosen = isset($_GET['ccia_curso']) ? sanitize_key(wp_unslash($_GET['ccia_curso'])) : '';
        if (!in_array($chosen, ['bcc', 'bcdia'], true)) {
            $chosen = get_user_meta(get_current_user_id(), self::META_COURSE, true);
            if (!in_array($chosen, ['bcc', 'bcdia'], true)) { $chosen = 'bcc'; }
        }
        $data = self::course_data($chosen);
        if (!$data) {
            return '<section class="ccia-conta"><p>Não foi possível carregar a matriz. Confirme que os plugins dos fluxogramas BCC e BCDIA estão ativos e instalados.</p></section>';
        }
        $p = self::progress(get_current_user_id(), $chosen);
        $fixed_total = count($data['fixed']);
        $fixed_done = 0;
        $option_done = ['tecnologica' => 0, 'complementar' => 0, 'geral' => 0];
        foreach ($data['fixed'] as $id => $_row) { if (($p['fixed'][$id] ?? '') === 'aprovada') { $fixed_done++; } }
        foreach ($data['options'] as $id => $row) {
            if (($p['options'][$id] ?? '') !== 'aprovada') { continue; }
            $key = $row['group'];
            $option_done[$key] += $chosen === 'bcc' ? $row['credits'] : $row['hours'];
        }
        $here = get_queried_object_id() ? get_permalink(get_queried_object_id()) : home_url('/');
        $clean_here = remove_query_arg(['ccia_curso', 'ccia_salvo'], $here);
        $html = '<section class="ccia-progresso" id="ccia-progresso" aria-label="Acompanhamento da graduação">';
        $html .= '<span class="ccia-conta-kicker">ACOMPANHAMENTO PESSOAL</span><h2>Minha graduação</h2>';
        $html .= '<p>Clique em <strong>Aprovada</strong> ou <strong>Reprovada</strong> para registrar a situação. Clique novamente no botão selecionado para limpar a marcação. <strong>As alterações são salvas automaticamente.</strong></p>';
        $html .= '<nav class="ccia-prog-switch" aria-label="Curso"><a class="' . ($chosen === 'bcc' ? 'active' : '') . '" href="' . esc_url(add_query_arg('ccia_curso', 'bcc', $clean_here) . '#ccia-progresso') . '">BCC · Computação</a><a class="' . ($chosen === 'bcdia' ? 'active' : '') . '" href="' . esc_url(add_query_arg('ccia_curso', 'bcdia', $clean_here) . '#ccia-progresso') . '">BCDIA · Dados e IA</a></nav>';
        $html .= '<div class="ccia-prog-stats">';
        $html .= self::metric($chosen === 'bcc' ? 'Componentes fixos marcados como aprovados' : 'Disciplinas obrigatórias aprovadas', $fixed_done, $fixed_total, 'componentes', 'fixed');
        if ($chosen === 'bcc') {
            $html .= self::metric('Optativas · Formação Tecnológica', $option_done['tecnologica'], 48, 'créditos', 'tecnologica', 'Mínimo do Grupo 1 no PPC BCC de 2017.');
            $html .= self::metric('Optativas · Formação Complementar', $option_done['complementar'], 4, 'créditos', 'complementar', 'Mínimo do Grupo 2 no PPC BCC de 2017.');
            $html .= self::metric('Optativas · Total', $option_done['tecnologica'] + $option_done['complementar'], 56, 'créditos', 'total', 'Após cumprir os mínimos de cada grupo, 4 créditos podem vir de qualquer um dos dois grupos.');
        } else {
            $html .= self::metric('Optativas aprovadas', $option_done['geral'], 720, 'horas', 'geral', 'Meta de 720 h do PPC BCDIA. Conclusão, extensão e atividades complementares são categorias separadas.');
        }
        $html .= '</div>';
        $html .= '<p class="ccia-prog-disclaimer">Seus registros são pessoais e informados por você. Não substituem o histórico oficial da UFSCar nem garantem aproveitamento de créditos. Os requisitos do BCC refletem o PPC 2017 e devem ser confirmados para sua matriz.</p>';
        $html .= '<div class="ccia-prog-form" data-ccia-course="' . esc_attr($chosen) . '">';
        $html .= '<details class="ccia-prog-section" data-ccia-section="fixed"><summary><span>Disciplinas e componentes fixos</span><small>' . esc_html((string) $fixed_total) . ' itens</small></summary>';
        $html .= self::filter_bar('fixed', $chosen, $fixed_total) . '<div class="ccia-prog-items">';
        $period = -1;
        foreach ($data['fixed'] as $row) {
            if ($row['semester'] !== $period) { $period = $row['semester']; $html .= '<h3>' . esc_html((string) $period) . 'º período</h3>'; }
            $html .= self::select($row, 'fixed', $p['fixed'][$row['id']] ?? '');
        }
        $html .= '<p class="ccia-prog-noresults" data-ccia-noresults hidden>Nenhuma disciplina encontrada. Tente outro termo ou limpe os filtros.</p>';
        $html .= '</div></details>';
        $html .= '<details class="ccia-prog-section" data-ccia-section="options"><summary><span>Disciplinas optativas</span><small>' . esc_html((string) count($data['options'])) . ' opções</small></summary>';
        $html .= self::filter_bar('options', $chosen, count($data['options'])) . '<div class="ccia-prog-items">';
        $last_group = '';
        foreach ($data['options'] as $row) {
            if ($row['group'] !== $last_group) {
                $last_group = $row['group'];
                $label = $chosen === 'bcc' ? ($last_group === 'tecnologica' ? 'Formação Tecnológica' : 'Formação Complementar') : 'Catálogo de optativas do BCDIA';
                $html .= '<h3>' . esc_html($label) . '</h3>';
            }
            $html .= self::select($row, 'options', $p['options'][$row['id']] ?? '');
        }
        $html .= '<p class="ccia-prog-noresults" data-ccia-noresults hidden>Nenhuma optativa encontrada. Tente outro termo ou limpe os filtros.</p>';
        $html .= '</div></details>';
        $html .= '<div class="ccia-prog-actions" role="status" aria-live="polite"><span data-ccia-sync-status>Alterações salvas automaticamente.</span><button type="button" data-ccia-retry hidden>Tentar novamente</button></div></div>';
        $html .= '<noscript><p class="ccia-prog-disclaimer">Ative o JavaScript para marcar disciplinas e salvar automaticamente.</p></noscript>';
        $html .= '</section>';
        return $html;
    }
}
