<?php
/** Contador pessoal de faltas — por período, curso e disciplina em Meu Semestre. */
if (!defined('ABSPATH')) { exit; }

final class CCIA_Contador_Faltas {
    private const META = '_ccia_faltas_v1';
    private const SEMESTRE_META = '_ccia_meu_semestre_v1';
    private const NONCE = 'ccia_contador_faltas_v1';

    public static function init(): void {
        add_action('wp_ajax_ccia_faltas_atualizar', [__CLASS__, 'update_ajax']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue']);
    }

    public static function enqueue(): void {
        wp_enqueue_style('ccia-contador-faltas', plugin_dir_url(dirname(__FILE__)) . 'assets/faltas.css', ['ccia-meu-semestre'], '0.8.0');
        wp_enqueue_script('ccia-contador-faltas', plugin_dir_url(dirname(__FILE__)) . 'assets/faltas.js', ['ccia-meu-semestre'], '0.8.0', true);
        wp_localize_script('ccia-contador-faltas', 'CCIA_FALTAS', [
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
        $raw = get_user_meta($user_id, self::META, true);
        $row = is_array($raw) ? ($raw[$period][$course][$kind][$id] ?? []) : [];
        if (!is_array($row)) { $row = []; }
        return [
            'total' => max(0, min(1000, (int) ($row['total'] ?? 0))),
            'per_day' => max(1, min(12, (int) ($row['per_day'] ?? 2))),
            'absent' => max(0, min(1000, (int) ($row['absent'] ?? 0))),
        ];
    }

    private static function results(array $row): array {
        $allowed = $row['total'] > 0 ? intdiv($row['total'], 4) : null;
        return [
            'total' => $row['total'],
            'per_day' => $row['per_day'],
            'absent' => $row['absent'],
            'allowed' => $allowed,
            'remaining' => $allowed === null ? null : max(0, $allowed - $row['absent']),
            'exceeded' => $allowed !== null && $row['absent'] > $allowed,
        ];
    }

    public static function widget(array $row): string {
        $row = self::results($row);
        $absent = (int) $row['absent'];
        $total = (int) $row['total'];
        $per_day = (int) $row['per_day'];
        $html = '<details class="ccia-faltas" data-faltas-widget data-faltas-total="' . $total
            . '" data-faltas-per-day="' . $per_day . '" data-faltas-absent="' . $absent . '">';
        $html .= '<summary><span class="ccia-faltas-summary-title">Controle de faltas</span>';
        $html .= '<span class="ccia-faltas-pill" data-faltas-pill>' . $absent . ' registrada(s)</span>';
        $html .= '<span class="ccia-faltas-summary-status" data-faltas-summary></span></summary>';
        $html .= '<div class="ccia-faltas-body">';
        $html .= '<p class="ccia-faltas-help">Cada aula ausente corresponde a 1 falta. Configure quantas aulas estão previstas e quantas há em um dia de aula.</p>';
        $html .= '<div class="ccia-faltas-settings">';
        $html .= '<label>Total de aulas no semestre<input type="number" min="1" max="1000" step="1" inputmode="numeric" data-faltas-total-input value="' . ($total ?: '') . '" placeholder="Ex.: 60"></label>';
        $html .= '<label>Aulas por dia<input type="number" min="1" max="12" step="1" inputmode="numeric" data-faltas-day-input value="' . $per_day . '"></label>';
        $html .= '<button type="button" data-faltas-config>Salvar configuração</button></div>';
        $html .= '<div class="ccia-faltas-result" aria-live="polite"><strong data-faltas-message></strong><small data-faltas-detail></small></div>';
        $html .= '<div class="ccia-faltas-buttons" role="group" aria-label="Registrar ou corrigir faltas">';
        $html .= '<button type="button" data-faltas-delta="1">+ 1 aula</button>';
        $html .= '<button type="button" data-faltas-delta="day">+ 1 dia</button>';
        $html .= '<button type="button" data-faltas-delta="-1">− 1 aula</button>';
        $html .= '<button type="button" data-faltas-delta="-day">− 1 dia</button></div>';
        $html .= '<p class="ccia-faltas-feedback" data-faltas-feedback role="status" aria-live="polite"></p>';
        $html .= '<p class="ccia-faltas-disclaimer">Estimativa pessoal com base na frequência mínima de 75%. O limite efetivo considera as aulas e atividades realizadas e a frequência registrada pelo docente. Não substitui o SIGA nem o plano de ensino.</p>';
        $html .= '</div></details>';
        return $html;
    }

    public static function update_ajax(): void {
        if (!self::authorized()) {
            wp_send_json_error(['message' => 'Entre em uma conta institucional confirmada.'], 403);
        }
        if (!check_ajax_referer(self::NONCE, 'nonce', false)) {
            wp_send_json_error(['message' => 'Sessão expirada. Atualize a página.'], 403);
        }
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
            wp_send_json_error(['message' => 'Disciplina ou semestre inválidos.'], 400);
        }
        // Somente disciplinas selecionadas pelo próprio usuário neste semestre podem receber faltas.
        $user_id = get_current_user_id();
        $semesters = get_user_meta($user_id, self::SEMESTRE_META, true);
        if (!is_array($semesters) || empty($semesters[$period][$course][$kind][$id])) {
            wp_send_json_error(['message' => 'Adicione primeiro a disciplina em Meu Semestre.'], 409);
        }
        $catalog = CCIA_Progresso_Academico::evaluation_catalog($course);
        if (!isset($catalog[$kind][$id])) {
            wp_send_json_error(['message' => 'Disciplina não localizada no currículo.'], 400);
        }
        $mode = isset($_POST['mode']) && is_string($_POST['mode'])
            ? sanitize_key(wp_unslash($_POST['mode'])) : '';
        $record = self::record($user_id, $period, $course, $kind, $id);
        if ($mode === 'configure') {
            $total = isset($_POST['total']) && is_scalar($_POST['total'])
                ? trim((string) wp_unslash($_POST['total'])) : '';
            $per_day = isset($_POST['per_day']) && is_scalar($_POST['per_day'])
                ? trim((string) wp_unslash($_POST['per_day'])) : '';
            if (!ctype_digit($total) || !ctype_digit($per_day)
                || (int) $total < 1 || (int) $total > 1000
                || (int) $per_day < 1 || (int) $per_day > 12) {
                wp_send_json_error(['message' => 'Informe de 1 a 1000 aulas no semestre e de 1 a 12 aulas por dia.'], 400);
            }
            $record['total'] = (int) $total;
            $record['per_day'] = (int) $per_day;
        } elseif ($mode === 'delta') {
            $delta = isset($_POST['delta']) && is_scalar($_POST['delta'])
                ? trim((string) wp_unslash($_POST['delta'])) : '';
            if (!in_array($delta, ['1', '-1', 'day', '-day'], true)) {
                wp_send_json_error(['message' => 'Quantidade de faltas inválida.'], 400);
            }
            $change = $delta === 'day' ? $record['per_day'] : ($delta === '-day' ? -$record['per_day'] : (int) $delta);
            $record['absent'] = max(0, min(1000, $record['absent'] + $change));
        } else {
            wp_send_json_error(['message' => 'Operação inválida.'], 400);
        }
        $all_raw = get_user_meta($user_id, self::META, true);
        $all = is_array($all_raw) ? $all_raw : [];
        if (!isset($all[$period]) || !is_array($all[$period])) { $all[$period] = []; }
        if (!isset($all[$period][$course]) || !is_array($all[$period][$course])) { $all[$period][$course] = []; }
        if (!isset($all[$period][$course][$kind]) || !is_array($all[$period][$course][$kind])) { $all[$period][$course][$kind] = []; }
        $all[$period][$course][$kind][$id] = $record;
        if (!update_user_meta($user_id, self::META, $all)
            && get_user_meta($user_id, self::META, true) !== $all) {
            wp_send_json_error(['message' => 'Não foi possível salvar suas faltas. Tente novamente.'], 500);
        }
        wp_send_json_success(self::results($record));
    }
}
