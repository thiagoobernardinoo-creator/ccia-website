<?php
/** CCIA — Calculadora com fórmulas personalizadas e compatibilidade com médias por pesos. */
if (!defined('ABSPATH')) { exit; }

final class CCIA_Calculadora_Notas {
    private const META = '_ccia_notas_v1'; // Mantém o mesmo meta para não perder versões anteriores.
    private const SEMESTRE_META = '_ccia_meu_semestre_v1';
    private const NONCE = 'ccia_calculadora_notas_v1';
    private const MAX_ROWS = 30;

    public static function init(): void {
        add_action('wp_ajax_ccia_notas_salvar', [__CLASS__, 'save_ajax']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue']);
    }

    public static function enqueue(): void {
        $base = plugin_dir_url(dirname(__FILE__)) . 'assets/';
        wp_enqueue_style('ccia-calculadora-notas', $base . 'notas.css', ['ccia-meu-semestre'], '0.9.2');
        wp_enqueue_script('ccia-nota-formula', $base . 'nota-formula.js', [], '0.9.1', true);
        wp_enqueue_script('ccia-calculadora-notas', $base . 'notas.js', ['ccia-meu-semestre', 'ccia-nota-formula'], '0.9.2', true);
        wp_localize_script('ccia-calculadora-notas', 'CCIA_NOTAS', [
            'url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(self::NONCE),
        ]);
    }

    private static function authorized(): bool {
        if (!is_user_logged_in()) { return false; }
        if (current_user_can('manage_options')) { return true; }
        $user = wp_get_current_user();
        return in_array('ccia_estudante', (array) $user->roles, true)
            && get_user_meta($user->ID, '_ccia_email_verificado', true) === '1';
    }

    public static function record(int $user_id, string $period, string $course, string $kind, string $id): array {
        $all = get_user_meta($user_id, self::META, true);
        $rows = is_array($all) ? ($all[$period][$course][$kind][$id] ?? []) : [];
        return is_array($rows) ? $rows : [];
    }

    public static function widget(array $record): string {
        // Registros antigos são listas de avaliações por pesos: não são sobrescritos.
        $is_modern = isset($record['mode']) && in_array($record['mode'], ['formula', 'classic'], true);
        $saved = $is_modern ? $record : [
            'mode' => count($record) ? 'classic' : 'formula',
            'rows' => $record,
            'formula' => '',
            'grades' => [],
        ];
        $json = wp_json_encode($saved, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $html = '<details class="ccia-notas" data-notas-widget data-notas-record="' . esc_attr($json ?: '{}') . '">';
        $html .= '<summary><span class="ccia-notas-summary-title">Calculadora de notas</span><span class="ccia-notas-pill" data-notas-pill></span><span class="ccia-notas-summary-status" data-notas-summary></span></summary>';
        $html .= '<div class="ccia-notas-body" data-notas-body></div></details>';
        return $html;
    }

    private static function fail(string $message, int $status = 400): void {
        wp_send_json_error(['message' => $message], $status);
    }

    /** Mantém a validação de peso e notas já utilizada no modelo anterior. */
    private static function validate_rows($input): array {
        if (!is_array($input) || count($input) > self::MAX_ROWS) { self::fail('Envie até 30 avaliações válidas.'); }
        $rows = []; $ids = [];
        foreach ($input as $raw) {
            if (!is_array($raw)) { self::fail('Dados de avaliação inválidos.'); }
            $row_id = isset($raw['id']) && is_string($raw['id']) ? trim($raw['id']) : '';
            if (!preg_match('/\A[a-zA-Z0-9_-]{3,50}\z/', $row_id) || isset($ids[$row_id])) { self::fail('Identificador de avaliação inválido ou repetido.'); }
            $ids[$row_id] = true;
            $name = isset($raw['name']) && is_string($raw['name']) ? trim(sanitize_text_field($raw['name'])) : '';
            if ($name === '' || (function_exists('mb_strlen') ? mb_strlen($name) : strlen($name)) > 80) { self::fail('Informe o nome de cada avaliação (até 80 caracteres).'); }
            $weight_raw = $raw['weight'] ?? null;
            $weight_str = is_scalar($weight_raw) ? str_replace(',', '.', trim((string) $weight_raw)) : '';
            if (!is_numeric($weight_str) || !is_finite((float) $weight_str)) { self::fail('Informe um peso válido.'); }
            $weight = (float) $weight_str;
            if ($weight <= 0 || $weight > 1000) { self::fail('O peso deve estar entre 0 e 1000, exclusivo de zero.'); }
            $grade_raw = $raw['grade'] ?? null;
            $grade_str = $grade_raw === null ? '' : (is_scalar($grade_raw) ? str_replace(',', '.', trim((string) $grade_raw)) : '');
            $grade = null;
            if ($grade_str !== '') {
                if (!is_numeric($grade_str) || !is_finite((float) $grade_str) || (float) $grade_str < 0 || (float) $grade_str > 10) { self::fail('As notas devem estar entre 0 e 10.'); }
                $grade = (float) $grade_str;
            }
            $rows[] = ['id' => $row_id, 'name' => $name, 'weight' => $weight, 'grade' => $grade];
        }
        return $rows;
    }

    private static function validate_formula(string $input): string {
        $formula = trim(str_replace(["\r\n", "\r"], "\n", $input));
        if ($formula === '' || strlen($formula) > 2400) { self::fail('Informe uma fórmula com até 2400 caracteres.'); }
        if (!preg_match('/\A[A-Za-z0-9_.,+*\/()<>=!\- \t\n;]+\z/D', $formula)) { self::fail('A fórmula contém símbolos não suportados.'); }
        $lines = preg_split('/[\n;]+/', $formula);
        if (count($lines) > 18) { self::fail('Use no máximo 18 linhas de cálculo.'); }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') { continue; }
            if (!preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,19}\s*=\s*\S.*\z/D', $line)) { self::fail('Cada linha deve ter o formato P = (P1 + P2) / 2.'); }
        }
        return $formula;
    }

    public static function save_ajax(): void {
        if (!self::authorized()) { self::fail('Entre em uma conta institucional confirmada.', 403); }
        if (!check_ajax_referer(self::NONCE, 'nonce', false)) { self::fail('Sessão expirada. Atualize a página.', 403); }
        $period = isset($_POST['period']) && is_string($_POST['period']) ? sanitize_text_field(wp_unslash($_POST['period'])) : '';
        $course = isset($_POST['course']) && is_string($_POST['course']) ? sanitize_key(wp_unslash($_POST['course'])) : '';
        $kind = isset($_POST['kind']) && is_string($_POST['kind']) ? sanitize_key(wp_unslash($_POST['kind'])) : '';
        $id = isset($_POST['id']) && is_string($_POST['id']) ? sanitize_key(wp_unslash($_POST['id'])) : '';
        if (!preg_match('/\A20\d{2}-[12]\z/', $period) || !in_array($course, ['bcc', 'bcdia'], true)
            || !in_array($kind, ['fixed', 'options'], true) || !$id) { self::fail('Disciplina ou semestre inválidos.'); }
        $user_id = get_current_user_id();
        $semesters = get_user_meta($user_id, self::SEMESTRE_META, true);
        if (!is_array($semesters) || empty($semesters[$period][$course][$kind][$id])) { self::fail('Adicione primeiro a disciplina em Meu Semestre.', 409); }
        $catalog = CCIA_Progresso_Academico::evaluation_catalog($course);
        if (!isset($catalog[$kind][$id])) { self::fail('Disciplina não encontrada no currículo.'); }
        $old = get_user_meta($user_id, self::META, true);
        $all = is_array($old) ? $old : [];
        $previous = $all[$period][$course][$kind][$id] ?? [];
        $modern = is_array($previous) && isset($previous['mode']);
        $previous_rows = $modern ? ($previous['rows'] ?? []) : (is_array($previous) ? $previous : []);
        $previous_formula = $modern ? ($previous['formula'] ?? '') : '';
        $previous_grades = $modern ? ($previous['grades'] ?? []) : [];
        $mode = isset($_POST['mode']) && is_string($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : '';
        if ($mode === 'formula') {
            $raw_formula = isset($_POST['formula']) && is_string($_POST['formula']) ? wp_unslash($_POST['formula']) : '';
            $formula = self::validate_formula($raw_formula);
            $raw_json = isset($_POST['grades']) && is_string($_POST['grades']) ? wp_unslash($_POST['grades']) : '';
            if (strlen($raw_json) > 5000) { self::fail('Notas muito extensas.'); }
            $input = json_decode($raw_json, true);
            if (!is_array($input) || count($input) > 30) { self::fail('Notas inválidas.'); }
            $grades = [];
            foreach ($input as $key => $value) {
                if (!is_string($key) || !preg_match('/\A[A-Z][A-Z0-9_]{0,19}\z/D', $key)) { self::fail('Identificador de nota inválido.'); }
                if ($value === null || $value === '') { $grades[$key] = null; continue; }
                if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0 || (float) $value > 10) { self::fail('As notas devem estar entre 0 e 10.'); }
                $grades[$key] = (float) $value;
            }
            $record = ['mode' => 'formula', 'formula' => $formula, 'grades' => $grades,
                'rows' => is_array($previous_rows) ? $previous_rows : []];
        } elseif ($mode === 'classic') {
            $raw_json = isset($_POST['rows']) && is_string($_POST['rows']) ? wp_unslash($_POST['rows']) : '';
            if (strlen($raw_json) > 16000) { self::fail('Lista muito extensa.'); }
            $record = ['mode' => 'classic', 'formula' => is_string($previous_formula) ? $previous_formula : '',
                'grades' => is_array($previous_grades) ? $previous_grades : [], 'rows' => self::validate_rows(json_decode($raw_json, true))];
        } else { self::fail('Modo de cálculo inválido.'); }
        $all[$period][$course][$kind][$id] = $record;
        if (!update_user_meta($user_id, self::META, $all) && get_user_meta($user_id, self::META, true) !== $all) { self::fail('Não foi possível salvar. Tente novamente.', 500); }
        wp_send_json_success(['record' => $record]);
    }
}
