<?php
if (!defined('ABSPATH')) { exit; }
function ccia_graph_sanitize($input, string $option): string {
    $raw = is_string($input) ? trim(wp_unslash($input)) : '';
    if ($raw === '') { return ''; }
    $nodes = json_decode($raw, true);
    if (!is_array($nodes) || !array_is_list($nodes) || count($nodes) > 120) {
        add_settings_error($option, 'invalid', 'Fluxograma inválido: informe um array JSON de até 120 disciplinas.');
        return (string) get_option($option, '');
    }
    $ids = [];
    $normalized = [];
    foreach ($nodes as $node) {
        if (!is_array($node) || empty($node['id']) || empty($node['name']) || !isset($node['period']) || !isset($node['requires'])) {
            add_settings_error($option, 'invalid_node', 'Cada disciplina precisa de id, name, period e requires.');
            return (string) get_option($option, '');
        }
        $id = sanitize_key((string) $node['id']);
        $name = sanitize_text_field((string) $node['name']);
        $period = filter_var($node['period'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
        if (!$id || !$name || $period === false || in_array($id, $ids, true) || !is_array($node['requires']) || !array_is_list($node['requires'])) {
            add_settings_error($option, 'duplicate_or_invalid', 'Disciplinas repetidas ou com campos inválidos.');
            return (string) get_option($option, '');
        }
        $ids[] = $id;
        $normalized[] = ['id' => $id, 'name' => $name, 'period' => $period, 'requires' => array_map('sanitize_key', $node['requires'])];
    }
    foreach ($normalized as $node) {
        if (in_array($node['id'], $node['requires'], true) || count($node['requires']) !== count(array_unique($node['requires']))) {
            add_settings_error($option, 'self_dep', 'Uma disciplina não pode depender de si mesma ou repetir requisitos.');
            return (string) get_option($option, '');
        }
        foreach ($node['requires'] as $req) {
            if (!in_array($req, $ids, true)) {
                add_settings_error($option, 'missing_dep', 'Pré-requisito inexistente: ' . esc_html($req));
                return (string) get_option($option, '');
            }
        }
    }
    // Verificação de ciclos: necessário para propagação de estados correta.
    $lookup = array_column($normalized, 'requires', 'id');
    $state = [];
    $visit = static function ($id) use (&$visit, &$state, $lookup): bool {
        if (($state[$id] ?? 0) === 1) { return false; }
        if (($state[$id] ?? 0) === 2) { return true; }
        $state[$id] = 1;
        foreach ($lookup[$id] as $required) { if (!$visit($required)) { return false; } }
        $state[$id] = 2;
        return true;
    };
    foreach ($ids as $id) {
        if (!$visit($id)) {
            add_settings_error($option, 'cycle', 'O fluxograma contém dependências circulares.');
            return (string) get_option($option, '');
        }
    }
    return wp_json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}
function ccia_settings_init(): void {
    foreach (['ccia_avaliacoes_url', 'ccia_entidades_url'] as $name) {
        register_setting('ccia_portal', $name, ['type' => 'string', 'sanitize_callback' => 'esc_url_raw', 'default' => '']);
    }
    foreach (['ccia_graph_cc', 'ccia_graph_cdia'] as $name) {
        register_setting('ccia_portal', $name, ['type' => 'string', 'sanitize_callback' => static fn($input) => ccia_graph_sanitize($input, $name), 'default' => '']);
    }
}
add_action('admin_init', 'ccia_settings_init');
add_action('admin_menu', static function (): void {
    add_options_page('Configurações do CCIA', 'Portal CCIA', 'manage_options', 'ccia-portal', 'ccia_settings_page');
});
function ccia_settings_page(): void {
    if (!current_user_can('manage_options')) { return; }
    echo '<div class="wrap"><h1>Portal CCIA — Configurações</h1>';
    echo '<p>Essas configurações afetam o site público. Não publique matrizes curriculares sem conferir os PPCs oficiais vigentes.</p>';
    settings_errors();
    echo '<form method="post" action="options.php">';
    settings_fields('ccia_portal');
    echo '<h2>Integrações externas</h2><table class="form-table"><tbody>';
    foreach (['ccia_avaliacoes_url' => 'Site externo de Avaliação de Matérias', 'ccia_entidades_url' => 'Portal de Entidades (URL oficial)'] as $name => $label) {
        echo '<tr><th><label for="' . esc_attr($name) . '">' . esc_html($label) . '</label></th><td><input type="url" class="regular-text" id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" value="' . esc_attr((string) get_option($name, '')) . '"></td></tr>';
    }
    echo '</tbody></table><h2>Fluxogramas verificados</h2>';
    echo '<p>Formato JSON: <code>[{"id":"cod101","name":"Disciplina","period":1,"requires":[]}]</code>. Use identificadores estáveis, sem espaços. São rejeitadas referências inexistentes e dependências circulares.</p>';
    foreach (['ccia_graph_cc' => 'Ciência da Computação', 'ccia_graph_cdia' => 'Ciência de Dados e IA'] as $name => $label) {
        echo '<h3>' . esc_html($label) . '</h3><textarea class="large-text code" rows="10" name="' . esc_attr($name) . '" aria-label="Fluxograma ' . esc_attr($label) . '">' . esc_textarea((string) get_option($name, '')) . '</textarea>';
    }
    submit_button('Salvar configurações');
    echo '</form></div>';
}
